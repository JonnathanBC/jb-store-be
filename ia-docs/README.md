# ia-docs — Guía de arquitectura JB Store (backend)

Stack verificado en el repo: **Laravel 13.31**, **PHP ^8.3**. E-commerce mediano, API consumida por un frontend web separado.

Los archivos están **numerados en orden de implementación**: cada paso se apoya en el anterior.

| # | Archivo | Qué cubre | Depende de |
|---|---|---|---|
| 00 | [00-estructura-modular.md](00-estructura-modular.md) | Screaming architecture / monolito modular, estructura de carpetas, migraciones, actions, events, policies vs middleware, scopes, requests, resources. Nota de escalado y Keycloak al final | — (la BASE, leer primero) |
| 01 | [01-autenticacion.md](01-autenticacion.md) | Instalación de Sanctum paso a paso, tipos de rutas (pública / cliente / admin), roles | 00 |
| 02 | [02-seguridad.md](02-seguridad.md) | Cloudflare, rate limiting, headers, hardening | 01 |
| 03 | [03-storage.md](03-storage.md) | Cloudinary vs S3/R2, RustFS local, guardar `path` vs `url` | 00 |
| 04 | [04-productos.md](04-productos.md) | Catálogo, variantes (talla/color), stock por variante, imágenes | 03 |
| 05 | [05-carrito.md](05-carrito.md) | Carrito guest y logueado, merge, validación de precios/stock | 01, 04 |
| 06 | [06-direcciones.md](06-direcciones.md) | Direcciones (Ecuador: provincia/cantón/parroquia), snapshot en la orden | 01 |
| 07 | [07-ordenes.md](07-ordenes.md) | Máquina de estados de la orden, reserva de stock, webhooks | 04, 05, 06 |
| 08 | [08-pagos.md](08-pagos.md) | Pasarelas en Ecuador, idempotencia, cobros duplicados, fallos de red | 07 |

## Reglas transversales (aplican a TODOS los módulos)

1. **Dinero en enteros (centavos)**. Nunca `float`. `price_cents = 1999` → $19.99. Moneda: USD.
2. **El cliente NUNCA manda precios**. Manda `variant_id` + `quantity`. El backend calcula todo.
3. **Snapshots en la orden**. Precio, nombre, SKU, dirección: se COPIAN a la orden. Si mañana cambia el producto, la orden histórica no cambia.
4. **El webhook es la verdad del pago**, no el redirect del navegador.
5. **Todo lo que toca plata o stock va en transacción** y con locks o updates condicionales.
6. **Módulos se comunican por Actions públicas o Events**, no metiéndose en las tablas del otro.
