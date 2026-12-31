# COVAF

**Control Vehicular y Administración de Facturación**

COVAF es una aplicación web interna para organizar la información de órdenes de trabajo vehicular y su facturación. Centraliza la importación de libros de Excel, la administración de catálogos y registros, la generación y edición de documentos oficiales, y el control de acceso y auditoría de las operaciones.

## Propósito

La aplicación se creó para reducir el trabajo manual entre los datos de órdenes de trabajo, los registros de facturación y los documentos que se generan para darles seguimiento. Mantiene esos datos en una aplicación con permisos por usuario, historial de cambios y documentos descargables, en lugar de depender únicamente de archivos Excel y plantillas modificadas manualmente.

## Funcionalidades

### Facturación y vehículos

- Importa libros de Excel `.xlsx` y `.xlsm`; el servidor valida el archivo, permite revisar el resultado y procesa la importación en segundo plano.
- Conserva los errores de importación para que puedan consultarse y corregirse.
- Consulta órdenes de trabajo, registros de facturación y catálogos relacionados con los vehículos y los servicios.
- Permite capturar y administrar los datos de oficio asociados con los registros.
- Utiliza paginación y filtros del lado del servidor para las tablas de datos.

### Documentos oficiales

- Genera oficios y solicitudes de servicio en PDF.
- Incluye un editor visual en Vue para abrir y guardar borradores estructurados, revisar versiones y volver a editar documentos.
- Conserva las plantillas, estilos e imágenes institucionales del documento en vistas y hojas de estilo propias.
- Guarda los PDF generados en el disco privado de Laravel y los entrega mediante rutas autenticadas.
- Registra eventos de generación, publicación y descarga en la auditoría.

### Administración y seguridad

- Autenticación de usuarios y estado activo/inactivo.
- Administración de usuarios, perfiles, roles y permisos.
- Permisos específicos para consultar/importar facturación, gestionar catálogos y registros, y ver o generar documentos.
- Bitácora de auditoría para acciones administrativas y de facturación.
- Configuración del sistema y centro de notificaciones.
- Notificaciones en tiempo real opcionales mediante Laravel Reverb y Laravel Echo.

## Tecnologías

Versiones instaladas y verificadas en el entorno de desarrollo el 30 de diciembre de 2026. Los rangos declarados por el proyecto se encuentran en `composer.json` y `package.json`.

| Área | Tecnología | Uso |
| --- | --- | --- |
| Backend | PHP 8.5.14; el proyecto declara `^8.3` | Lógica de negocio y servidor |
| Framework | Laravel 13.49.0; el proyecto declara `^13.17` | Rutas, autenticación, ORM, validación, colas y almacenamiento |
| Gestor PHP | Composer 2.11.4 | Dependencias y scripts PHP |
| Frontend | Vue 3.5.48 | Páginas y componentes interactivos |
| CSS | Tailwind CSS 4.3.5 | Utilidades CSS, tema y estilos de interfaz |
| Bundler | Vite 8.4.5 | Desarrollo y compilación de recursos |
| Integración frontend | `laravel-vite-plugin` 3.2.2 y `@vitejs/plugin-vue` 6.1.2 | Conexión Vite-Laravel y compilación de Vue |
| Importación de Excel | PhpSpreadsheet 5.14.0 | Lectura y validación de libros de trabajo |
| PDF | Dompdf 3.1.6 | Renderizado de documentos PDF |
| Tiempo real | Laravel Reverb 1.15.0, Laravel Echo 2.6.5 y `pusher-js` 8.6.0 | Transporte de notificaciones por WebSocket |
| Base de datos local | SQLite | Persistencia predeterminada de `.env.example` |
| Pruebas | PHPUnit 12.5.50 | Pruebas unitarias y de funcionalidad |
| Contenedores | Docker Compose y Nginx | Despliegue de la aplicación, worker y scheduler |

El entorno local verificado utiliza Node.js 26.15.1 y npm 11.21.3. La etapa de compilación de recursos del `Dockerfile` usa actualmente `node:24-alpine`.

La interfaz no utiliza Alpine.js: Blade entrega el esqueleto y los puntos de montaje; Vue maneja la interacción de cada página. Las páginas Vue se importan bajo demanda desde `resources/js/app.js`. Tailwind CSS 4 se configura desde CSS mediante `@import "tailwindcss"`, `@theme` y las variables de tema de `resources/css/app.css`; no se usa la configuración antigua de Tailwind 3.

