# Pagos — la parte MÁS importante

Acá un bug no es "un error en pantalla": es cobrarle dos veces a un cliente, o despachar mercadería que nunca se cobró. Leé esto completo antes de escribir una línea.

## 1. ¿Qué pasarela en Ecuador?

### Stripe: ❌ no para tu empresa en Ecuador

Stripe **no admite comercios registrados en Ecuador** (podés verificarlo en stripe.com/global). Solo funciona si tenés una entidad legal en un país soportado (ej. LLC en EE.UU. vía Stripe Atlas), lo cual implica impuestos y contabilidad en dos países. Para empezar, no.

### PayPal: ⚠️ funciona pero no como principal

- Comisión alta comparada con locales (internacional + conversión).
- Retirar fondos a un banco ecuatoriano es engorroso (históricamente vía tarjeta/terceros).
- El cliente ecuatoriano promedio paga con tarjeta de banco local, no con PayPal.
- Úsalo como **método adicional** para clientes del exterior, si acaso.

### Pasarelas locales/regionales: ✅

| Pasarela | Notas |
|---|---|
| **PayPhone** | Ecuatoriana, muy usada por PyMEs. Pago con tarjeta y con saldo PayPhone. Integración web por botón/cajita + API de confirmación. Onboarding sencillo |
| **Kushki** | Fundada en Ecuador, presencia regional. API moderna, webhooks, tokenización, suscripciones. Más orientada a empresas medianas/grandes |
| **Datafast** | Adquirente local (red de grandes bancos). Botón de pagos web. Muy usado por comercios establecidos; tarifas negociables |
| **PlacetoPay (Evertec)** | Presente en Ecuador, usado por empresas grandes y bancos |
| **Nuvei / dLocal** | Regionales, útiles si vendés a varios países |

**Comisiones**: NO te voy a dar porcentajes exactos porque cambian, dependen de tu volumen, del tipo de tarjeta (débito/crédito, diferidos) y se negocian. Pedí cotización a PayPhone, Kushki y Datafast con tu volumen estimado y comparalas en:
- % por transacción + fee fijo
- Costo de diferidos (meses sin intereses es MUY valorado en Ecuador)
- Plazo de acreditación (¿cuándo te depositan?)
- Contracargos: costo y proceso
- Soporte de webhooks + firma + sandbox decente
- Retenciones de IVA/renta que aplica el adquirente

**Mi recomendación para arrancar**: PayPhone (rapidez de onboarding) o Kushki (API más robusta y webhooks). Diseñá el código para que cambiar sea trivial (sección 2).

## 2. Arquitectura: puerto y adaptadores (hexagonal acá SÍ desde el día 1)

Tu dominio no debe saber si cobra con PayPhone o Kushki.

```
app/Modules/Payments/
├── Contracts/PaymentGateway.php          # el PUERTO
├── Gateways/
│   ├── PayphoneGateway.php               # adaptador
│   ├── KushkiGateway.php                 # adaptador
│   └── FakeGateway.php                   # tests/local
├── DTOs/CheckoutSession.php, GatewayPaymentStatus.php, WebhookEvent.php
├── Actions/
│   ├── CreatePaymentAction.php
│   ├── HandleWebhookAction.php
│   ├── ApplyPaymentResultAction.php
│   └── RefundPaymentAction.php
├── Jobs/ProcessWebhookEventJob.php, ReconcilePendingPaymentsJob.php
├── Enums/PaymentStatus.php
├── Models/Payment.php, PaymentWebhookEvent.php
└── Http/Controllers/WebhookController.php
```

```php
interface PaymentGateway
{
    public function createCheckout(Payment $payment, Order $order): CheckoutSession;

    /** Consulta servidor-a-servidor. Fuente de verdad para reconciliar. */
    public function fetchStatus(Payment $payment): GatewayPaymentStatus;

    /** Verifica firma y normaliza el payload. Lanza excepción si la firma es inválida. */
    public function parseWebhook(Request $request): WebhookEvent;

    public function refund(Payment $payment, int $amountCents): GatewayRefundResult;
}
```

## 3. Tablas

