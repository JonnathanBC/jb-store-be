# Backend — Estructura modular (Screaming Architecture)

## 1. La idea

"Screaming architecture" = que al abrir `app/` la carpeta te GRITE de qué es el negocio ("¡soy un e-commerce!"), no de qué framework usás. En vez de:

```
app/Http/Controllers/  (todos los controllers mezclados)
app/Models/            (todos los modelos mezclados)
```

tenés:

```
app/Modules/Catalog/
app/Modules/Cart/
app/Modules/Orders/
app/Modules/Payments/
```

Esto es un **monolito modular**: un solo deploy, una sola DB, pero con fronteras claras. Es EXACTAMENTE lo que conviene para un e-commerce mediano. Microservicios hoy serían pagar el costo de un rascacielos para construir una casa.

## 2. Módulos propuestos

| Módulo      | Responsabilidad                                           | Tablas principales                                       |
| ----------- | --------------------------------------------------------- | -------------------------------------------------------- |
| `Shared`    | Cosas transversales: `Money`, enums base, traits, helpers | —                                                        |
| `Users`     | Usuarios, perfil, roles                                   | `users`, `roles` (si aplica)                             |
| `Auth`      | Login, registro, reset password, verificación email       | `personal_access_tokens`, `password_reset_tokens`        |
| `Catalog`   | Productos, categorías, marcas, variantes, imágenes        | `products`, `categories`, `product_variants`, ...        |
| `Inventory` | Stock y reservas                                          | `stock_reservations` (stock vive en variantes al inicio) |
| `Cart`      | Carritos guest/usuario                                    | `carts`, `cart_items`                                    |
| `Addresses` | Direcciones del cliente, geografía Ecuador                | `addresses`, `provinces`, `cantons`, `parishes`          |
| `Orders`    | Órdenes, ítems, estados                                   | `orders`, `order_items`, `order_status_history`          |
| `Payments`  | Pasarela, intentos de pago, webhooks                      | `payments`, `payment_webhook_events`                     |
| `Shipping`  | Métodos y costos de envío (después)                       | `shipping_methods`, `shipments`                          |
| `Admin`     | (opcional) dashboards/reportes que cruzan módulos         | —                                                        |

> ¿`Products` y `Categories` separados o juntos en `Catalog`? Recomiendo **`Catalog`**: categorías, productos y variantes cambian juntos y siempre se consultan juntos. Separarlos te obliga a cruzar fronteras todo el tiempo. Un módulo = un **contexto de negocio**, no una tabla.

## 3. Estructura de UN módulo

```
app/Modules/Catalog/
├── CatalogServiceProvider.php      # registra rutas, migraciones, policies, events
├── Actions/                        # casos de uso (lógica de negocio)
│   ├── CreateProductAction.php
│   ├── UpdateProductAction.php
│   └── AdjustVariantStockAction.php
├── Models/
│   ├── Product.php
│   ├── Category.php
│   └── ProductVariant.php
├── Enums/
│   └── ProductStatus.php
├── DTOs/                           # datos tipados de entrada a las Actions
│   └── ProductData.php
├── Events/
│   └── ProductPublished.php
├── Listeners/
├── Policies/
│   └── ProductPolicy.php
├── QueryFilters/                   # filtros del listado (?category=, ?min_price=)
│   └── ProductFilters.php
├── Http/
│   ├── Controllers/
│   │   ├── Storefront/ProductController.php   # público
│   │   └── Admin/ProductController.php        # admin
│   ├── Requests/
│   │   ├── Admin/StoreProductRequest.php
│   │   └── Admin/UpdateProductRequest.php
│   ├── Resources/
│   │   ├── ProductResource.php
│   │   └── ProductVariantResource.php
│   └── Middleware/                 # solo si es específico del módulo
├── Routes/
│   ├── storefront.php
│   └── admin.php
├── Database/
│   ├── Migrations/
│   ├── Factories/
│   └── Seeders/
└── Tests/                          # opcional; o en tests/Feature/Catalog
```

