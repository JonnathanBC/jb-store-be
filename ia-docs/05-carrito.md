# Carrito de compras (guest y usuario)

## Tu propuesta, analizada

Planteaste: carrito en el cliente (cookie), el backend lee la cookie, verifica disponibilidad y devuelve precios/stock reales desde la DB.

La segunda mitad está PERFECTA: **el backend es la única fuente de verdad de precios y stock**. Eso no se negocia.

La primera mitad (carrito solo en el cliente) funciona, pero NO es lo que hace Amazon, y te explico por qué:

| | Carrito solo cliente (cookie/localStorage) | Carrito en servidor con token guest |
|---|---|---|
| Multi-dispositivo | ❌ Celu y laptop tienen carritos distintos | ✅ Al loguearse, mismo carrito |
| Carritos abandonados (mails de "¿te olvidaste algo?") | ❌ No sabés que existen | ✅ Tenés los datos |
| Analytics (qué se agrega y no se compra) | ❌ | ✅ |
| Límite de tamaño | Cookie: 4KB | Sin límite práctico |
| Carga en DB | Ninguna | Algo (se limpia con un job) |
| Complejidad | Menor | Un poco mayor |

**Amazon, Mercado Libre, Shopify**: carrito **en servidor**, asociado a un identificador anónimo (cookie) para invitados, y fusionado con el del usuario al hacer login.

## Recomendación: carrito en servidor + token guest

```
Invitado:  cookie `cart_token` (UUID, httpOnly)  →  carts.token
Logueado:  carts.user_id
Login:     merge(guest cart → user cart), borrar guest
```

### Tablas

```php
Schema::create('carts', function (Blueprint $table) {
    $table->id();
    $table->uuid('token')->unique();                       // identifica al guest
    $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
    $table->timestamp('expires_at')->nullable()->index();  // guest: 30 días
    $table->timestamps();
});

Schema::create('cart_items', function (Blueprint $table) {
    $table->id();
    $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
    $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
    $table->unsignedSmallInteger('quantity');
    $table->unsignedBigInteger('price_cents_at_add');      // SOLO para avisar "el precio cambió"
    $table->timestamps();
    $table->unique(['cart_id', 'product_variant_id']);     // agregar dos veces = sumar cantidad
});
```

> `price_cents_at_add` NO es el precio que se cobra. Sirve para mostrar "El precio de este ítem bajó/subió desde que lo agregaste" (Amazon lo hace). El precio cobrado se calcula SIEMPRE en el checkout desde la variante.

### Endpoints

```
GET    /api/v1/cart                 → carrito resuelto (precios/stock actuales)
POST   /api/v1/cart/items           { variant_id, quantity }
PATCH  /api/v1/cart/items/{item}    { quantity }
DELETE /api/v1/cart/items/{item}
```

### Identificar el carrito

```php
final class ResolveCartAction
{
    public function handle(Request $request): Cart
    {
        if ($user = $request->user()) {
            return Cart::firstOrCreate(['user_id' => $user->id], ['token' => Str::uuid()]);
        }

        $token = $request->cookie('cart_token');

        return Cart::where('token', $token)->whereNull('user_id')->first()
            ?? Cart::create(['token' => Str::uuid(), 'expires_at' => now()->addDays(30)]);
    }
}
```

El controller adjunta la cookie a la respuesta (`cookie('cart_token', $cart->token, 60*24*30, httpOnly: true, secure: true, sameSite: 'lax')`). Si tu front está en otro dominio y no comparte cookies, devolvé el token en la respuesta y que el front lo mande en un header `X-Cart-Token`.

### Respuesta resuelta (lo que pediste: datos reales de la DB)

```json
{
  "items": [
    {
      "id": 1,
      "variant_id": 101,
      "product": { "name": "Camiseta Básica", "slug": "camiseta-basica", "image_url": "..." },
      "options": "Negro / L",
      "quantity": 2,
      "unit_price_cents": 1500,
      "line_total_cents": 3000,
      "available": true,
      "max_quantity": 8,
      "warnings": ["PRICE_CHANGED"]
    }
  ],
  "subtotal_cents": 3000,
  "currency": "USD"
}
```

`warnings` posibles: `PRICE_CHANGED`, `OUT_OF_STOCK`, `QUANTITY_REDUCED`, `PRODUCT_UNAVAILABLE`. El front muestra el aviso; el usuario decide.

### Merge al hacer login

```php
final class MergeGuestCartAction
{
    public function handle(string $guestToken, User $user): void
    {
        DB::transaction(function () use ($guestToken, $user) {
            $guest = Cart::where('token', $guestToken)->whereNull('user_id')->lockForUpdate()->first();
            if (! $guest) return;

            $userCart = Cart::firstOrCreate(['user_id' => $user->id], ['token' => Str::uuid()]);

            foreach ($guest->items as $item) {
                $existing = $userCart->items()->firstWhere('product_variant_id', $item->product_variant_id);
                $existing
                    ? $existing->update(['quantity' => max($existing->quantity, $item->quantity)])
                    : $userCart->items()->create($item->only('product_variant_id', 'quantity', 'price_cents_at_add'));
            }

            $guest->delete();
        });
    }
}
```

Estrategia de merge: `max(qty)` evita duplicar cantidades si el usuario agregó lo mismo en ambos lados. Sumar también es válido; elegí y documentalo.

## Validaciones de stock: soft vs hard

- **Al agregar al carrito → check SOFT**: "¿hay disponible ahora?". NO reservás stock. Si reservás al agregar, cualquiera bloquea tu inventario llenando carritos (ataque clásico).
- **Al hacer checkout → check HARD + RESERVA** con update atómico (ver 04-productos.md y 07-ordenes.md).

## Limpieza

Job programado diario: borrar carritos guest con `expires_at < now()`.

```php
// routes/console.php
Schedule::command('carts:prune-expired')->daily();
```

## Alternativa válida: carrito solo cliente

Si querés arrancar más simple: carrito en `localStorage` con `[{variant_id, quantity}]` y un endpoint `POST /api/v1/cart/quote` que recibe esa lista y devuelve la respuesta resuelta de arriba. Mismo principio de seguridad (precios del servidor). Perdés multi-dispositivo y carritos abandonados. Migrar después a servidor es fácil porque el contrato de respuesta es el mismo.
