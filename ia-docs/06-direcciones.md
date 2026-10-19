# Direcciones

## Dos conceptos distintos (el error más común)

1. **Libreta de direcciones del usuario** (`addresses`): editables, borrables, "Casa", "Oficina".
2. **Dirección de la orden** (snapshot): COPIA inmutable al momento de comprar.

Si la orden solo guarda `address_id` y el cliente edita "Casa" mañana, tu orden de hace 3 meses ahora dice que se envió a otro lugar. Eso en un reclamo o en una auditoría es un desastre. Amazon copia la dirección a la orden. Vos también.

## Geografía Ecuador

Ecuador se organiza en **Provincia → Cantón → Parroquia**. Las calles son poco estandarizadas, por eso la **referencia** es casi obligatoria para el courier ("frente al parque, casa esquinera azul").

```php
Schema::create('provinces', function (Blueprint $table) {
    $table->id();
    $table->string('code', 4)->unique();   // código DPA (INEC)
    $table->string('name');
});

Schema::create('cantons', function (Blueprint $table) {
    $table->id();
    $table->foreignId('province_id')->constrained();
    $table->string('code', 6)->unique();
    $table->string('name');
});

Schema::create('parishes', function (Blueprint $table) {
    $table->id();
    $table->foreignId('canton_id')->constrained();
    $table->string('code', 8)->unique();
    $table->string('name');
});
```

Sembralas con un seeder desde la División Político Administrativa del INEC. Endpoints públicos cacheados para los selects encadenados:

```
GET /api/v1/geo/provinces
GET /api/v1/geo/provinces/{province}/cantons
GET /api/v1/geo/cantons/{canton}/parishes
```

(Cache de días: esto no cambia casi nunca.)

## Libreta de direcciones

```php
Schema::create('addresses', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('label')->nullable();                 // "Casa", "Oficina"
    $table->string('recipient_name');
    $table->string('phone', 20);
    $table->foreignId('province_id')->constrained();
    $table->foreignId('canton_id')->constrained();
    $table->foreignId('parish_id')->nullable()->constrained();
    $table->string('main_street');
    $table->string('secondary_street')->nullable();      // intersección
    $table->string('house_number', 20)->nullable();
    $table->string('reference', 500)->nullable();
    $table->string('postal_code', 10)->nullable();
    $table->decimal('latitude', 10, 7)->nullable();      // pin en mapa (opcional, ayuda al courier)
    $table->decimal('longitude', 10, 7)->nullable();
    $table->boolean('is_default_shipping')->default(false);
    $table->boolean('is_default_billing')->default(false);
    $table->timestamps();
    $table->softDeletes();
});
```

- Validá que `canton_id` pertenezca a `province_id` y `parish_id` a `canton_id` (regla custom en el FormRequest). Si no, alguien manda "Quito, provincia Guayas".
- Solo UNA default por tipo: al marcar una, desmarcá las demás en la misma transacción.
- Autorización: `AddressPolicy` (dueño) + siempre consultar desde `$request->user()->addresses()`.

## Datos de facturación (SRI)

En Ecuador la factura electrónica requiere identificación del comprador: **cédula (10 dígitos), RUC (13) o pasaporte**, o "Consumidor Final" (con límite de monto según normativa vigente del SRI — verificalo, cambia).

```php
Schema::create('billing_profiles', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('id_type');           // cedula | ruc | passport | final_consumer
    $table->string('id_number', 20);
    $table->string('business_name');     // razón social o nombre
    $table->string('email');
    $table->string('address');
    $table->string('phone', 20)->nullable();
    $table->timestamps();
});
```

Validá cédula/RUC con el algoritmo de dígito verificador (módulo 10 para cédula y RUC persona natural; módulo 11 para sociedades). Hay paquetes, pero es una función corta: hacela y testeala.

## Snapshot en la orden

```php
Schema::create('order_addresses', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->cascadeOnDelete();
    $table->string('type');                  // shipping | billing
    $table->string('recipient_name');
    $table->string('phone', 20);
    $table->string('province_name');         // ← NOMBRES, no solo IDs
    $table->string('canton_name');
    $table->string('parish_name')->nullable();
    $table->string('main_street');
    $table->string('secondary_street')->nullable();
    $table->string('house_number', 20)->nullable();
    $table->string('reference', 500)->nullable();
    $table->decimal('latitude', 10, 7)->nullable();
    $table->decimal('longitude', 10, 7)->nullable();
    $table->string('id_type')->nullable();   // billing
    $table->string('id_number', 20)->nullable();
    $table->timestamps();
});
```

Podés guardar además `province_id`/`canton_id` para reportes ("ventas por provincia"), pero los nombres van copiados igual.

Alternativa más simple: columnas `shipping_address` y `billing_address` tipo `json` en `orders`. Válido; perdés facilidad de reportes SQL.

## Guest checkout

El invitado no tiene libreta: la dirección va directo al snapshot de la orden + email/teléfono de contacto en la orden. Si después crea cuenta con ese email, podés ofrecer "guardar esta dirección".

## Costo de envío

El envío suele depender de provincia/cantón (Galápagos y zonas rurales cuestan distinto). Tabla `shipping_rates(province_id, canton_id nullable, price_cents, eta_days)`. El cálculo lo hace el backend en el checkout, nunca el front.