### ⚠️ Ojo: `Actions` NO van dentro de `Http/`

En tu idea pusiste `app/Modules/Users/Http/Actions`. Entiendo la intención, pero está mal ubicado, y te explico POR QUÉ: una Action es lógica de negocio. `CreateOrderAction` la vas a llamar desde un controller, pero también desde un Job, un comando Artisan, un listener o un test. Si vive en `Http/`, estás diciendo que el negocio depende de HTTP. Al revés: **HTTP es un adaptador que llama al negocio.**

```
Http/Controller  →  Action  →  Models / otras Actions / Events
Job              →  Action
Command          →  Action
```

## 4. Registro del módulo

`App\` ya apunta a `app/` en `composer.json`, así que `App\Modules\Catalog\...` autoloadea sin tocar nada.

```php
// app/Modules/Catalog/CatalogServiceProvider.php
namespace App\Modules\Catalog;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Policies\ProductPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CatalogServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/Routes/storefront.php');

        Route::prefix('api/v1/admin')
            ->middleware(['api', 'auth:sanctum', 'can:access-admin'])
            ->group(__DIR__.'/Routes/admin.php');

        // La auto-discovery de policies busca App\Policies\{Model}Policy.
        // Con módulos NO la encuentra → registrala explícito.
        Gate::policy(Product::class, ProductPolicy::class);
    }
}
```

```php
// bootstrap/providers.php
return [
    App\Providers\AppServiceProvider::class,
    App\Modules\Catalog\CatalogServiceProvider::class,
    App\Modules\Orders\OrdersServiceProvider::class,
    // ...
];
```

### Factories en módulos

La convención de factories busca `Database\Factories\{Model}Factory`. En módulos, decile cuál es:

```php
use App\Modules\Catalog\Database\Factories\ProductFactory;

