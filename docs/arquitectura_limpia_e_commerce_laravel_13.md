# Arquitectura Limpia Modular — E-commerce Laravel 13

Documento técnico de referencia para el desarrollo y escalamiento del e-commerce con **Screaming Architecture**, soporte para **doble origen (compra local vs. importación)**, pasarelas de pago en **Ecuador**, cálculo de comisiones en centavos e **idempotencia**.

---

## 1. Atributos PHP vs `protected $fillable` en Laravel 13

El uso de atributos PHP (`#[Fillable]`, `#[Hidden]`, `#[Table]`, `#[Casts]`) en Laravel 13 es correcto y una buena práctica moderna para mantener los metadatos declarativos fuera del cuerpo de la clase.

* **Recomendación:** Usa atributos de forma uniforme en todo el proyecto si tu equipo trabaja con PHP 8.4+.
* **Regla de dominio:** En modelos críticos como `Order` o `PaymentIntent`, complementa con DTOs y Actions explícitas; no coloques reglas de negocio dentro de atributos.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
```

---

## 2. Arranque desde Cero con Laravel 13 + Sail

```bash
laravel new ecommerce-ec --php=8.4
cd ecommerce-ec
composer require laravel/sail --dev
php artisan sail:install
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate

mkdir -p app/Modules/{Identity,Catalog,Sourcing,Inventory,Orders,Payments,Notifications}
```

---

## 3. Arquitectura Modular (`app/Modules`)

Cada módulo encapsula su dominio, rutas, migraciones y servicios. La comunicación entre módulos se realiza mediante **contratos (interfaces)** o **eventos**, evitando acoplamiento directo.

| Módulo | Responsabilidades Principales | Tablas Clave |
| :--- | :--- | :--- |
| **Identity** | Usuarios, autenticación, roles y libreta de direcciones de envío/facturación. | `users`, `addresses` |
| **Catalog** | Categorías jerárquicas, subcategorías, marcas, productos, variantes y galería de imágenes. | `categories`, `brands`, `products`, `product_variants`, `product_images` |
| **Sourcing** | Abastecimiento dual: **compra local** vs. **importación** con tiempos y costos. | `suppliers`, `product_sourcing_options` |
| **Inventory** | Control de existencias por bodega y origen, reservas temporales en checkout y movimientos. | `warehouses`, `inventory_stocks`, `inventory_movements` |
| **Orders** | Cabecera de pedidos, detalle con snapshot de precios, impuestos y tipo de origen elegido. | `orders`, `order_items` |
| **Payments** | Pasarelas desacopladas, cálculo de comisión en centavos, webhooks verificados e idempotencia. | `payment_intents`, `payment_transactions`, `payment_webhook_events`, `idempotency_keys` |
| **Notifications** | Correos, comprobantes y alertas de importación/pago. | `notifications` |

### Estructura Interna Estándar por Módulo (Ejemplo: `Payments`)

```text
app/Modules/Payments/
├── Actions/           # CreatePaymentIntentAction, VerifyWebhookAction
├── Contracts/         # PaymentGatewayInterface, FeeCalculatorInterface
├── DTOs/              # FeePolicy, PaymentBreakdown, PaymentIntentResult
├── Events/            # PaymentSucceeded, PaymentFailed
├── Gateways/          # DeunaGateway, KushkiGateway, DatafastGateway, PayphoneGateway
├── Http/Controllers/  # CheckoutPaymentController, WebhookController
├── Http/Middleware/   # IdempotencyMiddleware
├── Jobs/              # ReconcilePaymentJob
├── Migrations/        # Tablas del módulo
├── Models/            # PaymentIntent, PaymentTransaction, IdempotencyKey
├── Providers/         # PaymentsServiceProvider
└── Services/          # GatewayFeeCalculatorService
```

---

## 4. Estrategia de Pasarela en Ecuador y Cálculo en Centavos

Para optimizar comisiones en Ecuador conviene desacoplar el checkout mediante `PaymentGatewayInterface` y enrutar según el método: priorizar QR o transferencia local (menor comisión) y ofrecer tarjeta para conversión inmediata.

* **Regla monetaria:** almacenar y calcular todos los importes en **centavos enteros (`int`)** para evitar errores de punto flotante.
* **Traslado de comisión (*gross-up*):**

$$\text{TotalConComision} = \left\lceil \frac{(\text{Base} + \text{FeeFijo}) \times 10000}{10000 - \text{FeeBps}} \right\rceil$$

* **Idempotencia obligatoria:** exigir encabezado `Idempotency-Key` en `POST /api/v1/checkout/intents` con bloqueo `lockForUpdate()` sobre `idempotency_keys`. Si el hash del payload difiere, responder `409 Conflict`.
* **Webhooks seguros:** validar firma HMAC del proveedor y registrar `(provider, event_id)` con índice único antes de procesar en cola.

---

## 5. Código Base del Módulo `Payments` (PHP 8.4 / Laravel 13)

### 5.1 Contrato de Pasarela (`PaymentGatewayInterface`)

```php
<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\DTOs\PaymentIntentResult;

interface PaymentGatewayInterface
{
    public function gatewayCode(): string;

    /**
     * @param array<string, mixed> $metadata
     */
    public function createIntent(
        string $orderReference,
        int $amountCents,
        string $idempotencyKey,
        array $metadata = [],
    ): PaymentIntentResult;

