# Storage de imágenes

## 1. ¿`image_url` o `image_path`?

**`image_path`. Siempre.** Y tu intuición es correcta: guardás la ruta relativa (la "key" del objeto) y construís la URL al responder.

```
DB:        products/01JABC.../main.webp
Respuesta: https://cdn.jbstore.com/products/01JABC.../main.webp
```

¿Por qué? Porque la URL completa depende de **dónde** está hoy el archivo:
- Mañana ponés un CDN delante → cambia el dominio.
- Migrás de S3 a R2 o a Cloudinary → cambia todo.
- En local usás RustFS en `localhost:9000` y en prod un bucket real.

Con `image_url` guardado, cada uno de esos cambios es un `UPDATE` masivo sobre miles de filas (y las órdenes históricas con URLs rotas). Con `image_path`, cambiás UNA variable de entorno.

### Implementación

```php
// Modelo
protected function imageUrl(): Attribute
{
    return Attribute::get(fn () => $this->image_path
        ? Storage::disk('media')->url($this->image_path)
        : null);
}
```

```php
// Resource
'image_url' => $this->image_url,
```

Guardá también el **disco** si alguna vez vas a tener archivos en distintos lugares (`disk` + `path`), y para imágenes de producto conviene una tabla:

```php
Schema::create('product_images', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->cascadeOnDelete();
    $table->foreignId('product_option_value_id')->nullable()->constrained()->nullOnDelete(); // foto por color
    $table->string('disk')->default('media');
    $table->string('path');
    $table->string('alt')->nullable();
    $table->unsignedSmallInteger('width')->nullable();
    $table->unsignedSmallInteger('height')->nullable();
    $table->unsignedTinyInteger('position')->default(0);
    $table->timestamps();
});
```

### Naming de archivos

`products/{product_ulid}/{ulid}.webp` — nunca el nombre original del usuario (colisiones, caracteres raros, path traversal, info filtrada). Si reemplazás una imagen, nombre NUEVO (así el CDN no sirve la vieja cacheada).

## 2. Cloudinary vs AWS S3 (vs Cloudflare R2)

| | **Cloudinary** | **AWS S3 + CloudFront** | **Cloudflare R2** |
|---|---|---|---|
| Qué es | Media platform (storage + transformaciones + CDN) | Storage puro + CDN aparte | Storage S3-compatible + CDN de Cloudflare |
| Redimensionar/formatos al vuelo | ✅ por URL (`w_400,f_auto`) | ❌ tenés que generarlas vos (o Lambda) | ⚠️ con Cloudflare Images/Transformations (pago aparte) |
| Egress (salida de datos) | Incluido en créditos del plan | **Se paga** por GB (lo caro de AWS) | **$0 egress** |
| Free tier | Generoso para empezar | 12 meses limitado | 10 GB storage gratis/mes |
| Lock-in | Alto (URLs y transformaciones propietarias) | Bajo (API S3 estándar) | Bajo (API S3) |
| Driver Laravel | Paquete de la comunidad | Nativo (`s3`) | Nativo (`s3` con endpoint) |
| Precio a escala | Sube rápido con tráfico y transformaciones | Predecible, egress caro | El más barato para servir imágenes |

### Mi recomendación

- **Si ya usás Cloudflare** (02-seguridad.md): **R2** + generar 2-3 tamaños (thumb/medium/large) en WebP al subir, con un Job e `intervention/image`. Costo mínimo, sin lock-in, API S3 estándar.
- **Si no querés procesar imágenes nunca**: **Cloudinary**. Pagás comodidad.
- **AWS S3**: excelente, pero para un e-commerce que sirve muchas imágenes, el egress lo hace más caro que R2 sin darte más.

Lo importante: con el disco `s3` de Laravel (Flysystem), **R2, S3, MinIO y RustFS son intercambiables por `.env`**. Esa es la verdadera decisión arquitectónica: no casarte con un proveedor.

## 3. RustFS en local

RustFS es un object storage **compatible con S3** escrito en Rust (alternativa a MinIO). Sirve para que en local uses EXACTAMENTE el mismo driver y código que en producción. Paridad dev/prod: si funciona en local, funciona en el bucket real.

```sh
composer require league/flysystem-aws-s3-v3 "^3.0"
```

`docker-compose.yml` (verificá imagen, puertos y credenciales por defecto en la doc oficial de RustFS, cambian entre versiones):

```yaml
services:
  rustfs:
    image: rustfs/rustfs:latest   # fijá una versión concreta
    ports:
      - "9000:9000"   # API S3
      - "9001:9001"   # consola web
    environment:
      RUSTFS_ACCESS_KEY: rustfsadmin
      RUSTFS_SECRET_KEY: rustfsadmin
    volumes:
      - rustfs-data:/data
volumes:
  rustfs-data:
```

`config/filesystems.php` — un disco dedicado `media`:

```php
'media' => [
    'driver' => 's3',
    'key' => env('MEDIA_ACCESS_KEY_ID'),
    'secret' => env('MEDIA_SECRET_ACCESS_KEY'),
    'region' => env('MEDIA_REGION', 'us-east-1'),
    'bucket' => env('MEDIA_BUCKET'),
    'url' => env('MEDIA_URL'),                       // base pública / CDN
    'endpoint' => env('MEDIA_ENDPOINT'),             // RustFS / R2
    'use_path_style_endpoint' => env('MEDIA_PATH_STYLE', false),
    'visibility' => 'public',
    'throw' => true,
],
```

`.env` local:

```
MEDIA_ACCESS_KEY_ID=rustfsadmin
MEDIA_SECRET_ACCESS_KEY=rustfsadmin
MEDIA_REGION=us-east-1
MEDIA_BUCKET=jb-store
MEDIA_ENDPOINT=http://localhost:9000
MEDIA_URL=http://localhost:9000/jb-store
MEDIA_PATH_STYLE=true
```

`.env` producción con R2 (mismo código):

```
MEDIA_ENDPOINT=https://<account_id>.r2.cloudflarestorage.com
MEDIA_URL=https://cdn.jbstore.com
MEDIA_REGION=auto
MEDIA_PATH_STYLE=false
```

Creá el bucket en la consola de RustFS y dale política de lectura pública (o servilo vía URLs firmadas si es privado).

## 4. Subida: ¿por el backend o directo al bucket?

- **Por el backend** (admin sube pocas imágenes): simple. `UploadedFile` → validar → procesar → `Storage::disk('media')->putFileAs(...)`.
- **Directo al bucket con URL prefirmada** (muchas/grandes imágenes, o subidas de clientes): el backend genera la URL, el front sube directo, el backend confirma. Tu servidor no carga con el tráfico.

```php
['url' => $url, 'headers' => $headers] = Storage::disk('media')
    ->temporaryUploadUrl("uploads/tmp/{$ulid}.jpg", now()->addMinutes(5));
```

## 5. Archivos privados

Facturas PDF, comprobantes: disco/bucket **privado** y servir con `Storage::disk('private')->temporaryUrl($path, now()->addMinutes(10))` tras chequear la Policy. Nunca en el bucket público.

## 6. Procesamiento

Job encolado al subir:
1. Validar que sea imagen real (no solo la extensión).
2. Reencodear a **WebP** (o AVIF), quitar metadatos EXIF (pueden traer GPS).
3. Generar tamaños: `thumb` (200), `medium` (600), `large` (1200).
4. Guardar `width`/`height` → el front evita layout shift.

Paths: `products/{ulid}/{image_ulid}/{size}.webp`. El Resource devuelve las tres URLs o un `srcset`.