class Product extends Model
{
    use HasFactory;

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }
}
```

### Crear migraciones en el módulo

```sh
php artisan make:migration create_products_table --path=app/Modules/Catalog/Database/Migrations
```

## 5. Migraciones — buenas prácticas

- **Una migración por cambio**, nunca editar una migración ya corrida en producción. Cambio nuevo = migración nueva.
- **Foreign keys explícitas** con `constrained()` y decisión consciente de `cascadeOnDelete()` / `restrictOnDelete()`. En e-commerce, órdenes con `restrictOnDelete` hacia usuarios (o `nullOnDelete`): NUNCA borrar órdenes en cascada.
- **Índices** en todo lo que filtrás/ordenás: `slug` (unique), `status`, `category_id`, `created_at`.
- **Dinero**: `unsignedBigInteger('price_cents')`.
- **Soft deletes** en catálogo (`products`) para no romper historiales. En órdenes, no se borran: se cancelan.
- **ULIDs/UUIDs públicos** para lo que se expone en URLs sensibles (órdenes): `$table->ulid('public_id')->unique()`. Evita que alguien enumere `/orders/1, /orders/2...`.
- `enum` de DB: preferí `string` + **PHP Enum** con cast. Cambiar un enum de MySQL/Postgres es doloroso.

```php
Schema::create('products', function (Blueprint $table) {
    $table->id();
    $table->foreignId('category_id')->constrained()->restrictOnDelete();
    $table->string('name');
    $table->string('slug')->unique();
    $table->text('description')->nullable();
    $table->string('status')->default('draft')->index(); // ProductStatus enum
    $table->unsignedBigInteger('base_price_cents');
    $table->timestamps();
    $table->softDeletes();
});
```

## 6. Models

```php
namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = ['category_id', 'name', 'slug', 'description', 'status', 'base_price_cents'];

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'base_price_cents' => 'integer',
        ];
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', ProductStatus::Published);
    }

    public function variants() { return $this->hasMany(ProductVariant::class); }
}
```

En `AppServiceProvider::boot()`:

```php
Model::preventLazyLoading(! app()->isProduction()); // te grita los N+1 en dev
Model::shouldBeStrict(! app()->isProduction());      // + atributos inexistentes y mass assignment silencioso
```

## 7. Actions (casos de uso)

Una clase = un caso de uso. Método público único (`handle` o `execute`, elegí uno y sé consistente).

```php
namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\DTOs\ProductData;
use App\Modules\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateProductAction
{
    public function handle(ProductData $data): Product
    {
        return DB::transaction(function () use ($data) {
            $product = Product::create([
                'category_id' => $data->categoryId,
                'name' => $data->name,
                'slug' => Str::slug($data->name),
                'base_price_cents' => $data->basePriceCents,
            ]);

            foreach ($data->variants as $variant) {
                $product->variants()->create($variant->toArray());
            }

            return $product;
        });
    }
}
```

Controller flaquito:

```php
public function store(StoreProductRequest $request, CreateProductAction $action): ProductResource
{
    $product = $action->handle(ProductData::fromRequest($request));

    return new ProductResource($product->load('variants'));
}
```

**Regla**: el controller NO tiene lógica de negocio. Recibe → valida (Request) → autoriza → llama Action → devuelve Resource.

## 8. Form Requests

- Validación + autorización del input.
- `authorize()` para checks que dependen del recurso.
- Nunca uses `$request->all()` para crear modelos. Usá `$request->validated()` o un DTO.

```php
class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'base_price_cents' => ['sometimes', 'integer', 'min:0'],
            'category_id' => ['sometimes', 'exists:categories,id'],
        ];
    }
}
```

## 9. API Resources

- Son el **contrato** de tu API. Nunca devuelvas un modelo crudo (filtrás `password`, columnas internas, etc.).
- Resources distintos para storefront y admin si exponen cosas distintas (`AdminProductResource` muestra costo, stock exacto; el público muestra `in_stock: true`).
- `whenLoaded()` para relaciones → evita N+1 accidentales.

```php
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'price' => ['amount_cents' => $this->base_price_cents, 'currency' => 'USD'],
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
        ];
    }
}
```

## 10. Events & Listeners

Para efectos secundarios que NO son parte del caso de uso principal: mails, analytics, limpiar carrito, notificar al admin.

```php
// Orders/Events/OrderPaid.php
class OrderPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Order $order) {}
}
```

`ShouldDispatchAfterCommit` es CLAVE: si la transacción hace rollback, el evento no se dispara. Sin esto podés mandar "¡Gracias por tu compra!" de una orden que no existe.

Listeners pesados → `implements ShouldQueue`. Los listeners se auto-descubren solo en `app/Listeners`; en módulos registralos en el provider:

```php
Event::listen(OrderPaid::class, SendOrderConfirmationEmail::class);
```

**Regla de oro**: si algo DEBE pasar sí o sí junto con la operación (descontar stock al pagar), va en la Action/transacción, no en un listener asíncrono. Listeners para lo que puede reintentarse o fallar sin romper la consistencia.

## 11. Middleware

- Configuración global en `bootstrap/app.php` (`->withMiddleware()`). En Laravel 11+ ya no existe `Kernel.php`.
- Middleware = preocupaciones **transversales de HTTP**: auth, rate limiting, CORS, locale, `Idempotency-Key`, forzar JSON.
- NO pongas lógica de negocio en middleware.

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias([
        'idempotent' => \App\Modules\Shared\Http\Middleware\EnsureIdempotency::class,
    ]);
})
```

## 12. Policies vs `Route::middleware('can:...')` — ¿cuál es mejor?

Acá hay una confusión MUY común, y es buena pregunta. **No son cosas opuestas**: el middleware `can:` usa el MISMO sistema de Gates/Policies. La diferencia es **DÓNDE** y **CON QUÉ granularidad** chequeás.