## Arquitectura del proyecto

```text
app/
  Events/                 Eventos, incluidas notificaciones broadcast
  Http/Controllers/Auth/  Inicio y cierre de sesión
  Http/Controllers/Api/  Controladores de administración y facturación
  Jobs/                   Procesamiento en segundo plano de importaciones
  Models/                 Usuarios, permisos, auditoría y entidades de facturación
  Policies/               Autorización de operaciones administrativas
  Services/               Importación, catálogos y generación de documentos
bootstrap/app.php         Registro de rutas, middleware y manejo de excepciones
config/                   Base de datos, colas, sesiones, seguridad y almacenamiento
database/
  migrations/             Esquema de la base de datos
  seeders/                Configuración inicial, roles y permisos
resources/
  css/                    Tailwind y hojas de estilo de documentos
  js/components/          Componentes Vue reutilizables
  js/pages/               Páginas Vue
  views/                  Shell Blade y plantillas de documentos
routes/
  web.php                 Páginas web y autenticación
  api.php                 Endpoints JSON protegidos
tests/                    Pruebas unitarias y de funcionalidad
```

La aplicación usa el patrón de páginas mixtas, no una SPA única: Laravel y Blade renderizan la estructura institucional, navegación y encabezados; cada contenedor Vue existente se monta de manera independiente. Los controladores delegan operaciones de dominio a servicios y los trabajos de importación se ejecutan en colas.

## Módulos y rutas

### Páginas web

Las páginas de administración y facturación requieren una sesión autenticada y un usuario activo.

| Ruta | Módulo |
| --- | --- |
| `/` y `/login` | Inicio y autenticación |
| `/facturacion/dashboard` | Resumen de facturación |
| `/facturacion/importacion` | Importación de Excel |
| `/facturacion/ordenes` | Órdenes de trabajo |
| `/facturacion/catalogos` | Catálogos |
| `/facturacion/registro-oficios` | Registro de oficios |
| `/facturacion/documentos` | Editor e historial de documentos |
| `/admin/users` | Usuarios |
| `/admin/roles` | Roles y permisos |
| `/admin/audit` | Auditoría |
| `/admin/settings` | Configuración |

### API

Las rutas de `routes/api.php` quedan bajo el prefijo `/api`. Los grupos administrativos y de facturación usan los middleware `web`, `auth`, `active` y `throttle:intranet`; las acciones además requieren el permiso correspondiente. La autenticación es por sesión de Laravel, no por un token Bearer.

| Rutas | Operaciones principales |
| --- | --- |
| `GET/POST /api/admin/users`; `GET/PUT/DELETE /api/admin/users/{user}`; `POST /api/admin/users/{user}/avatar` | Consultar y administrar usuarios y avatares (`users.*`) |
| `GET/POST /api/admin/roles`; `GET/PUT/DELETE /api/admin/roles/{role}` | Consultar y administrar roles (`roles.*`) |
| `GET/POST /api/admin/permissions`; `GET/PUT/DELETE /api/admin/permissions/{permission}` | Consultar y administrar permisos (`permissions.*`) |
| `GET/PUT /api/admin/profile`; `PUT /api/admin/profile/password`; `POST/DELETE /api/admin/profile/avatar` | Consultar y actualizar el perfil, contraseña y avatar |
| `GET /api/admin/audit-logs`; `GET /api/admin/audit-logs/{auditLog}` | Consultar auditoría (`audit.view`) |
| `GET/PUT /api/admin/settings` | Consultar y actualizar la configuración (`settings.view`, `settings.update`) |
| `GET /api/admin/notifications`; `POST /api/admin/notifications/read-all`; `POST /api/admin/notifications/{notification}/read` | Consultar notificaciones y marcarlas como leídas |
| `GET /api/billing/dashboard` | Consultar indicadores (`billing.view`) |
| `POST /api/billing/imports/preview`; `POST /api/billing/imports/{billingImport}/confirm`; `GET /api/billing/imports`, `/api/billing/imports/{billingImport}` y `/api/billing/imports/{billingImport}/errors` | Previsualizar, confirmar y consultar importaciones (`billing.import` o `billing.view`) |
| `GET/POST /api/billing/catalogs`; `PUT/DELETE /api/billing/catalogs/{billingCatalogItem}` | Consultar y administrar catálogos (`billing.view`, `billing.catalogs.manage`) |
| `GET /api/billing/work-orders`; `GET /api/billing/work-orders/{billingWorkOrder}` | Consultar órdenes de trabajo (`billing.view`) |
| `GET /api/billing/records`; `PUT /api/billing/work-orders/{billingWorkOrder}/record` | Consultar y actualizar registros (`billing.view`, `billing.records.manage`) |
| `GET /api/billing/documents`, `/api/billing/documents/drafts`; `POST /api/billing/documents`, `/api/billing/documents/drafts`; `GET/PUT /api/billing/documents/drafts/{draft}`; `POST /api/billing/documents/drafts/{draft}/publish`; `POST /api/billing/documents/{billingDocument}/draft`; `GET /api/billing/documents/{billingDocument}/pdf` y `/api/billing/documents/{billingDocument}/download` | Consultar, guardar, publicar y descargar documentos (`billing.documents.view`, `billing.documents.generate`) |