    /**
     * @param array<string, string> $headers
     */
    public function verifyWebhookSignature(string $rawPayload, array $headers): bool;
}
```

### 5.2 DTOs (`FeePolicy`, `PaymentBreakdown`, `PaymentIntentResult`)

```php
<?php

declare(strict_types=1);

namespace App\Modules\Payments\DTOs;

final readonly class FeePolicy
{
    public function __construct(
        public string $gatewayCode,
        public int $percentageBasisPoints, // ej. 295 = 2.95%, 0 = 0%
        public int $fixedFeeCents,         // ej. 25 = $0.25
        public bool $passFeeToCustomer,    // true = gross-up al cliente
    ) {}
}

final readonly class PaymentBreakdown
{
    public function __construct(
        public int $baseAmountCents,
        public int $gatewayFeeCents,
        public int $customerTotalCents,
        public int $merchantNetCents,
    ) {}
}

final readonly class PaymentIntentResult
{
    public function __construct(
        public string $providerReference,
        public string $status,
        public ?string $checkoutUrl = null,
        public ?string $qrPayload = null,
    ) {}
}
```

### 5.3 Cálculo de Comisión en Centavos (`GatewayFeeCalculatorService`)

```php
<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Modules\Payments\DTOs\FeePolicy;
use App\Modules\Payments\DTOs\PaymentBreakdown;
use InvalidArgumentException;

final class GatewayFeeCalculatorService
{
    private const int BASIS_POINTS_SCALE = 10_000;

    public function calculate(int $baseAmountCents, FeePolicy $policy): PaymentBreakdown
    {
        if ($baseAmountCents < 0) {
            throw new InvalidArgumentException('El monto base no puede ser negativo.');
        }

        if ($policy->percentageBasisPoints < 0 || $policy->percentageBasisPoints >= self::BASIS_POINTS_SCALE) {
            throw new InvalidArgumentException('Porcentaje de comisión fuera de rango.');
        }

        if (! $policy->passFeeToCustomer) {
            $feeCents = $this->percentageFee($baseAmountCents, $policy->percentageBasisPoints)
                + $policy->fixedFeeCents;

            return new PaymentBreakdown(
                baseAmountCents: $baseAmountCents,
                gatewayFeeCents: $feeCents,
                customerTotalCents: $baseAmountCents,
                merchantNetCents: max(0, $baseAmountCents - $feeCents),
            );
        }

        $denominator = self::BASIS_POINTS_SCALE - $policy->percentageBasisPoints;
        $numerator = ($baseAmountCents + $policy->fixedFeeCents) * self::BASIS_POINTS_SCALE;

        $customerTotalCents = intdiv($numerator + $denominator - 1, $denominator);
        $feeCents = $customerTotalCents - $baseAmountCents;

        return new PaymentBreakdown(
            baseAmountCents: $baseAmountCents,
            gatewayFeeCents: $feeCents,
            customerTotalCents: $customerTotalCents,
            merchantNetCents: $customerTotalCents - $feeCents,
        );
    }

    private function percentageFee(int $amountCents, int $basisPoints): int
    {
        $numerator = $amountCents * $basisPoints;

        return intdiv($numerator + self::BASIS_POINTS_SCALE - 1, self::BASIS_POINTS_SCALE);
    }
}
```

### 5.4 Middleware de Idempotencia (`IdempotencyMiddleware`)

```php
<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || $key === '' || strlen($key) > 128) {
            return response()->json([
                'message' => 'El encabezado Idempotency-Key es obligatorio.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $userId = $request->user()?->getAuthIdentifier();
        $endpoint = $request->method().':'.$request->path();
        $requestHash = hash('sha256', json_encode([
            'user_id' => $userId,
            'endpoint' => $endpoint,
            'payload' => $request->all(),
        ], JSON_THROW_ON_ERROR));

        $record = null;

        DB::transaction(function () use ($key, $userId, $endpoint, $requestHash, &$record): void {
            $existing = DB::table('idempotency_keys')
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $record = $existing;
                return;
            }

            DB::table('idempotency_keys')->insert([
                'key' => $key,
                'user_id' => $userId,
                'endpoint' => $endpoint,
                'request_hash' => $requestHash,
                'status' => 'processing',
                'response_status' => null,
                'response_body' => null,
                'expires_at' => now()->addHours(24),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $record = DB::table('idempotency_keys')->where('key', $key)->first();
        });

        if ($record->request_hash !== $requestHash) {
            return response()->json([
                'message' => 'La Idempotency-Key ya fue usada con un payload distinto.',
            ], Response::HTTP_CONFLICT);
        }

        if ($record->status === 'completed' && $record->response_body !== null) {
            return response($record->response_body, (int) $record->response_status)
                ->header('Content-Type', 'application/json')
                ->header('Idempotency-Replayed', 'true');
        }

        if ($record->status === 'processing') {
            return response()->json([
                'message' => 'Solicitud en proceso; reintente en unos segundos.',
            ], Response::HTTP_CONFLICT);
        }

        /** @var Response $response */
        $response = $next($request);

        DB::table('idempotency_keys')
            ->where('key', $key)
            ->update([
                'status' => $response->getStatusCode() >= 500 ? 'failed' : 'completed',
                'response_status' => $response->getStatusCode(),
                'response_body' => $response->getContent(),
                'updated_at' => now(),
            ]);

        return $response;
    }
}
```