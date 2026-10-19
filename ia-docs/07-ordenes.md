# Órdenes: estados, reserva de stock y webhooks

## Principio central

> **La orden cambia a "pagada" SOLO cuando la pasarela CONFIRMA el cobro** (webhook o consulta servidor-a-servidor). Nunca porque el navegador volvió a `/checkout/success`.

¿Por qué? Porque el redirect lo controla el navegador del usuario: se puede cortar el internet, cerrar la pestaña, o alguien puede escribir la URL de éxito a mano. El webhook viaja de servidor a servidor, firmado.

## Estado de la orden vs estado del pago

Amazon los separa, y vos también deberías. Una orden puede tener varios intentos de pago (falla la tarjeta, prueba otra).

```
orders.status          → ciclo de vida del pedido
payments.status        → cada intento de cobro (ver 08-pagos.md)
```

## Máquina de estados de la orden

```
                 ┌──────────────► cancelled (expiró / usuario canceló)
                 │
 pending_payment ─┼──► paid ──► processing ──► shipped ──► delivered
                 │       │                                    │
                 │       └──► refunded / partially_refunded ◄─┘
                 │
                 └──► payment_failed ──► (reintento) pending_payment
```

```php
enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case PaymentFailed = 'payment_failed';
    case Paid = 'paid';
    case Processing = 'processing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Paid, self::PaymentFailed, self::Cancelled],
            self::PaymentFailed => [self::PendingPayment, self::Cancelled],
            self::Paid => [self::Processing, self::Refunded],
            self::Processing => [self::Shipped, self::Refunded],
            self::Shipped => [self::Delivered],
            self::Delivered => [self::Refunded],
            self::Cancelled, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isCancellable(): bool
    {
        return in_array($this, [self::PendingPayment, self::PaymentFailed], true);
    }
}
```

**Regla**: NADIE hace `$order->update(['status' => ...])` suelto. Todo pasa por una Action que valida la transición y registra historial:

```php
final class TransitionOrderStatusAction
{
    public function handle(Order $order, OrderStatus $to, ?string $reason = null, ?int $actorId = null): bool
    {
        return DB::transaction(function () use ($order, $to, $reason, $actorId) {
            $from = $order->status;

            if (! $from->canTransitionTo($to)) {
                throw new InvalidOrderTransition($from, $to);
            }

            // Update condicional: si otro proceso ya cambió el estado, no pisamos.
            $affected = Order::whereKey($order->id)
                ->where('status', $from)
                ->update(['status' => $to]);

            if ($affected === 0) {
                return false; // alguien llegó primero (ej. webhook duplicado)
            }

            $order->statusHistory()->create([
                'from' => $from, 'to' => $to, 'reason' => $reason, 'actor_id' => $actorId,
            ]);

            return true;
        });
    }
}
```

## Tablas

```php
Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->ulid('public_id')->unique();               // lo que ve el cliente: /orders/01J...
    $table->string('number')->unique();                // "JB-2026-000123" para humanos
    $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = guest
    $table->string('email');                           // contacto (guest o user)
    $table->string('status')->index();
    $table->unsignedBigInteger('subtotal_cents');
    $table->unsignedBigInteger('discount_cents')->default(0);
    $table->unsignedBigInteger('shipping_cents')->default(0);
    $table->unsignedBigInteger('tax_cents');           // IVA
    $table->unsignedBigInteger('total_cents');
    $table->char('currency', 3)->default('USD');
    $table->timestamp('reserved_until')->nullable()->index(); // expiración de la reserva de stock
    $table->timestamp('paid_at')->nullable();
    $table->timestamps();
});

Schema::create('order_items', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->cascadeOnDelete();
    $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
    // SNAPSHOT: lo que se vendió, tal como era
    $table->string('sku');
    $table->string('product_name');
    $table->string('variant_label');                   // "Negro / L"
    $table->string('image_path')->nullable();
    $table->unsignedBigInteger('unit_price_cents');
    $table->unsignedSmallInteger('quantity');
    $table->unsignedBigInteger('line_total_cents');
    $table->timestamps();
});

Schema::create('order_status_history', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->cascadeOnDelete();
    $table->string('from')->nullable();
    $table->string('to');
    $table->string('reason')->nullable();
    $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); // null = sistema/webhook
    $table->timestamp('created_at')->useCurrent();
});
```