Para ver métodos, parámetros y middleware completos, revisar `routes/api.php` y `routes/web.php`.

## Persistencia y archivos

- Las migraciones crean usuarios y sesiones, roles y permisos, auditoría, notificaciones, configuración, importaciones y errores, órdenes de trabajo, catálogos, registros, documentos, borradores y tablas de cola/caché.
- `.env.example` usa SQLite y la ruta predeterminada `database/database.sqlite`. La configuración Laravel también incluye conexiones para MySQL, MariaDB, PostgreSQL y SQL Server; valida el driver y las migraciones antes de elegir una conexión para producción.
- La conexión de cola y la caché usan la base de datos por defecto. Existe una cola dedicada `billing-imports` para libros de facturación.
- El disco `local` apunta a `storage/app/private` y se usa para PDF y archivos internos. Los avatares usan el disco `public` (`storage/app/public`); para exponerlos, crea el enlace simbólico con `php artisan storage:link`.
- El correo se registra en el log cuando `MAIL_MAILER=log`. Configura un transporte real en `.env` si se deben enviar correos.

## Requisitos

- PHP 8.3 o posterior; PHP 8.5 es la versión usada en el entorno verificado.
- Composer 2.
- Node.js 26 y npm para el entorno local verificado.
- SQLite con su driver PDO para la configuración predeterminada, o una base de datos compatible configurada en `.env`.
- Extensiones PHP requeridas por Composer y por el driver elegido. Comprueba el entorno con `composer check-platform-reqs`.
- Git. Docker Engine y Docker Compose son opcionales para el montaje en contenedores.

## Instalación local en Windows / XAMPP

Desde PowerShell, en la raíz del proyecto:

```powershell
composer install

if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
}

if (-not (Test-Path database\database.sqlite)) {
    New-Item -ItemType File -Path database\database.sqlite | Out-Null
}
```

Edita `.env` para el entorno local. Como mínimo:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_LOCALE=es
APP_FALLBACK_LOCALE=es
DB_CONNECTION=sqlite
SESSION_SECURE_COOKIE=false
```

Deja `DB_DATABASE` sin definir para usar `database/database.sqlite`, o indica la ruta absoluta del archivo. `SESSION_SECURE_COOKIE=false` es solo para desarrollo por HTTP; en producción con HTTPS debe permanecer activado. No copies estos valores de desarrollo a producción.

Genera la clave y prepara la base:

```powershell
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan storage:link
```

Instala y compila el frontend:

```powershell
npm ci
npm run build
```

Para trabajar con recarga de frontend y procesos de desarrollo:

```powershell
composer run dev
```

`composer run dev` ejecuta `php artisan dev`, que levanta el servidor web, Vite, workers de cola y Reverb según los procesos registrados. Usa `php artisan dev:list` para consultar esa lista. El servidor local queda disponible normalmente en `http://127.0.0.1:8000`.

### Base de datos MySQL / MariaDB

En XAMPP, crea primero la base de datos y configura un usuario con los permisos requeridos. Luego ajusta `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=covaf
DB_USERNAME=covaf_app
DB_PASSWORD=CAMBIAR_POR_UN_SECRETO
```

Ejecuta `php artisan migrate` después de guardar la configuración. No uses una cuenta privilegiada compartida en producción.

### Cuenta inicial y datos base