```php
Schema::create('payments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->restrictOnDelete();
    $table->string('provider');                          // payphone | kushki
    $table->string('status')->index();                   // PaymentStatus
    $table->unsignedBigInteger('amount_cents');
    $table->char('currency', 3)->default('USD');
    $table->string('idempotency_key')->unique();         // ← CLAVE
    $table->string('client_transaction_id')->unique();   // el ID que VOS le mandás a la pasarela
    $table->string('provider_transaction_id')->nullable()->unique(); // el ID que te devuelve
    $table->string('failure_code')->nullable();
    $table->string('failure_message')->nullable();
    $table->json('provider_payload')->nullable();        // última respuesta cruda (auditoría)
    $table->timestamp('succeeded_at')->nullable();
    $table->timestamps();
});

Schema::create('payment_webhook_events', function (Blueprint $table) {
    $table->id();
    $table->string('provider');
    $table->string('event_id');                          // ID del evento en la pasarela
    $table->string('type');
    $table->json('payload');
    $table->timestamp('processed_at')->nullable();
    $table->text('error')->nullable();
    $table->timestamps();
    $table->unique(['provider', 'event_id']);            // ← dedupe de webhooks repetidos
});
```

```php
enum PaymentStatus: string
{
    case Pending = 'pending';       // creado, esperando al usuario
    case Processing = 'processing'; // la pasarela lo está procesando
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';
}
```

## 4. Idempotencia — evitar cobros duplicados

### Escenario real

El usuario aprieta "Pagar". El request sale, el servidor crea la orden y el pago… y se corta el WiFi antes de que llegue la respuesta. El front reintenta (o el usuario aprieta otra vez). Sin idempotencia: **dos órdenes, dos cobros**.

### Solución en 3 capas

**Capa 1 — Front**: genera un `Idempotency-Key` (UUID) al ENTRAR al paso de pago y lo reutiliza en todos los reintentos. Deshabilita el botón mientras procesa.

**Capa 2 — Backend, middleware/Action**:

```php
final class CheckoutController
{
    public function __invoke(CheckoutRequest $request, CreateOrderFromCartAction $createOrder, CreatePaymentAction $createPayment)
    {
        $key = $request->header('Idempotency-Key');
        abort_unless($key && Str::isUuid($key), 422, 'Idempotency-Key requerido');

        // Lock: dos requests simultáneos con la misma key → uno espera al otro
        return Cache::lock("checkout:{$key}", 15)->block(10, function () use ($key, $request, $createOrder, $createPayment) {
            // ¿Ya procesamos esta key? → devolvemos el MISMO resultado
            if ($existing = Payment::where('idempotency_key', $key)->first()) {
                return new CheckoutResource($existing->load('order'));
            }

            $order = $createOrder->handle($request->user(), $request->validated());
            $payment = $createPayment->handle($order, idempotencyKey: $key);

            return new CheckoutResource($payment->load('order'));
        });
    }
}
```

(`Cache::lock` requiere un driver que soporte locks atómicos: redis, database, memcached. NO `file` en múltiples servidores.)

**Capa 3 — DB**: `unique('idempotency_key')`. Si todo lo anterior falla por una carrera, la DB rechaza el duplicado. La DB es la última línea de defensa y la única que no miente.

**Bonus — hacia la pasarela**: mandá SIEMPRE tu `client_transaction_id` único. La mayoría de pasarelas rechaza un segundo cobro con el mismo ID de transacción del comercio.

### Una orden, un solo pago exitoso

Antes de crear un nuevo intento de pago para una orden:
- Si ya hay un payment `succeeded` → 409, no se crea otro.
- Si hay uno `pending` reciente → devolver ese mismo (no crear otro checkout).

## 5. Webhooks — bien hechos

```php
Route::post('webhooks/{provider}', WebhookController::class)
    ->middleware('throttle:webhooks')
    ->whereIn('provider', ['payphone', 'kushki']);
// SIN auth:sanctum, SIN CSRF (va en el grupo api).
```

```php
final class WebhookController
{
    public function __invoke(Request $request, string $provider, GatewayManager $gateways)
    {
        $event = $gateways->driver($provider)->parseWebhook($request); // 1. verificar FIRMA (o 401)

        // 2. Guardar y deduplicar. Si ya existe, igual respondemos 200.
        $record = PaymentWebhookEvent::firstOrCreate(
            ['provider' => $provider, 'event_id' => $event->id],
            ['type' => $event->type, 'payload' => $event->raw],
        );

        if ($record->wasRecentlyCreated) {
            ProcessWebhookEventJob::dispatch($record->id);   // 3. procesar ASÍNCRONO
        }

        return response()->noContent(); // 4. responder 2xx RÁPIDO
    }
}
```

