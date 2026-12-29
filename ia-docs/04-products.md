# Productos, variantes y stock (estilo Amazon)

## El problema

"Camiseta Básica" no es una sola unidad vendible: lo que se compra y se descuenta de inventario es **"Camiseta Básica, Talla L, Color Negro"**. Si el stock vive en `products`, pierdes trazabilidad por SKU y no puedes asignar precios, códigos o fotos distintos por combinación.

El modelo separa **catálogo/ficha (`products`)**, **ejes de variación (`product_options` y `product_option_values`)** y **unidad comprable (`product_variants`)**.

## Modelo de datos

```text
categories ──< products ──< product_options ──< product_option_values
                   │                                     │
                   ├──< product_variants >────── variant_option_values (pivot)
                   │          │
                   └──< product_images (opcional: ligada a option_value_id o variant_id)
```

### Para qué sirve cada tabla y qué valores puede tener

| Tabla                   | Rol                                                    | Ejemplos de datos / columnas clave                                                       |
| :---------------------- | :----------------------------------------------------- | :--------------------------------------------------------------------------------------- |
| `categories`            | Árbol de categorías (`parent_id`, `slug`)              | Ropa > Hombre > Camisetas                                                                |
| `products`              | Ficha padre / vitrina (SEO, marca, specs)              | `name`: "Camiseta Básica", `slug`: `camiseta-basica`                                     |
| `product_options`       | Dimensiones que cambian la variante                    | `name`: `Color`, `Talla`, `Almacenamiento`, `Voltaje`                                    |
| `product_option_values` | Valores permitidos dentro de una opción                | `Color`: `Negro` (`#000000`), `Blanco` (`#FFFFFF`); `Talla`: `S`, `M`, `L`               |
| `product_variants`      | **SKU comprable** (precio, stock, reserva, firma)      | `sku`: `CAM-BAS-NEG-L`, `price_cents`: `1500`, `options_signature`: `optval:1\|optval:7` |
| `variant_option_values` | Pivote N:M entre variante y valores elegidos           | `product_variant_id` + `product_option_value_id`                                         |
| `product_images`        | Galería; opcionalmente vinculada a un valor o variante | Foto negra → `product_option_value_id` de `Negro`                                        |

### Reglas de `product_options` y `product_option_values`

- **¿Qué va en `product_options`?** Solo dimensiones que generan SKUs distintos (talla, color, capacidad, corte, pack de unidades).
- **¿Qué NO va en `product_options`?** Atributos puramente informativos (material, país de origen, cuidados de lavado). Esos van en `specs` (`jsonb` en `products`) o en un catálogo descriptivo aparte para no explotar combinaciones.
- **Nombre de la opción:** conviene guardar `name` visible (ej. `Color`) y, si filtras entre productos en el futuro, un `code` o `slug` normalizado (ej. `color`, `size`) para evitar duplicados por mayúsculas o sinónimos.
- **Valores (`meta`):** en `product_option_values`, `meta` guarda datos de presentación (ej. `{"hex":"#111827"}` para swatches), no lógica de negocio.

## Relaciones entre `products`, `product_options` y `product_option_values`

- **`products` ↔ `product_options`:** Uno a muchos (`HasMany`). Cada producto define sus propios ejes (`product_id` en `product_options`).
- **`product_options` ↔ `product_option_values`:** Uno a muchos (`HasMany`). Cada valor pertenece a una sola opción (`product_option_id`).
- **`products` ↔ `product_option_values`:** **No es un `BelongsToMany` directo** porque no existe una tabla pivote `product_option_value_product`. Si necesitas consultar los valores de un producto desde `Product`, usa `HasManyThrough` a través de `product_options` (o cárgalos vía `options.values`).
- **`product_variants` ↔ `product_option_values`:** Muchos a muchos (`BelongsToMany`) mediante la tabla pivote `variant_option_values`.
- **`product_variants` ↔ `products`:** Muchos a uno (`BelongsTo`); cada variante pertenece a un `product_id`.

### Modelos Eloquent (Laravel 13)

```php
<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

final class Product extends Model
{
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('position');
    }

    public function optionValues(): HasManyThrough
    {
        return $this->hasManyThrough(ProductOptionValue::class, ProductOption::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }
}

final class ProductOption extends Model
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProductOptionValue::class)->orderBy('position');
    }
}

final class ProductOptionValue extends Model
{
    public function option(): BelongsTo
    {
        return $this->belongsTo(ProductOption::class, 'product_option_id');
    }

    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductVariant::class,
            'variant_option_values',
            'product_option_value_id',
            'product_variant_id',
        );
    }
}

final class ProductVariant extends Model
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductOptionValue::class,
            'variant_option_values',
            'product_variant_id',
            'product_option_value_id',
        );
    }
}
```