|                    | Gate en ruta (`can:manage-products`)      | Policy por recurso (`can:update,product` / `Gate::authorize`) |
| ------------------ | ----------------------------------------- | ------------------------------------------------------------- |
| Pregunta           | "¿Este usuario puede entrar a esta zona?" | "¿Este usuario puede hacer X sobre ESTE registro?"            |
| Necesita el modelo | No                                        | Sí                                                            |
| Ejemplo            | Admin del panel, gestionar banners/covers | Ver MI orden, cancelar MI orden                               |
| Dónde              | Grupo de rutas                            | Controller / FormRequest / ruta con model binding             |

**Usá ambos, en capas:**

```php
// Gates "de zona" — AppServiceProvider o ProvidersServiceProvider
Gate::define('access-admin', fn (User $u) => $u->isAdmin());
Gate::define('manage-covers', fn (User $u) => $u->hasPermission('covers.manage'));

// Ruta: chequeo grueso
Route::middleware('can:manage-covers')->group(function () {
    Route::apiResource('covers', CoverController::class);
});

// Ruta con model binding: chequeo fino declarativo
Route::patch('orders/{order}/cancel', CancelOrderController::class)
    ->can('cancel', 'order');

// O dentro del controller
Gate::authorize('view', $order);
```

```php
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function cancel(User $user, Order $order): bool
    {
        return $order->user_id === $user->id && $order->status->isCancellable();
    }
}
```

> Ojo con el nombre: `can:manage.covers` con punto funciona, pero el punto se confunde con convenciones de permisos de paquetes. Usá kebab-case (`manage-covers`) para Gates.

**Regla práctica**: si la regla menciona "su/suyo/el dueño" o un estado del registro → Policy. Si es "solo admins/rol X" → Gate en ruta.

## 13. "UserScope" — filtrar por usuario

Te voy a frenar acá porque esto es un error que he visto romper sistemas en producción. Un **Global Scope** que hace `where('user_id', auth()->id())` parece elegante, pero:

- En **jobs/colas/comandos** no hay usuario autenticado → `auth()->id()` es `null` → queries vacías o rotas.
- En el **admin** necesitás ver todo → `withoutGlobalScope` por todos lados.
- Es **magia invisible**: alguien lee `Order::find($id)` y no sabe que está filtrado.

**Lo correcto** (y lo que hacen las empresas grandes): el filtro es EXPLÍCITO, vía relación o scope local.

```php
// ✅ Mejor opción: partir siempre desde el usuario
$orders = $request->user()->orders()->latest()->paginate();

// ✅ Scope local explícito
#[Scope]
protected function ownedBy(Builder $query, User $user): void
{
    $query->where('user_id', $user->id);
}
Order::ownedBy($request->user())->get();

// + Policy para el show/update (doble protección)
```

Global scopes SÍ tienen sentido para multi-tenant (ej. `store_id` si algún día vendés como marketplace), y aun así con cuidado.

## 14. Filtros de listados

```
GET /api/v1/products?category=camisetas&min_price=1000&max_price=5000&color=negro&sort=-price
```

Opciones:

1. **`spatie/laravel-query-builder`**: `allowedFilters`, `allowedSorts`, `allowedIncludes`. Whitelist explícita → seguro. Recomendado.
2. Clases `QueryFilters` propias con un método por filtro.

Nunca hagas `orderBy($request->sort)` sin whitelist: es una puerta a errores y abuso.

Cuando el catálogo crezca (búsqueda por texto, facetas tipo Amazon), pasá a **Meilisearch/Typesense** vía **Laravel Scout**.

## 15. Sesiones y autenticación (resumen; detalle en 01-autenticacion.md)