`php artisan db:seed` crea o actualiza la configuración institucional, el rol `admin`, los permisos del sistema y sus asignaciones. El seeder **no crea un usuario ni una contraseña predeterminados**: asigna el rol de administrador a un usuario activo llamado `admin@covaf.local`, si existe; si no, lo asigna al primer usuario activo encontrado.

La aplicación no tiene registro público de usuarios. En una base nueva, aprovisiona la primera cuenta activa mediante el procedimiento administrativo autorizado y vuelve a ejecutar el seeder para asignar el rol inicial. No uses credenciales de ejemplo ni guardes contraseñas en este README.

### Apache de XAMPP

Se recomienda `composer run dev` para desarrollo. Si se sirve mediante Apache, configura el `DocumentRoot` del VirtualHost a la carpeta `public/` del proyecto y habilita `mod_rewrite`; no publiques la raíz del repositorio. Ajusta `APP_URL` a la URL real utilizada por el navegador.

## Configuración del entorno

El archivo `.env.example` es una plantilla; no contiene credenciales válidas para una instalación productiva. `.env` no debe versionarse ni compartirse.

| Variable | Propósito |
| --- | --- |
| `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_KEY` | Entorno, diagnóstico, URL pública y cifrado. En producción usa `APP_DEBUG=false` y una clave única generada con `php artisan key:generate`. |
| `DB_CONNECTION`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Conexión a SQLite, MySQL/MariaDB u otro driver configurado |
| `SESSION_DRIVER`, `SESSION_SECURE_COOKIE`, `SESSION_LIFETIME` | Persistencia y seguridad de sesión |
| `CACHE_STORE`, `QUEUE_CONNECTION` | Backend de caché y colas |
| `DB_BILLING_QUEUE`, `DB_BILLING_QUEUE_RETRY_AFTER` | Cola y espera de reintento para importaciones de facturación |
| `FILESYSTEM_DISK` | Disco predeterminado; `local` conserva archivos privados |
| `MAIL_MAILER` y `MAIL_*` | Transporte de correo |
| `BROADCAST_CONNECTION` y `REVERB_*` | Transporte y servidor WebSocket |
| `VITE_REVERB_*` | Configuración de Reverb incorporada al bundle del navegador |
| `REVERB_ALLOWED_ORIGINS` | Orígenes que pueden conectarse al servidor WebSocket |
| `TRUSTED_PROXIES` | IP o CIDR de proxies privados de confianza; nunca uses un proxy wildcard |
| `SECURITY_RATE_LIMIT_PER_MINUTE`, `HSTS_MAX_AGE` | Parámetros de seguridad y limitación de solicitudes |

El `.env.example` tiene `APP_ENV=production`, `APP_DEBUG=false`, cookies seguras y valores de Reverb de ejemplo. Para desarrollo HTTP cambia `APP_ENV`, `APP_URL` y `SESSION_SECURE_COOKIE`. Los valores `REVERB_APP_*` que comienzan con `replace-with-` son marcadores, no secretos válidos. Para usar WebSockets configura claves únicas, host, puerto, esquema, orígenes permitidos y las variables `VITE_REVERB_*` correspondientes; vuelve a compilar los recursos después de cambiar variables `VITE_*`. Si no se usará broadcasting localmente, puede configurarse `BROADCAST_CONNECTION=log`.

## Ejecución y comandos frecuentes

| Comando | Propósito |
| --- | --- |
| `composer run dev` | Desarrollo: servidor, Vite y procesos de cola/broadcast registrados |
| `php artisan dev:list` | Lista los procesos de desarrollo configurados |
| `php artisan migrate` | Aplica migraciones pendientes |
| `php artisan db:seed` | Crea o actualiza roles, permisos y ajustes base |
| `php artisan queue:work` | Procesa la cola predeterminada como worker |
| `php artisan queue:listen billing --queue=billing-imports --tries=2 --timeout=900` | Procesa importaciones de facturación |
| `php artisan reverb:start` | Inicia el servidor WebSocket |
| `php artisan schedule:work` | Ejecuta el scheduler local continuamente |
| `npm run dev` | Ejecuta Vite en modo desarrollo |
| `npm run build` | Compila recursos para producción |
| `composer test` | Limpia configuración y ejecuta PHPUnit |
| `php artisan test` | Ejecuta las pruebas |
| `composer check-platform-reqs` | Verifica extensiones y versión de PHP |

`composer setup` es un script de conveniencia que instala Composer/npm, crea `.env` si falta, genera una clave, ejecuta migraciones con `--force` y compila recursos. No ejecuta `db:seed`. Revisa previamente el `.env` y la base destino antes de usarlo, especialmente si ya existen datos.

