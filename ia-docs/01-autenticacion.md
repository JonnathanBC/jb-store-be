# Autenticación y protección de rutas

## 1. Elegir el mecanismo

| Cliente                                   | Mecanismo                                | Por qué                                                                                                                                                       |
| ----------------------------------------- | ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Web (`jb-store-fe`, React Router con SSR) | **Sanctum API tokens vía BFF**           | Quien llama a Laravel es el SERVIDOR de React Router, no el navegador. El token vive en la cookie `httpOnly` de ese servidor: el JS del navegador nunca lo ve |
| App móvil                                 | **Sanctum API tokens**                   | No hay cookies de navegador                                                                                                                                   |
| Integraciones de terceros (ERP, courier)  | Sanctum tokens con _abilities_ limitadas | Permisos acotados por token                                                                                                                                   |

### Patrón BFF (Backend For Frontend)

```
Navegador ──cookie httpOnly──► Servidor React Router ──Authorization: Bearer──► Laravel API
```

1. El usuario envía el login al servidor de React Router (action de `/login`).
2. RR llama a `POST /api/v1/auth/login` → Laravel valida y devuelve un **token Sanctum**.
3. RR guarda el token en SU cookie de sesión (firmada, `httpOnly`).
4. Cada loader/action de RR llama a Laravel con `Authorization: Bearer {token}`.

Para Laravel, la web es un cliente con token, IGUAL que la app móvil: un solo mecanismo de auth.

> ¿Por qué no "Sanctum SPA" con cookies (`statefulApi()`)? Ese modo existe para cuando el NAVEGADOR llama directo a Laravel. Con SSR habría que reenviar desde Node las cookies, `Origin`/`Referer`, el token CSRF y devolver los `Set-Cookie`: fontanería frágil sin beneficio. Detalle del lado front: `jb-store-fe/ia-docs/03-autenticacion.md`.

❌ **No guardes tokens en `localStorage`**. Cualquier XSS (un script de un paquete npm comprometido, un widget de terceros) los lee y se los lleva. Es el error #1 en SPAs. El BFF lo evita por diseño.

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

| Flag                         | Efecto                                                                                                                                           |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `--passport`                 | Instala Passport (OAuth2 completo) en vez de Sanctum. NO lo necesitás: es para cuando OTRAS apps se loguean con tu cuenta ("Login con JB Store") |
| `--force`                    | Sobrescribe `routes/api.php` si existe                                                                                                           |
| `--without-migration-prompt` | No pregunta por migrar                                                                                                                           |
| `--composer=`                | Ruta al binario de Composer                                                                                                                      |

### Paso 2 — Lo que `install:api` NO hace (y tenés que hacer vos)

**2.1 Trait en el modelo User** (el comando solo te avisa):

```php
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
}
```

**2.2 NO activar `statefulApi()`**. Con BFF todo es Bearer token: no hace falta `EnsureFrontendRequestsAreStateful`, ni `SANCTUM_STATEFUL_DOMAINS`, ni `/sanctum/csrf-cookie`. Menos piezas, menos superficie de error. (Si algún día un frontend del NAVEGADOR llama directo a Laravel, ahí sí se activa.)

**2.3 IP real del cliente** (CRÍTICO con BFF). Todas las requests llegan desde la IP del servidor de React Router → el rate limit por IP bloquearía a TODOS los clientes juntos. El BFF reenvía `X-Forwarded-For`; Laravel tiene que confiar SOLO en la IP del servidor RR:

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: [env('BFF_IP', '127.0.0.1')]); // + rangos de Cloudflare si aplica (02-seguridad.md)
})
```

Nunca `trustProxies(at: '*')` si Laravel es alcanzable desde internet: cualquiera falsificaría su IP. Lo ideal: **Laravel en red privada**, accesible solo desde el servidor RR.

**2.4 CORS**: con BFF el navegador no llama a Laravel → CORS casi no aplica. Dejá `allowed_origins` vacío o solo con tus dominios. Si una petición del navegador llega directo a la API, es sospechosa.

**2.5 `.env`**:

```
BFF_IP=10.0.0.5             # IP privada del servidor React Router
SESSION_DRIVER=array        # la API no usa sesiones (stateless); el admin Filament, si lo usás, sí
```

**2.6 Encaje con la estructura modular**: cada módulo registra sus rutas en su ServiceProvider (ver [00-estructura-modular.md](00-estructura-modular.md)), así que `routes/api.php` queda casi vacío. Borrale la ruta `/user` de ejemplo (el "yo" va en el módulo `Users` como `GET /api/v1/me`) y dejalo solo para rutas sueltas tipo health. O borralo y quitá la línea `api:` de `bootstrap/app.php`.

**2.7 Expiración de tokens** (web y móvil; igualala a la duración de la cookie del BFF, ej. 30 días) en `config/sanctum.php` → `'expiration' => 60 * 24 * 30` (minutos) y programá `sanctum:prune-expired`:

```php
// routes/console.php
Schedule::command('sanctum:prune-expired --hours=24')->daily();
```

### Paso 3 — Flujos

**Web (BFF) y móvil — el MISMO flujo**:

```
1. POST /api/v1/auth/login   { email, password, device_name: "web"|"ios"|..., cart_token? }
   → 200 { token, user }
