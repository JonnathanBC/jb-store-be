# Productos, variantes y stock (estilo Amazon)

## El problema

"Camiseta Básica" no es UNA cosa que se vende. Lo que se vende es **"Camiseta Básica, Negra, L"**. Cada combinación tiene su propio stock, su propio SKU y a veces su propio precio. Si guardás el stock en `products`, ya perdiste: no sabés cuántas L negras te quedan.

Amazon lo modela como **parent (producto) → children (variantes/SKUs)**. Hacemos lo mismo.

## Modelo de datos

```
categories ──< products ──< product_options ──< product_option_values
                   │                                   │
                   └──< product_variants >──── variant_option_values (pivot)
                   │          │
                   └──< product_images (opcional: ligada a un option_value, ej. color)
```

| Tabla | Para qué | Ejemplo |
|---|---|---|
| `products` | Lo que el cliente ve como "un producto" | Camiseta Básica |
| `product_options` | Dimensiones de variación del producto | Color, Talla |
| `product_option_values` | Valores posibles de cada opción | Negro, Blanco / S, M, L |
| `product_variants` | **La unidad vendible (SKU)**: stock y precio | CAM-BAS-NEG-L, stock 12 |
| `variant_option_values` | Qué valores definen cada variante | variante 7 = {Negro, L} |
| `product_images` | Imágenes, opcionalmente por color | foto negra → value "Negro" |

### Migraciones

```php
Schema::create('product_options', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->cascadeOnDelete();
    $table->string('name');              // "Color", "Talla"
    $table->unsignedTinyInteger('position')->default(0);
    $table->unique(['product_id', 'name']);
});

Schema::create('product_option_values', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_option_id')->constrained()->cascadeOnDelete();
    $table->string('value');             // "Negro", "L"
    $table->string('meta')->nullable();  // ej. hex "#000000" para el swatch
    $table->unsignedTinyInteger('position')->default(0);
    $table->unique(['product_option_id', 'value']);
});

Schema::create('product_variants', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->cascadeOnDelete();
    $table->string('sku')->unique();
    $table->unsignedBigInteger('price_cents');                 // precio de ESTA variante
    $table->unsignedBigInteger('compare_at_price_cents')->nullable(); // precio tachado
    $table->unsignedInteger('stock')->default(0);
    $table->unsignedInteger('reserved')->default(0);           // reservado por checkouts en curso
    $table->string('options_signature');                       // "color:negro|talla:l" ordenado
    $table->boolean('is_active')->default(true);
    $table->timestamps();
    $table->unique(['product_id', 'options_signature']);       // no dos variantes {Negro, L}
});

Schema::create('variant_option_values', function (Blueprint $table) {
    $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
    $table->foreignId('product_option_value_id')->constrained()->cascadeOnDelete();
    $table->primary(['product_variant_id', 'product_option_value_id']);
});
```

### ¿Por qué `options_signature`?

Una constraint UNIQUE sobre un pivot no puede garantizar "no existe otra variante con exactamente {Negro, L}". La firma ordenada (`color:negro|talla:l`) + `unique(product_id, options_signature)` lo garantiza en la DB, que es donde las garantías importan. La genera la Action al crear la variante.

### Producto sin variantes

Igual creá **una variante por defecto** (sin opciones, signature `default`). Así carrito, órdenes y stock SIEMPRE trabajan con `variant_id`. Un solo camino de código, cero `if ($product->hasVariants())`.

## Stock disponible

```
disponible = stock - reserved
```

- `stock`: unidades físicas.
- `reserved`: unidades "apartadas" por órdenes `pending_payment` (ver 07-ordenes.md).

### Descontar sin race conditions

Dos personas compran la última L negra al mismo tiempo. Si hacés "leer stock → if > 0 → restar", vendés 2 de 1. Solución: **update condicional atómico**:

```php
$affected = ProductVariant::whereKey($variantId)
    ->whereRaw('stock - reserved >= ?', [$qty])
    ->increment('reserved', $qty);

if ($affected === 0) {
    throw new OutOfStockException($variantId);
}
```

La DB hace el check y el update en una sola operación. Gana uno, el otro recibe "sin stock". Alternativa: `lockForUpdate()` dentro de una transacción (más legible, más contención).

### ¿Cuándo una tabla `inventory` separada?

Cuando tengas **múltiples bodegas** (Quito, Guayaquil) → `inventory_levels(variant_id, warehouse_id, stock, reserved)`. Hasta entonces, stock en la variante es suficiente. No lo sobrediseñes antes.

## Cómo lo consume el frontend (selector tipo Amazon)

`GET /api/v1/products/camiseta-basica`

```json
{
  "id": 10,
  "name": "Camiseta Básica",
  "options": [
    { "name": "Color", "values": [{ "id": 1, "value": "Negro", "meta": "#000" }, { "id": 2, "value": "Blanco", "meta": "#fff" }] },
    { "name": "Talla", "values": [{ "id": 5, "value": "S" }, { "id": 6, "value": "M" }, { "id": 7, "value": "L" }] }
  ],
  "variants": [
    { "id": 101, "sku": "CAM-NEG-L", "option_value_ids": [1, 7], "price_cents": 1500, "in_stock": true },
    { "id": 102, "sku": "CAM-NEG-S", "option_value_ids": [1, 5], "price_cents": 1500, "in_stock": false }
  ],
  "images": [{ "url": "...", "option_value_id": 1 }]
}
```

El front arma la matriz: al elegir "Negro", deshabilita las tallas sin stock. Al agregar al carrito manda **solo `variant_id: 101` y `quantity`**.

> En el storefront exponé `in_stock` (o "quedan pocas" si `< 5`), no el número exacto. El número exacto es info para el admin y para tu competencia.

## Atributos descriptivos vs opciones de variante

- **Opción de variante** (cambia el SKU/stock): Color, Talla.
- **Atributo descriptivo** (solo informa/filtra): Material: algodón, Género: unisex.

Atributos → `product_attributes` o una columna `jsonb` `specs` en `products`. Si necesitás filtrar por ellos de forma pesada, eso va al motor de búsqueda (Meilisearch), no a joins.

## Categorías

- Árbol con `parent_id` (Ropa > Hombre > Camisetas). Para árboles profundos y consultas de "todos los descendientes", `kalnoy/nestedset`.
- Producto con una categoría principal (`category_id`) + opcional pivot `category_product` para categorías secundarias.
- `slug` único para URLs SEO.