## Docker

El `docker-compose.yml` define los servicios `app` (PHP-FPM), `nginx`, `queue` y `scheduler`; Reverb se agrega con el perfil opcional `reverb`. El puerto publicado por Nginx es `4250`, y SQLite/storage/archivos públicos usan volúmenes persistentes.

1. Crea `.env` desde `.env.example` y configura `APP_KEY`, `APP_ENV`, `APP_URL`, base de datos, sesiones y secretos. El contenedor exige que `APP_KEY`, `APP_ENV`, `APP_URL` y `DB_CONNECTION` estén presentes antes de iniciar.
2. Para una instalación nueva, crea la clave con `php artisan key:generate` después de instalar las dependencias en el host, o establece una clave única mediante el gestor seguro del despliegue.
3. Desde la raíz del proyecto ejecuta:

```sh
docker compose up -d --build
docker compose ps
docker compose logs -f app queue scheduler nginx
```

El contenedor `app` ejecuta `php artisan optimize` y `php artisan migrate --force` al arrancar. Haz respaldo de la base persistente antes de desplegar cambios de esquema. No uses `docker compose down -v` salvo que quieras borrar deliberadamente los volúmenes y sus datos.

Para arrancar también Reverb:

```sh
docker compose --profile reverb up -d --build
```

Configura `APP_URL`, TLS/proxy, host y origen de Reverb de acuerdo con el dominio de despliegue. Revisa `docker/nginx/default.conf`, `REVERB_*` y `VITE_REVERB_*` en conjunto antes de habilitar WebSockets en producción.

El backend valida importaciones de hasta 51 200 KB, pero la configuración actual del contenedor limita las solicitudes a 25 MB tanto en Nginx (`client_max_body_size`) como en PHP (`upload_max_filesize` y `post_max_size`). Si se necesitan archivos mayores detrás de Docker, aumenta los tres límites de forma coordinada y valida el consumo de memoria.

## Pruebas y calidad

Las pruebas PHPUnit están organizadas en `tests/Feature` y `tests/Unit`. `phpunit.xml` usa SQLite en memoria, por lo que la suite no necesita la base local configurada en `.env`.

```powershell
composer test
npm run build
```

Para formatear PHP modificado:

```powershell
vendor/bin/pint --dirty --format agent
```

`package.json` no define un script de pruebas JavaScript independiente; el build de Vite valida la compilación de Vue y Tailwind.

## Rendimiento

- Las tablas administrativas y de facturación usan paginación en servidor; los endpoints aceptan `page` y `per_page` con límites, aplicando filtros antes de paginar.
- El historial de notificaciones carga páginas de 20 elementos y permite cargar más, deduplicar por ID y reintentar ante errores.
- Las lecturas de referencia elegibles pueden usar caché en memoria Vue, limitada a 40 entradas con TTL de 30 segundos e invalidación tras escrituras. Los datos que cambian con frecuencia no se guardan en esa caché.
- Los catálogos de referencia también usan caché Laravel con invalidación al actualizarse. Las búsquedas de usuarios y auditoría se procesan en el servidor; se cancelan solicitudes reemplazadas y se aplica debounce.
- Las páginas y formularios administrativos se importan bajo demanda. El editor de oficio se separa en un chunk asíncrono.
- Los encabezados y controles iniciales se renderizan desde Blade y los contenedores reservan espacio para reducir LCP y CLS. Los skeletons muestran el estado de carga sin bloquear el resto de la página.

Compara métricas de rendimiento en el mismo entorno, tamaño de viewport y conjunto de datos. Un build de desarrollo no representa por sí solo el rendimiento de producción.

## Estructura de documentos y plantillas

- Vistas de documentos: `resources/views/billing/documents/`.
- Estilos de impresión: `resources/css/billing/documents/`.
- Editor visual Vue: `resources/js/components/OficioVisualEditor.vue`.
- Lógica de persistencia y generación: `app/Services/BillingDocumentService.php`.
- Renderizado PDF de oficios: `app/Services/BillingOfficePdfRenderer.php`.

Las tablas y estilos propios de las plantillas oficiales están separados de los estilos de las tablas administrativas. Los cambios en el tema de la aplicación no deben alterar accidentalmente el diseño impreso de los oficios o solicitudes.