2. Requests siguientes: Authorization: Bearer {token}   (+ X-Cart-Token si es guest)
3. POST /api/v1/auth/logout  → revoca el token actual
```

```php
final class LoginController
{
    public function __invoke(LoginRequest $request, MergeGuestCartAction $mergeCart): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => 'Credenciales inválidas.']); // 422 genérico
        }

        if ($cartToken = $request->validated('cart_token')) {
            $mergeCart->handle($cartToken, $user); // carrito guest → carrito del usuario
        }

        $token = $user->createToken($request->validated('device_name'), abilities: ['customer'])->plainTextToken;

        return response()->json(['token' => $token, 'user' => new MeResource($user)]);
    }
}

// logout
$request->user()->currentAccessToken()->delete();
```

Credenciales inválidas → **422** (no 401): el BFF lo convierte en error de formulario; un 401 lo interpreta como "sesión expirada" y redirige a login.

### Paso 4 — Checklist del módulo Auth

- [x] `install:api` corrido y migraciones aplicadas
- [x] `HasApiTokens` en `User`
- [ ] `trustProxies` con la IP del BFF + Laravel en red privada (02-seguridad.md y revisar antes de producción)
- [x] Login devuelve `{ token, user }`.
- [x] Endpoints de la sección 5 (o Fortify)
- [x] Rate limiters `login`/`register`/`password` ([02-seguridad.md](02-seguridad.md))
- [x] Gates `access-admin` y rol en `users`
- [x] Tests: login ok, login fallido, 429 tras N intentos, ruta `/me` sin auth → 401, admin sin rol → 403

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
[x] POST /api/v1/auth/login            throttle:login
[x] POST /api/v1/auth/register         throttle:register
[x] POST /api/v1/auth/logout           auth:sanctum
[x] GET  /api/v1/me                     auth:sanctum
[x] POST /api/v1/auth/forgot-password  throttle:password
[x] POST /api/v1/auth/reset-password   throttle:password
[] GET  /api/v1/auth/verify-email/{id}/{hash}   signed ( revisar si es necesario por ahora queda sin está ruta )
```

**Laravel Fortify** implementa reset de password, verificación de email y 2FA headless. Ojo: su login/registro está orientado a SESIÓN (cookie). Con BFF, el login y el registro que emiten token conviene escribirlos vos (son ~20 líneas, ver Paso 3) y usar Fortify solo para el resto, o escribir todo a mano.

Al hacer login: emitir token y luego `MergeGuestCartAction` (05-carrito.md). La regeneración de sesión (session fixation) la hace el BFF con su propia cookie.

## 6. Buenas prácticas

[x] **Mensajes genéricos**: "Credenciales inválidas", nunca "Ese email no existe" (enumeración de usuarios). Mismo para forgot-password: "Si el email existe, te enviamos un link".
[x] **Rate limit en login** por email+IP Y por IP (02-seguridad.md).
[] **Verificación de email** antes de permitir checkout con cuenta (o permitir guest checkout - Revisar al implementar ruta ).
[] **Passwords**: `Password::defaults()` en `AppServiceProvider` → `Password::min(8)->uncompromised()` (chequea contra filtraciones conocidas vía HaveIBeenPwned con k-anonymity).
[] **Tokens con expiración** (`config/sanctum.php` → `expiration`) y revocación de TODOS los tokens al cambiar password (`$user->tokens()->delete()`).
[] **Login social**: Laravel Socialite (Google, Facebook). Vincular por email verificado del proveedor.
[] **Re-autenticación** para acciones sensibles (cambiar email/password): pedir password actual.
[] **2FA para admins**: Fortify lo trae.
[] Logout de todos los dispositivos: `$user->tokens()->delete()`.
