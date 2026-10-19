# Seguridad de endpoints

Te entendí perfecto: querés protegerte de ataques de afuera (bots, fuerza bruta, DDoS, scraping) y limitar requests "por tiempo" (rate limiting). Se hace en **capas**, como un edificio: reja en la calle, portero en la entrada, llave en cada departamento.

```
Internet → [Cloudflare: DDoS, WAF, bots, rate limit global]
         → [Servidor: firewall, solo IPs de Cloudflare]
         → [Laravel: throttle por usuario/ruta, validación, auth, policies]
         → [DB: constraints, usuario con permisos mínimos]
```

## Capa 1 — Cloudflare (la reja de la calle)

Plan gratis ya te da muchísimo:

| Feature | Qué hace |
|---|---|
| **Proxy (nube naranja)** | Oculta la IP real de tu servidor |
| **DDoS protection** | Absorbe ataques volumétricos (incluido en todos los planes) |
| **WAF / Managed Rules** | Bloquea SQLi, XSS, exploits conocidos (reglas gestionadas completas en planes pagos; free tiene un set básico) |
| **Bot Fight Mode** | Frena bots básicos |
| **Rate Limiting Rules** | Ej: más de 10 req/10s a `/api/v1/auth/login` desde una IP → bloquear 1 min |
| **Turnstile** | CAPTCHA invisible y gratis → en registro, login tras varios fallos, checkout guest, lookup de órdenes |
| **SSL Full (strict)** | HTTPS de punta a punta |
| **Cache** | Cachea imágenes y respuestas públicas del catálogo |

### ⚠️ El paso que todos olvidan: cerrar el origen

Si tu servidor acepta tráfico de cualquier IP, el atacante busca tu IP real (historial DNS, subdominios, headers de mails) y se saltea Cloudflare entero. **Firewall del servidor: solo aceptar 80/443 desde los rangos de IP de Cloudflare** (cloudflare.com/ips). Alternativa más robusta: **Cloudflare Tunnel** (sin puertos abiertos).

### IP real del cliente en Laravel

Detrás de Cloudflare, `$request->ip()` devuelve la IP de Cloudflare → tu rate limit por IP bloquearía a TODOS juntos. Configurá trusted proxies:

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: [
        // rangos de cloudflare.com/ips-v4 y ips-v6 (mantenelos actualizados)
        '173.245.48.0/20',
        // ...
    ]);
})
```

Solo hacé `trustProxies(at: '*')` si el origen está cerrado a Cloudflare; si no, cualquiera falsifica `X-Forwarded-For` y elige su IP.

## Capa 2 — Laravel rate limiting

Definí limiters con nombre en `AppServiceProvider::boot()`:

```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('api', fn (Request $r) =>
    Limit::perMinute(120)->by($r->user()?->id ?: $r->ip())
);

RateLimiter::for('login', fn (Request $r) => [
    Limit::perMinute(5)->by(Str::lower($r->input('email')).'|'.$r->ip()), // fuerza bruta a UNA cuenta
    Limit::perMinute(20)->by($r->ip()),                                    // credential stuffing desde una IP
]);

RateLimiter::for('register', fn (Request $r) => Limit::perHour(10)->by($r->ip()));
RateLimiter::for('password', fn (Request $r) => Limit::perHour(5)->by($r->ip()));
RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(10)->by($r->user()?->id ?: $r->ip()));
RateLimiter::for('order-lookup', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));
RateLimiter::for('webhooks', fn (Request $r) => Limit::perMinute(300)->by($r->ip()));
RateLimiter::for('admin', fn (Request $r) => Limit::perMinute(300)->by($r->user()?->id));
```

```php
Route::post('auth/login', LoginController::class)->middleware('throttle:login');
```

- Store del rate limiter: **Redis** en producción (`CACHE_STORE=redis`). Con `file` y varios servidores, cada servidor cuenta por separado.
- Laravel devuelve **429** con headers `Retry-After` / `X-RateLimit-Remaining`.

**¿Cloudflare o Laravel?** Ambos. Cloudflare frena el volumen ANTES de que gaste CPU de tu servidor; Laravel conoce al usuario autenticado y la lógica de negocio (ej. "5 intentos por CUENTA").

## Capa 3 — La aplicación

### Input
- **Form Requests en todo**. `validated()`, nunca `all()`.
- Mass assignment: `$fillable` explícito; `Model::preventSilentlyDiscardingAttributes()` en dev.
- **Nunca** interpoles input en `DB::raw`, `orderByRaw`, `whereRaw` → bindings (`?`).
- Whitelist para `sort`/`filter`/`include` (spatie/laravel-query-builder).
- Límites: `per_page` máximo (ej. 50), longitud de strings, `quantity` máx. por ítem.

### Autorización
- **IDOR** (el ataque más común en e-commerce): `/me/orders/123` → cambio a `124` y veo la orden de otro. Defensa: consultar desde `$request->user()->orders()`, Policies, y `public_id` ULID en vez de IDs secuenciales.

### Headers de seguridad (middleware global)

```php
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        return $response;
    }
}
```

(HSTS también se puede activar en Cloudflare.)

### CORS
`config/cors.php`: `allowed_origins` con dominios exactos. Nunca `*` con `supports_credentials`.

### Uploads (admin)
- Validar `mimes`, `max` tamaño, y `dimensions`.
- Re-procesar imágenes (reencodear a WebP) → elimina payloads escondidos en metadatos.
- Nombre generado por vos (ULID), nunca el nombre original.
- Bucket sin ejecución; nunca subir al `public/` del servidor.

### Errores y logs
- `APP_DEBUG=false` en producción. SIEMPRE. Con debug activo exponés stack traces, queries y variables de entorno.
- Logs sin passwords, tokens ni datos de tarjeta.
- Monitoreo: Sentry / Laravel Nightwatch / Flare para errores; alertas en 5xx y en `PaymentAmountMismatch`.

### Secretos y dependencias
- `.env` fuera de git (verificalo en `.gitignore`).
- `composer audit` en CI.
- Usuario de DB de la app sin permisos de `DROP`/`GRANT`.
- Backups automáticos de la DB, CIFRADOS, y **probá restaurarlos** (un backup que nunca restauraste no es un backup).

### Auditoría
Tabla `audit_logs` (o `spatie/laravel-activitylog`) para acciones de admin: cambios de precio, reembolsos, cambios de estado manuales, cambios de rol.

## Checklist rápido antes de producción

- [ ] Cloudflare proxy + SSL Full (strict)
- [ ] Origen cerrado a IPs de Cloudflare (o Tunnel)
- [ ] `trustProxies` configurado
- [ ] Rate limiters en login/register/password/checkout/lookup
- [ ] Rate limiting rules en Cloudflare para `/auth/*`
- [ ] Turnstile en registro y checkout guest
- [ ] `APP_DEBUG=false`, `APP_ENV=production`
- [ ] CORS restringido
- [ ] Cookies `secure` + `httpOnly` + `SameSite=lax`
- [ ] Webhooks con verificación de firma
- [ ] Policies en todo recurso con dueño
- [ ] 2FA para admins
- [ ] Backups probados