## Migraciones (PostgreSQL)

```php
Schema::create('product_options', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->cascadeOnDelete();
    $table->string('name'); // "Color", "Talla"
    $table->string('code'); // "color", "size"
    $table->unsignedTinyInteger('position')->default(0);
    $table->timestamps();

    $table->unique(['product_id', 'code']);
});

Schema::create('product_option_values', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_option_id')->constrained()->cascadeOnDelete();
    $table->string('value'); // "Negro", "L"
    $table->string('normalized_value'); // "negro", "l"
    $table->jsonb('meta')->nullable(); // {"hex":"#000000"}
    $table->unsignedTinyInteger('position')->default(0);
    $table->timestamps();

    $table->unique(['product_option_id', 'normalized_value']);
});

Schema::create('product_variants', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->cascadeOnDelete();
    $table->string('sku')->unique();
    $table->unsignedBigInteger('price_cents');
    $table->unsignedBigInteger('compare_at_price_cents')->nullable();
    $table->unsignedInteger('stock')->default(0);
    $table->unsignedInteger('reserved')->default(0);
    $table->string('options_signature');
    $table->boolean('is_active')->default(true);
    $table->timestamps();

    $table->unique(['product_id', 'options_signature']);
});

Schema::create('variant_option_values', function (Blueprint $table) {
    $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
    $table->foreignId('product_option_value_id')->constrained()->cascadeOnDelete();
    $table->primary(['product_variant_id', 'product_option_value_id']);
});
```

### Firma canónica (`options_signature`) y reglas de integridad

- Genera `options_signature` en una Action a partir de los IDs ordenados de `product_option_values` (ej. `optval:1|optval:7`, o `default` si el producto no tiene opciones). Usar IDs evita colisiones por mayúsculas, acentos o renombrados del swatch.
- Valida en la Action / FormRequest que todos los `product_option_value_id` pertenezcan a `product_options` del mismo `product_id` y que no haya dos valores de la misma `product_option_id` en una sola variante (no `S` y `M` a la vez).
- Agrega en PostgreSQL una restricción `CHECK (reserved <= stock)` para evitar reservas mayores al stock físico.
- Mantén siempre una variante por defecto (`default`) para productos simples, así carrito, órdenes y checkout trabajan con `variant_id` sin bifurcaciones.

## Stock disponible y reserva atómica

```text
disponible = stock - reserved
```

- Al iniciar checkout/reserva, ejecuta el `increment('reserved', $qty)` condicional con `whereRaw('stock - reserved >= ?', [$qty])` dentro de una transacción.
- Al confirmar pago: descuenta `stock` y `reserved` en la misma operación (o registra movimiento en ledger de inventario).
- Al cancelar/expirar orden: decrementa `reserved`.
- Cuando tengas múltiples bodegas, migra el saldo a `inventory_levels(variant_id, warehouse_id, stock, reserved)`.

## Contrato JSON del storefront

`GET /api/v1/products/camiseta-basica`

```json
{
    "id": 10,
    "name": "Camiseta Básica",
    "options": [
        {
            "id": 1,
            "code": "color",
            "name": "Color",
            "values": [
                { "id": 1, "value": "Negro", "meta": { "hex": "#000000" } },
                { "id": 2, "value": "Blanco", "meta": { "hex": "#FFFFFF" } }
            ]
        },
        {
            "id": 2,
            "code": "size",
            "name": "Talla",
            "values": [
                { "id": 5, "value": "S", "meta": null },
                { "id": 6, "value": "M", "meta": null },
                { "id": 7, "value": "L", "meta": null }
            ]
        }
    ],
    "variants": [
        {
            "id": 101,
            "sku": "CAM-NEG-L",
            "option_value_ids": [1, 7],
            "price_cents": 1500,
            "in_stock": true
        },
        {
            "id": 102,
            "sku": "CAM-NEG-S",
            "option_value_ids": [1, 5],
            "price_cents": 1500,
            "in_stock": false
        }
    ],
    "images": [{ "url": "...", "option_value_id": 1 }]
}
```
