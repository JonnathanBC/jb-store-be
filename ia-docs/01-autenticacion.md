# Autenticación y protección de rutas

## 1. Elegir el mecanismo

| Cliente | Mecanismo | Por qué |
|---|---|---|
| Web SPA (Next/Nuxt/React) en `jbstore.com` + API en `api.jbstore.com` | **Sanctum SPA (cookie de sesión)** | Cookie `httpOnly` → JavaScript no puede robarla vía XSS. CSRF protegido |
| App móvil | **Sanctum API tokens** | No hay cookies de navegador |
| Integraciones de terceros (ERP, courier) | Sanctum tokens con *abilities* limitadas | Permisos acotados por token |

❌ **No guardes tokens en `localStorage`**. Cualquier XSS (un script de un paquete npm comprometido, un widget de terceros) los lee y se los lleva. Es el error #1 en SPAs.

¿JWT? No lo necesitás. Sanctum resuelve web + móvil. JWT agrega complejidad (revocación, refresh tokens) sin beneficio a esta escala.

## 2. Instalación paso a paso

El proyecto todavía no tiene Sanctum ni `routes/api.php`.

### Paso 1 — `php artisan install:api`

```sh
php artisan install:api
```

Qué hace, verificado en `vendor/laravel/framework/src/Illuminate/Foundation/Console/ApiInstallCommand.php`:

1. **Instala Sanctum** → `composer require laravel/sanctum:^4.0`.
2. **Publica la config y la migración** de Sanctum (solo si no estaban):
   - `config/sanctum.php`
   - migración `create_personal_access_tokens_table` → tabla donde viven los tokens (app móvil / terceros).
3. **Crea `routes/api.php`** con una ruta de ejemplo `GET /user` protegida por `auth:sanctum`. Si ya existe, no lo pisa (salvo `--force`).
4. **Registra el archivo en `bootstrap/app.php`** → agrega `api: __DIR__.'/../routes/api.php'` en `withRouting`. Todo lo que vaya ahí queda con prefijo `/api` y grupo de middleware `api`.
5. **Pregunta si correr `migrate`** (`--without-migration-prompt` para saltear la pregunta).

Opciones:

| Flag | Efecto |
|---|---|
| `--passport` | Instala Passport (OAuth2 completo) en vez de Sanctum. NO lo necesitás: es para cuando OTRAS apps se loguean con tu cuenta ("Login con JB Store") |
| `--force` | Sobrescribe `routes/api.php` si existe |
| `--without-migration-prompt` | No pregunta por migrar |
| `--composer=` | Ruta al binario de Composer |

### Paso 2 — Lo que `install:api` NO hace (y tenés que hacer vos)

**2.1 Trait en el modelo User** (el comando solo te avisa):

```php
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
}
```

**2.2 Auth por cookie para la SPA** en `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->statefulApi();
})
```

`statefulApi()` agrega al grupo `api` el middleware `EnsureFrontendRequestsAreStateful`: si el request viene de un dominio listado en `SANCTUM_STATEFUL_DOMAINS`, Sanctum usa la **sesión con cookie** (y CSRF); si no, busca un **Bearer token**. Así el mismo `auth:sanctum` sirve para web y móvil.

**2.3 `.env`**:

```
SANCTUM_STATEFUL_DOMAINS=jbstore.com,www.jbstore.com,localhost:3000
SESSION_DOMAIN=.jbstore.com      # local: dejalo vacío o "localhost"
SESSION_DRIVER=redis             # o database
SESSION_SECURE_COOKIE=true       # local sin https: false
SESSION_SAME_SITE=lax
```

**2.4 CORS**: `php artisan config:publish cors` → en `config/cors.php`:
- `supports_credentials => true`
- `allowed_origins` con TUS dominios exactos (nunca `*` con credenciales)
- `paths` incluye `api/*` y `sanctum/csrf-cookie`

**2.5 Encaje con la estructura modular**: cada módulo registra sus rutas en su ServiceProvider (ver [00-estructura-modular.md](00-estructura-modular.md)), así que `routes/api.php` queda casi vacío. Borrale la ruta `/user` de ejemplo (el "yo" va en el módulo `Users` como `GET /api/v1/me`) y dejalo solo para rutas sueltas tipo health. O borralo y quitá la línea `api:` de `bootstrap/app.php`.

**2.6 Expiración de tokens** (móvil) en `config/sanctum.php` → `'expiration' => 60 * 24 * 30` (minutos) y programá `sanctum:prune-expired`:

```php
// routes/console.php
Schedule::command('sanctum:prune-expired --hours=24')->daily();
```

### Paso 3 — Flujos

**SPA (web)**:

```
1. GET  /sanctum/csrf-cookie            → setea cookie XSRF-TOKEN
2. POST /api/v1/auth/login              → header X-XSRF-TOKEN (axios lo hace solo)
3. Requests siguientes con withCredentials: true → cookie de sesión
4. POST /api/v1/auth/logout             → invalida sesión
```

En el login de la SPA usás `Auth::attempt()` + `$request->session()->regenerate()`; NO emitís token.

**Móvil**:

```php
$token = $user->createToken($request->device_name, abilities: ['customer'])->plainTextToken;
// el cliente manda: Authorization: Bearer {token}
// logout: $request->user()->currentAccessToken()->delete();
```

### Paso 4 — Checklist del módulo Auth

- [ ] `install:api` corrido y migraciones aplicadas
- [ ] `HasApiTokens` en `User`
- [ ] `statefulApi()` + `.env` + CORS configurados
- [ ] Endpoints de la sección 5 (o Fortify)
- [ ] Rate limiters `login`/`register`/`password` ([02-seguridad.md](02-seguridad.md))
- [ ] Gates `access-admin` y rol en `users`
- [ ] Tests: login ok, login fallido, 429 tras N intentos, ruta `/me` sin auth → 401, admin sin rol → 403

## 3. Tres tipos de rutas

```
/api/v1/...          → STOREFRONT PÚBLICO   (catálogo, carrito, geo, checkout guest)
/api/v1/me/...       → CLIENTE AUTENTICADO  (perfil, órdenes, direcciones)
/api/v1/admin/...    → BACKOFFICE           (gestión, reportes, reembolsos)
/api/v1/webhooks/... → SERVIDOR A SERVIDOR  (firma, sin usuario)
```

```php
// Ejemplo en el provider de cada módulo
Route::prefix('api/v1')->middleware(['api', 'throttle:api'])
    ->group(__DIR__.'/Routes/storefront.php');

Route::prefix('api/v1/me')->middleware(['api', 'auth:sanctum', 'verified', 'throttle:api'])
    ->group(__DIR__.'/Routes/customer.php');

Route::prefix('api/v1/admin')->middleware(['api', 'auth:sanctum', 'can:access-admin', 'throttle:admin'])
    ->group(__DIR__.'/Routes/admin.php');
```

### Admin: ¿mismo login o separado?

Mismo modelo `User`, mismo login, pero:
- El acceso se decide por **rol/permiso** (`can:access-admin`), no por "tiene un flag en el front".
- Recomendado a futuro: panel admin en **subdominio distinto** (`admin.jbstore.com`) con su propia cookie de sesión y **2FA obligatorio** para admins.
- Si querés un panel rápido: **Filament** encaja perfecto como módulo `Admin` y ahorra semanas.

## 4. Roles y permisos

Opción simple (suficiente al inicio):

```php
enum UserRole: string { case Customer = 'customer'; case Staff = 'staff'; case Admin = 'admin'; }
// users.role con cast
```

Opción escalable: **`spatie/laravel-permission`** (roles + permisos granulares: `products.manage`, `orders.refund`, `covers.manage`). Pasate cuando tengas más de 2-3 tipos de staff (bodeguero, atención al cliente, marketing).

```php
Gate::define('access-admin', fn (User $u) => $u->role !== UserRole::Customer);
Gate::define('refund-payments', fn (User $u) => $u->role === UserRole::Admin);

// Super admin bypass (con cuidado)
Gate::before(fn (User $u) => $u->role === UserRole::Admin ? true : null);
```

> Ojo: `Gate::before` devolviendo `true` hace que el admin pase TODAS las policies, incluso "solo el dueño puede cancelar su orden". Si eso no es lo que querés, no lo uses.

Policies vs `can:` en rutas: ver sección 12 de [00-estructura-modular.md](00-estructura-modular.md).

## 5. Endpoints de auth

```
POST /api/v1/auth/register         throttle:register
POST /api/v1/auth/login            throttle:login
POST /api/v1/auth/logout           auth:sanctum
POST /api/v1/auth/forgot-password  throttle:password
POST /api/v1/auth/reset-password   throttle:password
GET  /api/v1/auth/verify-email/{id}/{hash}   signed
GET  /api/v1/me                    auth:sanctum
```

**Laravel Fortify** implementa todo esto headless (registro, login, reset, verificación, 2FA) sin vistas. Recomendado en vez de escribirlo a mano.

Al hacer login: `$request->session()->regenerate()` (previene session fixation) y luego `MergeGuestCartAction` (05-carrito.md).

## 6. Buenas prácticas

- **Mensajes genéricos**: "Credenciales inválidas", nunca "Ese email no existe" (enumeración de usuarios). Mismo para forgot-password: "Si el email existe, te enviamos un link".
- **Rate limit en login** por email+IP Y por IP (02-seguridad.md).
- **Verificación de email** antes de permitir checkout con cuenta (o permitir guest checkout).
- **Passwords**: `Password::defaults()` en `AppServiceProvider` → `Password::min(8)->uncompromised()` (chequea contra filtraciones conocidas vía HaveIBeenPwned con k-anonymity).
- **Tokens móviles con expiración** (`config/sanctum.php` → `expiration`) y revocación al cambiar password.
- **Login social**: Laravel Socialite (Google, Facebook). Vincular por email verificado del proveedor.
- **Re-autenticación** para acciones sensibles (cambiar email/password): pedir password actual.
- **2FA para admins**: Fortify lo trae.
- Logout de todas las sesiones al cambiar password: `Auth::logoutOtherDevices($password)` o borrar tokens.