- Web (`jb-store-fe`, React Router SSR) → **patrón BFF**: el servidor de React Router guarda un **token Sanctum** en su cookie `httpOnly` y llama a Laravel con Bearer. El navegador nunca ve el token. NO guardes tokens en `localStorage`.
- App móvil → **Sanctum tokens** (mismo flujo que la web).
- La API es **stateless** (sin sesiones de Laravel). Las sesiones viven en el BFF.

## 16. Comunicación entre módulos

```
✅ Orders llama a Cart\Actions\GetCartForCheckoutAction
✅ Payments dispara PaymentSucceeded → Orders escucha y marca la orden pagada
❌ Orders hace DB::table('cart_items')->... directo
```

Si un módulo lee tablas de otro "por atrás", cuando quieras extraerlo a un servicio te vas a encontrar con un plato de spaghetti.

## 17. Testing

- Feature tests por endpoint (Pest o PHPUnit): `tests/Feature/Catalog/...` o `app/Modules/Catalog/Tests` (agregá el path al `phpunit.xml`).
- Unit tests para Actions críticas: checkout, cálculo de totales, transiciones de estado de orden, idempotencia de pagos.
- `Http::fake()` para la pasarela de pagos. NUNCA pegues a la pasarela real en tests.

---

## 📈 Nota: cómo escalar si el e-commerce crece en masa

En orden, de lo más barato a lo más caro. **No saltes pasos.**

1. **Monolito modular bien hecho** (esto). Aguanta MUCHÍSIMO más de lo que la gente cree. Shopify sigue siendo un monolito modular en Rails.
2. **Performance horizontal**: Redis (cache, sesiones, colas), Horizon, **Laravel Octane**, réplicas de lectura de DB, CDN para imágenes y para respuestas cacheables del catálogo.
3. **Búsqueda dedicada**: Meilisearch / Typesense / OpenSearch para el catálogo.
4. **Hexagonal dentro de los módulos críticos** (Payments, Orders): `Domain/` (entidades, reglas puras), `Application/` (actions/use cases), `Infrastructure/` (Eloquent, gateways). Payments ya debería tener un puerto `PaymentGateway` con adaptadores desde el día 1 (ver 08-pagos.md).
5. **Event-driven**: eventos de dominio publicados en una cola (SQS/RabbitMQ/Kafka) con **Outbox Pattern** para no perder eventos.
6. **CQRS** para lecturas pesadas (catálogo leído 1000x más de lo que se escribe): read models desnormalizados.
7. **Extraer servicios** recién cuando un módulo tenga necesidades de escala/equipo distintas (típicamente: Search, Payments, Notifications). Gracias a las fronteras modulares, extraer es "mover la carpeta", no reescribir.

Amazon empezó como monolito. Los microservicios vinieron cuando tenían cientos de equipos, no antes.

## 🔐 Nota: ¿Keycloak para usuarios?

**Hoy: NO.** Para un e-commerce mediano con una web y quizás una app, **Sanctum** (+ Socialite para "Login con Google") cubre todo con muchísima menos complejidad operativa.

Keycloak tiene sentido cuando:

- Tenés **varias aplicaciones** que necesitan SSO (tienda, backoffice, app de repartidores, ERP).
- Necesitás **SAML/LDAP/Active Directory** para clientes B2B o empleados.
- Querés centralizar MFA, políticas de password y federación de identidades en un solo lugar.

Costo: un servidor Java más que mantener, actualizar, monitorear y respaldar; flujos OIDC más complejos en el front. Si el día de mañana lo necesitás, la migración es viable si desde hoy:

- Tu `users` tiene un `id` interno propio y luego agregás `external_id` (el `sub` de Keycloak).
- La autorización (roles/permisos) vive en TU app (Policies/Gates), no esparcida.
- Las rutas usan `auth:sanctum` en un solo lugar (provider del módulo) → cambiás el guard por uno JWT/OIDC y listo.

Alternativas gestionadas si llegás a ese punto: Auth0, Clerk, AWS Cognito, Zitadel.