> IVA: en Ecuador hoy es 15% (verificá vigencia). Definí si tus precios de catálogo INCLUYEN IVA (lo normal en B2C) y calculá el desglose en la orden. Guardá la tasa aplicada en la orden si puede cambiar.

## Flujo de checkout completo

```
1. POST /api/v1/checkout  (Idempotency-Key: <uuid>)
   └─ CreateOrderFromCartAction (TRANSACCIÓN):
        a. Leer carrito
        b. Para cada ítem: reservar stock con update atómico (04-productos.md)
           → si alguno falla: rollback, 409 con qué ítem no hay
        c. Recalcular precios DESDE LA DB, envío, IVA, descuentos
        d. Crear order (pending_payment, reserved_until = now + 30 min)
        e. Crear order_items (snapshot) y order_addresses (snapshot)
   └─ CreatePaymentAction → crea `payments` (pending) y la sesión en la pasarela
   └─ Respuesta: { order_public_id, payment_url | client_token }

2. Usuario paga en la pasarela

3. Pasarela → POST /api/v1/webhooks/{provider}   (la VERDAD)
   └─ verificar firma → guardar evento (dedupe) → job
   └─ job: payment → succeeded; order → paid; stock: reserved→vendido; limpiar carrito
   └─ OrderPaid event (after commit) → mail, factura SRI, notificar bodega

4. Navegador vuelve a /checkout/return?order=01J...
   └─ El front hace GET /api/v1/orders/01J... y muestra el estado REAL
      ("Procesando tu pago..." si todavía es pending; hace polling unos segundos)
```

### Confirmar stock al pagar

```php
// dentro de la transacción del paso 3
ProductVariant::whereKey($item->product_variant_id)->update([
    'stock' => DB::raw("stock - {$item->quantity}"),
    'reserved' => DB::raw("reserved - {$item->quantity}"),
]);
```

(Con `$item->quantity` casteado a int; nunca interpoles input del usuario en `DB::raw`.)

## Expiración de reservas

Si el usuario no paga en 30 minutos, el stock reservado tiene que volver.

```php
// routes/console.php
Schedule::job(new ReleaseExpiredReservations)->everyFiveMinutes();
```

El job: órdenes `pending_payment` con `reserved_until < now()` → **antes de cancelar, consultar a la pasarela** si el pago existe (el webhook pudo haberse demorado) → si no hay pago: `cancelled` + `reserved -= qty`.

⚠️ Caso borde importante: llega el webhook de pago de una orden YA cancelada por expiración. No la "revivas" a ciegas: intentá re-reservar stock; si hay, pasala a `paid`; si no hay, marcala para **reembolso automático** y alertá. Este caso existe, va a pasar, y es el que separa un sistema serio de uno amateur.

## Reconciliación

Job cada X minutos: payments `pending` con más de N minutos → consultar estado en la pasarela por API. Atrapa webhooks perdidos. Los webhooks fallan; tu sistema no puede depender de que lleguen el 100% de las veces.

## Endpoints

```
Cliente (auth:sanctum, OrderPolicy):
GET   /api/v1/me/orders
GET   /api/v1/me/orders/{order:public_id}
POST  /api/v1/me/orders/{order:public_id}/cancel     ->can('cancel', 'order')

Guest:
GET   /api/v1/orders/lookup?number=JB-...&email=...   (rate limited fuerte)

Admin (can:access-admin):
GET   /api/v1/admin/orders?status=paid
POST  /api/v1/admin/orders/{order}/ship              { tracking_number, carrier }
POST  /api/v1/admin/orders/{order}/refund

Webhooks (sin auth de usuario; firma obligatoria):
POST  /api/v1/webhooks/{provider}
```