Por qué cada paso:
1. **Firma**: sin esto, cualquiera hace `curl` y marca órdenes como pagadas. Usá `hash_equals()` para comparar HMAC (evita timing attacks).
2. **Dedupe**: las pasarelas REENVÍAN webhooks (reintentos, at-least-once delivery). El mismo evento puede llegar 3 veces.
3. **Asíncrono**: si tardás, la pasarela hace timeout y reintenta → más duplicados.
4. **2xx rápido**: solo después de persistir el evento.

### Procesar el evento: NO confíes ciegamente en el payload

```php
final class ApplyPaymentResultAction
{
    public function handle(Payment $payment, GatewayPaymentStatus $status): void
    {
        DB::transaction(function () use ($payment, $status) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($payment->status === PaymentStatus::Succeeded) {
                return; // ya aplicado → idempotente
            }

            if ($status->isSuccessful()) {
                // Verificar MONTO y MONEDA contra lo que esperábamos
                if ($status->amountCents !== $payment->amount_cents || $status->currency !== $payment->currency) {
                    $payment->update(['status' => PaymentStatus::Failed, 'failure_code' => 'AMOUNT_MISMATCH']);
                    report(new PaymentAmountMismatch($payment, $status)); // alerta humana
                    return;
                }

                $payment->update([
                    'status' => PaymentStatus::Succeeded,
                    'provider_transaction_id' => $status->transactionId,
                    'succeeded_at' => now(),
                ]);

                event(new PaymentSucceeded($payment)); // Orders escucha → order paid + stock
                return;
            }

            $payment->update([
                'status' => PaymentStatus::Failed,
                'failure_code' => $status->code,
                'failure_message' => $status->message,
            ]);
            event(new PaymentFailed($payment));
        });
    }
}
```

> Patrón más paranoico (y recomendado si la pasarela lo permite): al recibir el webhook, **NO uses el payload para decidir**; usalo solo como "aviso" y llamá a `$gateway->fetchStatus($payment)`. Así, aunque alguien falsificara un webhook, el estado sale de la API de la pasarela.

`PaymentSucceeded` debe implementar `ShouldDispatchAfterCommit`. El listener de Orders que marca la orden como pagada puede ser síncrono (dentro del mismo flujo) para no quedar en estados intermedios raros.

## 6. Fallos de red y casos borde

| Situación | Qué pasa | Cómo lo cubrís |
|---|---|---|
| Se corta internet al apretar "Pagar" | Reintento del front | Idempotency-Key |
| Usuario paga y cierra la pestaña antes del redirect | Nunca vuelve a tu web | Webhook marca la orden pagada igual |
| El webhook nunca llega | Orden queda `pending` | Job de reconciliación consulta `fetchStatus` |
| Webhook llega 3 veces | Triple procesamiento | `unique(provider, event_id)` + chequeo de estado |
| Webhook llega ANTES que el redirect | Normal | El front consulta el estado, no lo asume |
| Timeout llamando a la pasarela al crear el checkout | ¿Se creó o no? | Reintentá con el MISMO `client_transaction_id`; o `fetchStatus` |
| Pago aprobado de orden expirada/cancelada | Plata cobrada sin orden activa | Re-reservar stock o reembolso automático + alerta (07-ordenes.md) |
| Monto del webhook ≠ monto de la orden | Manipulación o bug | Rechazar + alerta |
| Doble clic en "Reembolsar" en el admin | Doble reembolso | Lock + idempotency key en refund + estado |

## 7. Seguridad de pagos

- **Nunca** toques datos de tarjeta en tu servidor. Usá la cajita/redirect/tokenización de la pasarela. Así tu alcance PCI-DSS es mínimo (SAQ A).
- Credenciales de la pasarela solo en `.env`/secrets manager. Distintas para sandbox y producción.
- Logs: nunca loguees tokens, números de tarjeta ni CVV (aunque la pasarela te devuelva datos enmascarados, revisá).
- Webhook endpoint: firma obligatoria, rate limit, y si la pasarela publica sus IPs, allowlist en Cloudflare.
- Reembolsos solo desde admin con permiso específico (`can:refund-payments`) + auditoría (quién, cuándo, cuánto).

## 8. Testing obligatorio

- `FakeGateway` bindeado en tests.
- Tests de: doble checkout con misma key → 1 orden; webhook duplicado → 1 transición; monto alterado → rechazado; firma inválida → 401; orden expirada + pago tardío → camino de reembolso.
- `Http::fake()` + `Http::preventStrayRequests()` en los adaptadores.
