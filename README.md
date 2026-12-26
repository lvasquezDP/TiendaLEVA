# TiendaLEVA

SaaS multi-tienda para punto de venta, inventario, compras, reportes y soporte en tiempo real.

Cada tienda se registra, paga su mensualidad y usa el sistema de forma aislada. La plataforma
tiene un panel propio para administrar tiendas, suscripciones y métricas.

## Estado actual

**Fase 0 completada; Fase 1 con cobro automático de suscripciones vía Stripe o MercadoPago
(seleccionable por `.env`) y paquetes administrables con precios IVA incluido, límites y funciones,
además de activación manual; Fase 2 en curso
(catálogo, inventario, compras, facturas de proveedor y backend de sincronización POS); Fases 3/4
del POS operativas (ventas, caja, cajeros/PIN, devoluciones, descuentos/propina y endurecimiento
offline de la Tanda 4C); reportes básicos/avanzados con exportación CSV/Excel, reportes
programados por correo, pagos a proveedores reales, movimientos manuales de efectivo y chat de
soporte en tiempo real con IA de primera línea y escalamiento humano hechos. La experiencia
**Paquete 1 (tienda única)** también está hecha: `/app` como destino de auth/onboarding, suscripción
dentro de `/app/suscripcion`, gating de `/dashboard` y `/app/locations`, chat incluido y límites por
tienda con `limit_overrides`.**

- Laravel 12 + React 19 + Inertia 2 + TypeScript.
- Autenticación, recuperación de contraseña y perfil (la verificación de correo está disponible,
  pero no es obligatoria).
- Registro que crea usuario, tienda, prueba de 14 días y membresía de dueño.
- Paquetes/planes y suscripciones con límites, funciones, cobro automático con Stripe o MercadoPago
  (o activación manual), portal de pagos, cancelación al final del periodo y 5 días de gracia.
- Correos de bienvenida, pago recibido, pago fallido, cancelación y recordatorio de fin de prueba.
- Configuración inicial de la tienda (nombre, moneda, zona horaria y pie de ticket). Las tiendas
  nuevas usan **MXN** y **America/Mexico_City** por defecto.
- Fase 2 en curso: workspace de tienda, sucursal principal y almacén principal (conceptos ocultos
  en la interfaz de Paquete 1; módulo `/app/locations` reservado a paquetes con `locations`).
- Suscripción de la tienda y uso vs. límites dentro de `/app/suscripcion` (solo dueño).
- Catálogo: categorías, impuestos, productos con SKU/código de barras y stock inicial.
- Importación de catálogo por CSV en `/app/products/import` (plantilla descargable, vista previa
  con validación/errores, upsert por SKU sin tocar stock existente y stock inicial para productos
  nuevos).
- Imágenes de producto guardadas en TiendaLEVA (nunca hotlink): el formulario de producto permite
  subir/reemplazar/quitar JPG/PNG/WebP con validación de tamaño, miniatura generada y archivos
  separados por tienda; las imágenes del catálogo semilla viven compartidas y son de solo lectura.
  El POS recibe la URL de la miniatura autenticada y la cachea en Dexie para usarla offline.
- Catálogo semilla compartido de abarrotes (`seed_catalog_items`, 2,000 productos del CSV v2,
  cargado por `seed-catalog:import` / `SeedCatalogSeeder`, idempotente por código de barras como
  texto, con fuente/atribución y descarga única en cola de imágenes a disco compartido). Se
  administra en `/admin/seed-catalog-items` (conteos, tamaño en disco y reintento de descargas
  fallidas).
- Carga inicial desde `/app/products/catalog`: explorar/buscar por categoría, seleccionar todo,
  categoría o productos sueltos, vista previa de duplicados por código de barras y límite del
  paquete; crea productos inactivos sin precio con categoría mapeada/creada, impuesto por defecto e
  imagen compartida. La captura rápida `/app/products/catalog/price-capture` permite poner precio
  (y costo, impuesto o stock inicial opcional vía `StockManager`) y activar productos; nunca deja
  un producto activo con precio cero ni sobrescribe códigos/precios/stock existentes.
- Inventario: ajustes manuales, transferencias, stock bajo y movimientos.
- Proveedores y compras: borradores editables, deduplicación por documento, recepción con entrada de
  stock y totales con impuestos.
- Lectura de tickets y facturas de proveedor (México): subida de fotos/PDF de tickets de proveedor
  (preventas, notas, órdenes de venta) o de XML CFDI 4.0/3.3 con OCR local (Tesseract + poppler);
  normalización de imagen (recorte de papel, eliminación de tinta azul, escala de grises), parser
  multiformato para tickets no fiscales, lectura opcional de QR desde foto para prellenar la
  cabecera, coincidencia de proveedor por RFC o nombre y de productos, creación de productos desde
  la revisión, vista previa del original, revisión humana y confirmación como borrador o como compra
  recibida. Los drivers de OCR en la nube/IA están disponibles pero deshabilitados por defecto.
- Base de sincronización Fase 2A: UUIDs y tombstones para entidades de catálogo/inventario,
  contrato documentado en `docs/sync-contract.md` y emparejamiento/autenticación de terminales POS
  con Bearer token desde `/app/pos-devices` (`POST /api/pos/pair`, `GET /api/pos/me`).
- Pull incremental Fase 2B: `GET /api/pos/sync/pull` devuelve catálogo, precios, impuestos,
  sucursales, almacenes, stock y tombstones por cursor opaco, con filtro `resources` y paginación
  `has_more` (`POS_SYNC_PAGE_SIZE`).
- Push y numeración Fase 2C: `POST /api/pos/sync/push` registra ventas offline idempotentes por
  UUID (líneas, pagos y stock vía `StockManager`), marca `needs_review` sobreventa/diferencias y
  `POST /api/pos/sync/numbering/claim` asigna rangos de folios disjuntos por terminal.
- Ventas en backoffice: `/app/sales` lista y detalla las ventas sincronizadas con filtros por
  estado, terminal y fechas; las ventas `needs_review` se pueden marcar como revisadas con
  auditoría (`reviewed_at`/`reviewed_by`).
- Caja (Tandas 3D/4A): sesiones de efectivo por terminal/sucursal/almacén con apertura, arqueo y
  cierre; `/app/cash-sessions` lista y detalla sesiones con fondo inicial, ventas en efectivo,
  esperado, contado y diferencia. El POS `/pos` abre y cierra la caja offline (bloquea el cobro sin
  sesión abierta), calcula el arqueo local y encola los eventos para sincronizarlos con
  `POST /api/pos/sync/cash-sessions` en orden apertura -> ventas -> cierre.
- Equipo y permisos (Tanda 3E): roles `owner`/`admin`/`cashier`/`warehouse` con permisos por
  módulo aplicados en el servidor (`tenant.can`), navegación y acciones adaptadas por rol, y
  `/app/team` para agregar miembros nuevos o existentes, cambiar roles y eliminar miembros con
  protección del último dueño.
- Cajeros y atribución (Tanda 4B): PIN POS de 4 dígitos configurado por miembro desde `/app/team`
  (guardado como hash SHA-256 con sal, nunca en claro) y sincronizado al POS dentro del pull
  (`cashiers`). En `/pos` se elige cajero y se desbloquea el turno con PIN offline; ventas y cajas
  registran `cashier_uuid`/nombre (apertura y cierre por separado) y el backoffice los muestra.
- Devoluciones y notas de crédito (Tanda 3F): devolución total o parcial por venta con folio propio
  (`POS_RETURN_SERIES`, default `NC`), cálculo en servidor desde snapshots, reposición de stock vía
  `StockManager::recordReturn` (movimientos `return` positivos), reembolso por método original o
  con override de dueño/admin, auditoría de cajero/usuario y backoffice `/app/credit-notes` con
  formulario de devolución en el detalle de la venta. El POS `/pos` busca tickets sincronizados,
  registra devoluciones offline en cola y actualiza el efectivo esperado de la caja.
- Descuentos y propina (Tanda 3G): descuentos por línea (`percent` o `amount`) con motivo y
  recálculo autoritativo en servidor; cajero limitado por `POS_CASHIER_DISCOUNT_LIMIT_PERCENT`
  (default 10%) y dueño/admin sin límite. Propina opcional separada del total de productos que se
  suma a los pagos, ticket y efectivo de caja pero no a notas de crédito. Las devoluciones usan el
  importe con descuento proporcional.
- Endurecimiento offline (Tanda 4C): el POS pre-reclama rangos de folios al sincronizar, vacía la
  cola con un solo proceso activo, reintenta en segundo plano con backoff exponencial (5 s a 60 s)
  al reconectar o tras fallos, y muestra una cola con pendientes, rechazadas y ventas por revisar.
  También solicita almacenamiento persistente (`navigator.storage.persist`), cachea el shell y los
  assets versionados de Vite en el service worker, aplica actualizaciones solo con confirmación y
  ofrece pantalla completa para uso tipo kiosco.
- Reportes básicos (Tanda 5A): `/app/reports` (permiso `reports.view`, dueño/admin) con filtros por
  rango de fechas y sucursal; resume ventas brutas/netas, descuentos, impuestos, propinas,
  devoluciones, costo de ventas y utilidad bruta, cobros/reembolsos por método, ventas por día, top
  productos con cantidad devuelta y utilidad, ventas por cajero y cierres de caja con diferencias.
  La utilidad usa el costo del producto capturado como snapshot (`sale_items.unit_cost`) al
  sincronizar cada venta.
- Reportes avanzados, CSV/Excel y pagos a proveedores: `/app/reports` agrega inventario valorizado
  (stock actual × costo, stock bajo y rotación estimada del periodo), compras del periodo por
  proveedor con pagos aplicados y cuentas por pagar reales (saldo de compras recibidas), lista de
  pagos del periodo y exportación CSV (UTF-8 con BOM) o Excel compatible `.xls` de resumen, ventas
  por día, métodos de pago, productos, cajeros, cajas, inventario, compras, proveedores y pagos a
  proveedores respetando filtros de fecha/sucursal. En el detalle de una compra recibida se
  registran pagos parciales o totales con método, fecha, referencia y notas.
- Chat de soporte en tiempo real: `/app/support` para todos los roles de la tienda (conversaciones
  compartidas por tienda, adjuntos privados, estados y contador de no leídos por usuario) y bandeja
  `/admin/soporte` en Filament solo para platform admins (listado global, respuesta con adjuntos,
  asignación, estados y reactivación de IA). El Asistente IA responde primero si está configurado;
  si no puede resolver, falla o el usuario pide una persona, escala con autoasignación a un admin.
  Los eventos viajan por Reverb (presencia por conversación y canales privados por tienda/plataforma).
- Movimientos manuales de efectivo: desde `/pos` se registran retiros, depósitos y ajustes con
  motivo obligatorio, cajero y fecha; se encolan offline en Dexie (`cash_movements`), se envían por
  `POST /api/pos/sync/cash-movements` (idempotente por UUID) y actualizan el esperado de la caja
  (retiros restan, depósitos suman, ajustes usan el signo del monto). El backoffice
  `/app/cash-sessions` muestra el neto de movimientos y su detalle auditable (tipo, monto, efecto,
  motivo, cajero y fecha).
- POS `/pos` (Tandas 3B/3C/4A/4B/3F/3G/4C y terminal con vistas): shell PWA independiente por
  subdominio con emparejamiento por código, catálogo/stock local en IndexedDB (Dexie) alimentado por
  pull incremental, vistas navegables por riel de iconos: **Panel** (métricas locales de hoy y
  estado de caja/cajero/sync/cola/stock bajo sin costos ni utilidad), **Vender** (vista inicial al
  desbloquear, carrito tipo tarjetas con imagen guardada del producto o placeholder de iniciales,
  stepper, eliminar, descuentos
  por línea, ventas en espera, buscador/F2, selector Tipo integrado a `PaymentModal`, resumen con
  Subtotal/Impuestos/Ajuste/Total, teclado de calculadora para el ajuste a la cuenta con motivo
  opcional y botón Cobrar/F4), **Productos** (catálogo local de solo lectura con búsqueda por
  nombre/SKU/código, filtro por categoría, imagen/miniatura local (placeholder de iniciales si falta
  o falla, caché Dexie acotada), stock bajo/agotado y agregar al carrito) y **Ventas**
  (historial local de 30 días con filtros, detalle, reimpresión y devolución con `ReturnModal`);
  además caja offline con apertura/cierre/arqueo y movimientos manuales, desbloqueo por cajero/PIN,
  devoluciones offline con cola propia, folios por rango de terminal, cola local idempotente de
  ventas/caja/movimientos, ticket imprimible 58/80 mm, cola/mantenimiento local, reintentos
  automáticos y manifest/service worker servidos por rutas del POS.
- Ajuste a la cuenta de punta a punta: `sales.adjustment_amount` (firmado, después de impuestos,
  separado de descuentos por línea y propina) + `sales.adjustment_reason` opcional; el total es
  `líneas + ajuste` y nunca queda negativo; ajustes negativos respetan el límite de descuento del
  cajero (`PosDiscountPolicy::accountAdjustmentError`) con dueño/admin sin límite; se recalcula en
  `SaleSyncService`, viaja en el payload offline y en `docs/sync-contract.md`, se captura con
  teclado tipo calculadora evaluado de forma segura en `pricing.ts`, se imprime en el ticket, se
  muestra en `/app/sales/{sale}`, se incluye en reportes/exportaciones (`adjustment_total`,
  `net_adjustment`, `returns_adjustment_total`) y las devoluciones lo prorratean proporcionalmente
  (`credit_notes.adjustment_amount`) para que un reembolso total cuadre con `sales.total`; el
  efectivo esperado usa pagos y reembolsos reales ya ajustados.
- Base multi-tenant: contexto de tienda, middleware de resolución y aislamiento por `tenant_id`.
- Panel de plataforma con Filament 4 en `/admin` (solo administradores).
- Laravel Reverb + Echo configurados para WebSockets.
- Tema oscuro por defecto y sistema de diseño base con Tailwind 4 y shadcn/ui.
- CI con tests, typecheck, Pint y build de assets.

## Stack

| Capa | Tecnología |
|---|---|
| Backend | Laravel 12, PHP 8.2+ |
| Frontend | React 19, Inertia 2, TypeScript, Tailwind 4, shadcn/ui |
| Panel de plataforma | Filament 4 |
| Tiempo real | Laravel Reverb + Laravel Echo |
| Base de datos | MariaDB local (Docker); MySQL 8 o PostgreSQL en producción |
| Colas / caché | Base de datos en local; Redis recomendado en producción |
| Tests | PHPUnit; Playwright manual para el flujo E2E del POS (fuera de CI) |

## Requisitos

- PHP 8.2 o superior con `pdo_mysql` y `pdo_sqlite`.
- Composer 2.
- Node.js 22 o superior.
- MariaDB/MySQL local (el `.env.example` asume MariaDB en `127.0.0.1:3306`, usuario `root`, contraseña `root`, base `tiendaleva`).
- Opcional en producción: Redis, MySQL 8/PostgreSQL y un proxy con TLS.

Si no tienes PHP/Composer en el host, usa Docker. Para el desarrollo del frontend con HMR necesitas
Node 22 en el host (nvm); sin Node, la app igual funciona con los assets compilados en la imagen
(ver [Ejecución con Docker](#ejecución-con-docker)).

## Instalación local

```bash
composer install
copy .env.example .env          # Windows
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
composer dev
```

`composer dev` levanta en paralelo: servidor HTTP, worker de colas, Reverb, el scheduler y Vite.

La base local es MariaDB (`tiendaleva` en `127.0.0.1:3306`). Si no existe, créala antes de migrar. Los
tests no usan esta base: `phpunit.xml` fuerza SQLite en memoria.

Pail no se incluye en `composer dev` porque requiere la extensión `pcntl`, que no existe en Windows.
Para ver logs en Windows: `Get-Content storage/logs/laravel.log -Wait`.

- Aplicación: <http://localhost:8000>
- Tienda demo por subdominio: <http://demo.localhost:8000>
- Panel de plataforma: <http://localhost:8000/admin>

### Ejecución con Docker

No hace falta PHP ni Composer en el host. Node/Vite se ejecuta en el host para tener HMR; la imagen
incluye Node 22 solo para compilar los assets de producción. El `Dockerfile` es multi-stage y el
compose levanta cuatro procesos: HTTP, Reverb, worker de colas y scheduler.

La primera vez:

```bash
docker compose up -d --build
```

En otra terminal, para el frontend:

```bash
nvm install   # lee .nvmrc (22)
nvm use
npm ci
npm run dev
```

`docker-compose.override.yml` monta el código del host dentro de `app`, `queue`, `reverb` y
`scheduler` (PHP, rutas, migraciones, vistas, `lang/`, tests y `.vite/`). `docker-compose.yml` monta
`./storage` en todos los servicios de la app para compartir archivos subidos y temporales entre web
y worker; la imagen incluye Tesseract, poppler y zbarimg. `vendor`, `public/build` y los assets de
Filament vienen de la imagen.
Vite escribe `.vite/hot` y Laravel lo lee con `Vite::useHotFile()`, así que el navegador usa el
servidor Vite del host con HMR.

La primera vez, el entrypoint:

1. Espera a MariaDB y crea la base `tiendaleva` si no existe.
2. Ejecuta `php artisan migrate --force`.
3. Ejecuta el seeder solo si la cuenta `admin@tiendaleva.test` todavía no existe.

El compose se conecta a la red externa `global_dev_network` para reutilizar los contenedores
`global_mariadb` (alias `mariadb`) y `global_mailhog` (alias `mailhog`). Si esos contenedores no
existen o usan otra red, ajusta la sección `networks` y las variables `DB_HOST`/`MAIL_HOST`.

- Aplicación: <http://localhost:8000>
- Tienda demo: <http://demo.localhost:8000>
- Panel de plataforma: <http://localhost:8000/admin>
- Vite (HMR): <http://localhost:5173>
- Reverb (WebSocket): `ws://localhost:8080`
- MailHog: <http://localhost:8025>

El día a día:

- PHP, Blade, rutas o migraciones: se reflejan al instante por el bind mount; no reconstruyas.
- React, TypeScript o CSS: Vite recompila con HMR; no reconstruyas.
- `.env`: `docker compose up -d --force-recreate` y reinicia `npm run dev`. No hace falta reconstruir.
- `composer.json`/`composer.lock` o `Dockerfile`: reconstruye con
  `docker compose up -d --build --force-recreate`, porque `vendor` viene de la imagen.
- `package.json`/`package-lock.json`: `npm ci` y reinicia Vite.
- `npm run build` en el host no actualiza el `public/build` del contenedor (viene de la imagen);
  para probar assets de producción, reconstruye la imagen.

Comandos útiles dentro del contenedor:

```bash
docker compose exec app php -v
docker compose exec app php artisan test
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app vendor/bin/pint --test
docker compose exec -u root app vendor/bin/pint
docker compose exec app php artisan tinker
docker compose exec app php artisan seed-catalog:import --download
docker compose exec app php artisan seed-catalog:download-images --retry-failed
docker compose exec app php artisan seed-catalog:stats
# El CSV v2 y su atribución viven versionados en database/data/seed-catalog/
# (se puede pasar otra ruta: php artisan seed-catalog:import /ruta/archivo.csv --download)
# Las imágenes/miniaturas descargadas (no versionadas) van a storage/app/private/seed-catalog/
```

Pint necesita escribir los archivos montados (propiedad del usuario del host), así que para
formatear hay que ejecutarlo como `root`; `--test` solo lee y funciona como `www-data`.

Toda la configuración vive en `.env`. `docker-compose.yml` solo lo carga con `env_file`; no contiene
variables de entorno. El `Dockerfile` lee `.env` al compilar los assets de producción y no lo copia a
la imagen final; en desarrollo, Vite del host lee el mismo `.env`. Si no tienes `.env`, créalo con
`cp .env.example .env` y aplica estos valores para Docker:

```dotenv
APP_KEY=base64:...
DB_HOST=mariadb
MAIL_HOST=mailhog
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=
SESSION_DOMAIN=
REVERB_HOST=reverb
REVERB_PORT=8080
VITE_REVERB_HOST=localhost
VITE_REVERB_PORT=8080
LOG_STACK=single,stderr
```

Genera `APP_KEY` con `echo "base64:$(openssl rand -base64 32)"` (o `php artisan key:generate` si
tienes PHP). `REVERB_HOST=reverb` es la URL interna entre contenedores; `VITE_REVERB_HOST=localhost`
es la que usa el navegador. El `.env` local ya está configurado así. La `APP_KEY` es de desarrollo:
cámbiala antes de usar este compose fuera de tu máquina. Este compose usa `php artisan serve` y
está pensado para desarrollo; en producción sirve PHP-FPM detrás de Nginx (o equivalente).
`docker-compose.override.yml` es solo para desarrollo; para usar únicamente la imagen, ejecuta
`docker compose -f docker-compose.yml up -d`. Para detener todo: `docker compose down`. La base de
datos queda en `global_mariadb`; si quieres borrarla, ejecuta
`docker exec global_mariadb mariadb -uroot -proot -e 'DROP DATABASE tiendaleva;'`.

### Credenciales de desarrollo

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador de plataforma | `admin@tiendaleva.test` | `password` |
| Dueño de la tienda demo | `dueno@tiendaleva.test` | `password` |

Estas credenciales las crea `DatabaseSeeder` y **deben cambiarse en producción**.

## Multi-tenancy

Una sola base de datos con `tenant_id` en cada tabla de negocio.

- `App\Models\Concerns\BelongsToTenant`: aplica un global scope, rellena `tenant_id` al crear y
  bloquea cambios de tienda.
- `App\Tenancy\TenantContext`: guarda la tienda activa durante la petición.
- `App\Http\Middleware\ResolveTenant`: resuelve por subdominio (`demo.tiendaleva.com`) o dominio
  personalizado. La cabecera `X-Tenant` solo se acepta en `local` y `testing`.
- `tenant.required`: middleware para rutas que obligatoriamente pertenecen a una tienda.

Reglas al añadir modelos de negocio:

1. La tabla debe tener `tenant_id` con clave foránea.
2. El modelo debe usar `BelongsToTenant`.
3. Los índices únicos deben incluir `tenant_id`.
4. Cada funcionalidad nueva necesita una prueba de aislamiento entre dos tiendas.

## Registro de tiendas

`POST /register` valida con `App\Http\Requests\Auth\RegisterRequest` y, en una sola transacción, crea:

1. El usuario dueño.
2. La tienda con `status = active`.
3. La suscripción en `trialing` con el plan por defecto y `trial_ends_at = now()->addDays(14)`.
4. La membresía `owner` en `memberships`.

El slug se normaliza con `Str::slug`, se valida contra `config('tenancy.reserved_slugs')` y debe ser
único. Tras registrarse, el usuario cae en `/app` de su tienda con el aviso de onboarding; el
onboarding enlaza a la configuración de tienda existente (`/stores/{tenant}/settings`), que al
guardar regresa a `/app`. Cuando la cookie de sesión no puede compartirse entre dominios (localhost
o dominio propio de la tienda), un GET firmado y temporal `/auth/handoff/{user}` inicia la sesión en
el dominio de la tienda y redirige al destino `/app`. Los tests del flujo están en
`tests/Feature/Auth/RegistrationTest.php`.

## Paquetes y suscripciones

- `plans` (rebautizados **paquetes** en `/admin/plans`): nombre, slug, precio mensual con **IVA
  incluido**, moneda, periodicidad mensual, `stripe_price_id`, límites numéricos (`max_employees`,
  `max_pos_devices`, `max_warehouses`, `max_branches`, `max_products`, `max_suppliers`; `null` =
  ilimitado, `0` = no permitido) y `features` JSON (`supplier_documents`, `advanced_reports`,
  `scheduled_reports`, `support_chat`, `multi_store` «Panel central multi-tienda» y `locations`
  «Sucursales y almacenes»). Un `plans.features = null` legado habilita solo `Plan::LEGACY_FEATURES`
  (las cuatro funciones originales), nunca `multi_store`/`locations`; un arreglo vacío deshabilita
  todas. Editar un paquete legado en `/admin/plans` no activa las funciones nuevas por accidente.
- **Matriz de paquetes del seeder**:
  - **Paquete 1** (`basico`): 1 empleado, 1 terminal POS, 1 almacén, 1 sucursal, **5,000 productos**,
    proveedores ilimitados, funciones `supplier_documents` + `support_chat` (sin reportes avanzados
    ni programados, sin `multi_store` ni `locations`). El catálogo semilla de 2,000 productos cabe
    en la carga inicial. Una migración aplica esta matriz al `basico` existente sin tocar sus
    suscripciones.
  - **Paquete 2** (`paquete-2`): 4 empleados, 3 terminales, 2 almacenes, 2 sucursales, productos y
    proveedores ilimitados, todas las funciones (incluidos `multi_store` y `locations`). Precio 0
    como marcador editable en `/admin/plans`.
- **`limit_overrides` por tienda** (JSON en `tenants`): regalos o ajustes por tienda con `value`
  (entero o `null` = ilimitado), `reason`, `updated_by_id`, `updated_by_name` y `updated_at`.
  `PlanAccess` resuelve override de la tienda > límite del paquete en `limit`, `ensureWithinLimit`
  y `usageSummary`; quitar el override vuelve al valor del paquete y bajar un límite nunca borra
  datos. `/admin/tenants/{id}/edit` incluye la sección **Límites personalizados** con cada límite,
  interruptor, valor, motivo obligatorio, línea de auditoría y opción de volver al valor del plan.
- `subscriptions`: una por tienda (`tenant_id` único). Estados en `App\Enums\SubscriptionStatus`:
  `trialing`, `active`, `past_due`, `suspended`, `canceled`. También guarda `billing_provider`
  (`stripe`/`mercadopago`), `provider_customer_id`, `provider_subscription_id`, `provider_status`,
  `cancel_at_period_end`, `grace_ends_at`, `last_payment_at`, `last_payment_failed_at` y
  `canceled_at`.
- Al registrarse se crea la suscripción en `trialing` con el plan por defecto
  (`BILLING_DEFAULT_PLAN_SLUG`, el seeder crea `basico`) y el trial de `BILLING_TRIAL_DAYS` (14).
- `App\Services\Billing\SubscriptionManager` centraliza `startTrial`, `extendTrial`, `activate`,
  `suspend`, `attachProviderDetails`, `activateFromProvider`, `renewFromProvider`, `markPastDue`,
  `markCancelAtPeriodEnd`, `markCanceled` y `processScheduledBilling`; no se modifica el estado a
  mano en los controladores.
- **Límites de paquete**: `App\Services\Billing\PlanAccess` expone límites, funciones y resumen de
  uso. Se aplican al crear empleados (`TeamManager`, el dueño no cuenta), terminales POS
  (`PosDeviceManager`), sucursales/almacenes (`LocationController`), productos
  (`ProductController`), proveedores (`SupplierController`), productos nuevos por CSV
  (`CatalogImportService`) y productos creados desde facturas (`SupplierDocumentManager`). Bajar de
  límite nunca borra datos existentes: solo bloquea nuevas creaciones; editar/actualizar sigue
  permitido. Un `PlanLimitException` responde 422 JSON o redirige con flash de error.
- **Funciones de paquete**: el middleware `tenant.feature:<feature>` (alias `tenant.feature`)
  bloquea con 403 `supplier_documents` (rutas de facturas), `advanced_reports` (exportaciones y
  secciones avanzadas de reportes), `scheduled_reports` (rutas y envío programado), `support_chat`
  (rutas de soporte) y `locations` (`/app/locations` y alta/edición de sucursales/almacenes). Los
  administradores de plataforma conservan acceso para soporte; el sidebar, accesos rápidos y el
  dashboard reciben `tenantFeatures`/`features` para ocultar lo no incluido. En Paquete 1 se ocultan
  Sucursales, tarjetas de sucursal/almacén y selectores con una sola opción; los conceptos siguen
  existiendo por dentro. Los reportes básicos y el chat quedan visibles.
- En `/admin/tenants` siguen disponibles las acciones manuales por fila: **Extender prueba**,
  **Activar** con un plan y **Suspender**. `tenants.status` es el estado operativo;
  `subscriptions.status` es el estado de facturación.
- **Cobro automático**: `BILLING_GATEWAY=manual|stripe|mercadopago` (por defecto `manual`).
  `App\Services\Billing\BillingManager` elige el driver (`StripeGateway` o
  `MercadoPagoGateway`, implementaciones de `BillingGateway`).
  - Stripe: Checkout Session en modo `subscription`, portal de facturación, cancelación al final
    del periodo y webhooks `checkout.session.completed`, `customer.subscription.*`, `invoice.paid`
    e `invoice.payment_failed` (firma `Stripe-Signature` HMAC con tolerancia).
  - MercadoPago: `preapproval` recurrente mensual, cancelación (`PUT /preapproval/{id}`) y webhook
    con verificación `x-signature` + consulta a `preapproval`/`authorized_payments`.
  - Webhooks públicos en `POST /webhooks/billing/stripe` y
    `POST /webhooks/billing/mercadopago` (CSRF exento, firma obligatoria). Se guardan en
    `billing_webhook_events` con índice único `(provider, event_id)` y se procesan mediante el job
    `ProcessBillingWebhook`, por lo que los reintentos son idempotentes.
  - Variables en `.env`: `BILLING_GRACE_DAYS=5`, `STRIPE_KEY`, `STRIPE_SECRET`,
    `STRIPE_WEBHOOK_SECRET`, `MERCADOPAGO_PUBLIC_KEY`, `MERCADOPAGO_ACCESS_TOKEN`,
    `MERCADOPAGO_WEBHOOK_SECRET` (opcionales `*/BASE_URL`, `MERCADOPAGO_SANDBOX`,
    `MERCADOPAGO_BACK_URL` y `BILLING_CA_BUNDLE` para un bundle de certificados local en Windows).
    MercadoPago exige `back_url` HTTPS: en local usa la URL HTTPS de tu túnel
    (`MERCADOPAGO_BACK_URL=https://<tunel>/app/suscripcion?billing=success`); si no se define, usa
    `/app/suscripcion` de la tienda (o `/dashboard` si el paquete incluye `multi_store`) con
    `APP_URL`. Las pruebas usan `Http::fake` y no requieren credenciales reales.
    El gateway de Stripe soporta tanto los campos de periodo en la raíz como la forma nueva de la API
    2026 (`items.data[].current_period_*` e invoices con `parent.subscription_details.subscription`).
    En MercadoPago, `sandbox_init_point` es opcional: si no viene, se usa `init_point`. Para probar
    suscripciones reales en sandbox se necesitan dos cuentas de prueba (vendedora y compradora), una
    aplicación creada desde la cuenta vendedora de prueba con sus credenciales de producción y el
    webhook configurado en esa aplicación.
- **Suscripción dentro de `/app` (`/app/suscripcion`)**: visible y accesible solo para el dueño
  (platform admin permitido). Muestra plan actual, funciones incluidas, uso vs. límites (empleados,
  terminales, productos; oculta sucursales/almacenes si `locations` no está activo), estado y
  periodo, y acciones de cobro solo si hay pasarela configurada. Con `BILLING_GATEWAY=manual` el
  dueño puede cancelar al final del periodo (`cancel_at_period_end = true`) y el scheduler suspende
  al terminar el periodo; `/admin` puede reactivar como siempre. Stripe
  (`success_url`/`cancel_url`/`return_url`) y MercadoPago (`back_url` por defecto) regresan a
  `/app/suscripcion` en Paquete 1. Una tienda suspendida sigue resolviendo `/app/suscripcion` para
  su dueño; el resto de `/app` responde 404.
- **Dashboard central (`/dashboard`)**: queda como panel multi-tienda para platform admins o dueños
  de al menos una tienda cuyo paquete incluya `multi_store`; en cualquier otro caso redirige a `/app`
  de su tienda (o `/app/suscripcion` si está suspendida). Un empleado/cajero invitado no desbloquea
  el panel. Un usuario sin tiendas conserva el dashboard vacío para evitar bucles. Cada tienda
  muestra su paquete (precio con IVA incluido), uso vs. límite de cada recurso y funciones. Solo el
  dueño (o un administrador de plataforma) puede iniciar checkout, abrir el portal de pagos o
  cancelar al final del periodo.
- **Gracia y suspensión**: al vencer la prueba o fallar un cobro, la suscripción pasa a `past_due`
  con `grace_ends_at = vencimiento + BILLING_GRACE_DAYS` (5 por defecto); el scheduler
  (`billing:process-subscriptions`, cada 10 minutos) suspende la tienda al expirar la gracia o
  cuando termina un periodo marcado con `cancel_at_period_end`. Un pago exitoso reactiva la tienda
  y limpia la gracia.
- El plan del seeder tiene precio 0 como marcador: edítalo en `/admin/plans` (paquetes) antes de
  producción. CFDI/PAC queda para un sistema de facturación fiscal separado; los precios se manejan
  con IVA incluido.

## Correos

Los correos se encolan (`ShouldQueue`) y se envían con el worker de colas:

- **Bienvenida** al registrarse, con la URL de la tienda, el plan y el fin de la prueba.
- **Prueba extendida**, **suscripción activada** y **tienda suspendida** desde las acciones de
  `/admin/tenants` y de los webhooks.
- **Pago recibido** en renovaciones, **pago fallido** (con los días de gracia), **cancelación** y
  **recordatorio de fin de prueba** a los dueños cuando faltan 3 días o menos.
- **Reportes programados** con los adjuntos CSV/Excel configurados por cada tienda.

El recordatorio se programa a diario a las 09:00 y los reportes programados se revisan cada minuto;
ambos también se pueden ejecutar manualmente:

```bash
php artisan tenants:send-trial-reminders
php artisan reports:send-scheduled
php artisan schedule:list
```

En local el correo sale por **SMTP en `127.0.0.1:1025`** (Mailpit/Mailhog u otro servidor
local); los tests usan el driver `array`. Cambia las variables `MAIL_*` para usar un proveedor real.
Los textos y plantillas están en `app/Mail` y `resources/views/mail`.

## Configuración inicial de la tienda

Después del registro, el dueño va a `/stores/{tenant}/settings?onboarding=1` para completar:

- Nombre de la tienda.
- Moneda.
- Zona horaria.
- Pie del ticket (se guarda en `tenant_settings` con la clave `receipt.footer`).

Solo el dueño, un administrador de la tienda o un administrador de plataforma puede editar estos
datos (`App\Policies\TenantPolicy`). La validación vive en
`App\Http\Requests\Settings\UpdateTenantSettingsRequest`. El dashboard tiene un botón **Configurar**
por cada tienda.

## Workspace de la tienda

La cuenta central (`/dashboard`) muestra las tiendas del usuario. El trabajo diario ocurre en el
subdominio de cada tienda, bajo el prefijo `/app`:

- `/app`: panel de la tienda (en Paquete 1 sin conceptos de sucursal/almacén; el onboarding enlaza
  a la configuración de tienda).
- `/app/suscripcion`: plan, uso vs. límites, estado/periodo y cancelación al final del periodo
  (solo dueño).
- `/app/locations`: gestión de sucursales y almacenes (requiere función `locations`; Paquete 1
  recibe 403 y no ve el módulo).
- `/app/products`, `/app/categories`, `/app/taxes`: catálogo real.
- `/app/inventory`, `/app/inventory/movements`: inventario real.
- `/app/suppliers`, `/app/purchases`: proveedores y compras reales.
- `/app/sales`: ventas sincronizadas desde las terminales POS, con revisión de `needs_review` y
  registro de devoluciones desde el detalle.
- `/app/credit-notes`: listado y detalle de devoluciones/notas de crédito con artículos repuestos,
  reembolso y auditoría.
- `/app/cash-sessions`: sesiones de caja con filtros, detalle, arqueo y ventas vinculadas.
- `/app/team`: miembros, roles, permisos y PIN POS de la tienda (solo dueños/administradores).
- `/app/supplier-documents`: importación y revisión de tickets y facturas de proveedor.
- `/app/pos-devices`: alta, emparejamiento, regeneración de código y revocación de terminales POS.
- Las rutas usan `auth`, `tenant.required` y `tenant.member`. Un usuario debe pertenecer a la
  tienda; los administradores de plataforma también pueden entrar para soporte.
- **Roles y permisos**: `App\Enums\MembershipRole` define `owner`, `admin`, `cashier` y
  `warehouse` con su mapa de permisos por módulo. Las rutas de `/app` añaden
  `tenant.can:<permiso>` (`EnsureTenantPermission` + `TenantAccess`) y responden `403` si el rol no
  alcanza; las páginas reciben `tenantRole`/`tenantPermissions` para ocultar navegación y acciones.
  `/app/team` (`TeamController` + `TeamManager`) permite agregar usuarios nuevos o existentes,
  cambiar roles, eliminar miembros y configurar un PIN POS de 4 dígitos para roles que operan
  terminal (`owner`/`admin`/`cashier`); solo un dueño puede asignar/modificar/eliminar dueños,
  nadie puede cambiarse/eliminarse a sí mismo y la tienda siempre conserva al menos un dueño. Los
  administradores de plataforma tienen acceso total.
- Cada tenant recibe una **Sucursal principal** y un **Almacén principal** al registrarse o al
  crearse desde `/admin`. Los tenants existentes se rellenan con la migración de backfill.
- `App\Services\Tenancy\TenantProvisioner` es idempotente y centraliza esa creación.
- La configuración de la tienda se abre en `/stores/{tenant}/settings`; si hay un tenant resuelto,
  la página usa el layout del workspace y vuelve a `/app`.

## Sincronización y terminales POS (Tandas 2A-2C, 3D y 4B)

La base técnica para el POS offline quedó documentada en
[`docs/sync-contract.md`](docs/sync-contract.md). Lo implementado es:

- **UUIDs y cursores**: `branches`, `warehouses`, `categories`, `taxes`, `products`, `stocks` y
  `stock_movements` generan un `uuid` automáticamente mediante el trait
  `App\Models\Concerns\Syncable`, con índice único `(tenant_id, uuid)` y cursor
  `(tenant_id, updated_at)`. La migración rellena UUIDs de registros existentes.
- **Tombstones**: al borrar físicamente una entidad sincronizable se registra una fila en
  `sync_tombstones` (`tenant_id`, `resource`, `entity_uuid`, `deleted_at`) para que el POS pueda
  eliminar registros locales. Las desactivaciones (`is_active`) viajan como actualizaciones
  normales.
- **Terminales POS** en `/app/pos-devices`: el dueño/admin crea una terminal con nombre, sucursal y
  almacén. Se muestra una sola vez un **código de emparejamiento** de 8 caracteres, de un solo uso
  y con vigencia configurable (`POS_PAIRING_CODE_TTL_MINUTES`, 15 minutos por defecto). También
  puede generar un código nuevo (invalida el token anterior) o revocar la terminal.
- **API de emparejamiento** (`routes/api.php`, sin Sanctum):
  - `POST /api/pos/pair` {`code`} → `201` con `token`, `device` (UUID, sucursal, almacén, tenant) y
    `server_time`. El código y el token se guardan como HMAC-SHA256 con `app.key`, nunca en claro;
    la ruta está limitada con `throttle:10,1` y responde `422` si el código es inválido, expiró o
    la terminal fue revocada.
  - `GET /api/pos/me` con `Authorization: Bearer <token>` → datos de la terminal autenticada;
    `401` si el token falta, es inválido, está revocado o pertenece a otra tienda.
- **Aislamiento y contexto**: las rutas `/api/pos` pasan por `tenant.required` y `pos.device`
  (`AuthenticatePosDevice`), que busca el token dentro del tenant resuelto por subdominio/dominio
  (o `X-Tenant` en local/testing), actualiza `last_seen_at`, expone la terminal en
  `PosDeviceContext` y limpia el contexto al terminar la petición.
- **Pull incremental (`GET /api/pos/sync/pull`)**: requiere Bearer token y acepta `cursor`
  opcional y `resources` opcional (`products,categories,taxes,branches,warehouses,stocks,cashiers`).
  Devuelve `changes` con registros serializados por UUID (precios/costos/tasas/cantidades como
  string decimal, fechas ISO 8601 UTC), `deleted` con tombstones desde el cursor, `cursor` opaco
  base64url con estado por recurso y `has_more`. El tamaño de página por recurso/tombstones se
  configura con `POS_SYNC_PAGE_SIZE` (200 por defecto). Un cursor o recurso inválido responde
  `422`; los tokens inválidos/revocados/ajenos responden `401`. Sólo se devuelven datos y
  tombstones del tenant autenticado.
- **Push de ventas (`POST /api/pos/sync/push`)**: recibe lotes de hasta 200 ventas offline con
  `uuid` generado por el cliente (clave de idempotencia), `series`/`number` de un rango asignado a
  la terminal, `items` por `product_uuid` con snapshot de precio/impuesto, `payments` y `totals`.
  El servidor recalcula totales y pagos, guarda `sales`/`sale_items`/`sale_payments` y descuenta
  stock con `StockManager::recordSale` creando movimientos `sale` con referencia a la venta.
  Respuesta por venta: `accepted`, `duplicate` (mismo UUID sin efectos), `needs_review` (sobreventa
  con stock negativo o diferencias de totales/pagos, indicadas en `review_reasons`) o `rejected`
  (folio fuera de rango/duplicado, producto ajeno/inexistente o datos inválidos; no guarda nada).
- **Rangos de numeración por terminal (`POST /api/pos/sync/numbering/claim`)**: asigna un rango
  consecutivo y disjunto por terminal y serie (`POS_NUMBERING_SERIES`, `POS_NUMBERING_RANGE_SIZE`,
  `POS_NUMBERING_MAX_RANGE_SIZE`). `GET /api/pos/me` y `POST /api/pos/pair` exponen la
  configuración y los últimos rangos en `numbering`.
- **Caja por terminal (`POST /api/pos/sync/cash-sessions`)**: acepta lotes de hasta 200 eventos
  `opened`/`closed` idempotentes por UUID de sesión. Solo puede haber una sesión abierta por
  terminal; al cerrar calcula `expected_amount = opening_amount + pagos en efectivo de ventas
  vinculadas`, guarda `counted_amount`, `difference` y notas, y rechaza ventas nuevas con una
  sesión cerrada. Las ventas pueden enviar `cash_session_uuid` para vincularse a la sesión abierta
  de la terminal. `GET /api/pos/me` y `POST /api/pos/pair` incluyen `cash_session` con la sesión
  abierta actual. El detalle completo está en `docs/sync-contract.md`.
- **Devoluciones desde POS (`POST /api/pos/sync/returns`)**: recibe hasta 200 devoluciones con
  `uuid` idempotente, `sale_uuid`, `cashier_uuid`, `refund_method` (`cash`/`card`/`transfer`),
  `cash_session_uuid` opcional y líneas `product_uuid`/`quantity`. El servidor recalcula importes
  desde `sale_items`, valida cantidades vendidas menos devoluciones previas, exige método original
  salvo override de dueño/admin, asigna folio `NC`/`POS_RETURN_SERIES`, repone stock con
  `StockManager::recordReturn` (movimiento `return` positivo referenciando la nota) y resta los
  reembolsos en efectivo del esperado de la sesión de caja vinculada. El backoffice usa
  `CreditNoteManager` y `StoreCreditNoteRequest` desde `/app/sales/{sale}`.
- **Cajeros y atribución (Tanda 4B)**: el pull incluye el recurso `cashiers` (UUID de membresía,
  nombre, rol, `can_operate_pos`, `pin_salt` y `pin_hash`); el PIN de 4 dígitos se guarda como
  SHA-256 con sal y se verifica offline en el POS. Las ventas aceptan `cashier_uuid` (validado
  contra membresías del tenant con rol habilitado) y guardan `cashier_membership_id`/nombre; los
  eventos `opened`/`closed` de caja guardan cajero de apertura y de cierre por separado. Las
  membresías eliminadas generan tombstone `cashiers`. `/pos` exige elegir cajero y desbloquear su
  turno con PIN antes de abrir caja o cobrar; también permite bloquear/cambiar cajero.
- **Terminal POS (`/pos`)**: shell PWA standalone sobre el subdominio de la tienda (Blade +
  entrada Vite propia `resources/js/pos/main.tsx`, sin Inertia). Pide el código de emparejamiento
  en la primera visita, guarda el token/terminal en Dexie y sincroniza el catálogo con
  `GET /api/pos/sync/pull` (cursor persistido, tombstones aplicados).
- **Venta en `/pos`**: búsqueda por nombre/SKU/código de barras con lector como teclado (Enter
  agrega el producto), atajos `F2` (buscar) y `F4` (cobrar). Carrito con cantidades, subtotal,
  impuestos y total calculados con la misma convención que el servidor. Cada línea permite descuento
  porcentual o por monto con motivo, validado contra el límite del cajero (`meta.discounts`, enviado
  en `pair`/`me`); dueño/admin no tienen límite. El cobro admite pagos mixtos (efectivo, tarjeta,
  transferencia), propina opcional, efectivo recibido/cambio y teclado numérico; las ventas en
  espera se guardan localmente para retomarse o eliminarse. El ticket muestra descuentos, propina,
  total a pagar y cajero.
- **Turno de cajero en `/pos`**: la terminal lista los cajeros sincronizados con PIN POS; el cajero
  se elige y desbloquea con su PIN de 4 dígitos (verificado localmente con el hash del pull). El
  encabezado muestra al cajero activo y permite **Bloquear turno** o **Cambiar cajero**; ventas y
  eventos de caja envían `cashier_uuid` y la sesión de caja registra quién abrió y quién cerró.
- **Folios y envío**: la terminal reclama rangos con `POST /api/pos/sync/numbering/claim` y, al
  sincronizar, deja un rango vigente pre-reclamado para poder vender sin red; cada venta avanza el
  folio local antes de enviarse. Cada venta (UUID de cliente) entra al `outbox` local y se envía
  con `POST /api/pos/sync/push`, por lo que es idempotente ante reintentos. Si no hay red o el
  servidor falla, la venta queda en cola y el ticket se muestra como pendiente; un solo vaciado
  activo evita carreras y los reintentos automáticos usan backoff de 5 s a 60 s, además de
  dispararse al reconectar o al pulsar **Sincronizar**. Los rechazos del servidor muestran sus
  motivos y no borran el carrito; los recibos rechazados quedan visibles en la cola local para
  descartarlos manualmente.
- **Devoluciones en `/pos`**: el botón **Devoluciones** abre la búsqueda por folio de tickets
  sincronizados en la terminal; permite cantidades parciales por artículo, método de reembolso
  permitido según el rol del cajero, notas y cálculo local del total. La devolución se guarda en
  `credit_notes`/`return_outbox` (Dexie), se envía con `POST /api/pos/sync/returns` y, al
  aceptarse, actualiza el stock local y el esperado de la caja si el reembolso fue en efectivo.
- **Caja en `/pos`**: antes de cobrar debe haber una sesión de caja abierta (`meta.cash_session`);
  al abrir se captura el fondo inicial y se encola `opened`, cada venta lleva `cash_session_uuid`,
  y al cerrar se captura efectivo contado/notas con diferencia calculada localmente (fondo +
  pagos en efectivo netos de devoluciones + movimientos manuales). El botón **Movimiento** permite
  registrar retiros, depósitos y ajustes con motivo; se guardan en `cash_movements` (Dexie) y
  afectan el esperado local y el arqueo de cierre. La cola `cash_events`, `cash_movements`, el
  `outbox` y `return_outbox` se ordenan por secuencia para enviar apertura -> movimientos/ventas/
  devoluciones -> cierre; los modales de apertura, cierre y resumen de cierre bloquean la venta
  hasta abrir una nueva caja. Si el navegador pierde el estado local, el POS recupera la sesión
  abierta desde `GET /api/pos/me`/`POST /api/pos/pair`.
- **Ticket**: vista imprimible de 58 mm u 80 mm (ancho recordado en Dexie), folio, artículos,
  impuestos, pagos, recibido/cambio y pie de ticket de la tienda; los estados `queued` y
  `needs_review` se marcan en el ticket.
- **PWA, cola y mantenimiento**: manifest, icono y service worker se sirven por rutas
  (`/pos/manifest.webmanifest`, `/pos/sw.js` con header `Service-Worker-Allowed: /pos/`,
  `/pos/icon.svg`) desde `resources/pos/` para no crear una carpeta `public/pos` que tape la ruta
  `/pos`. El SW cachea el shell, el manifest, el icono y los assets versionados de `/build/`
  detectados en el HTML, con navegación network-first y respaldo offline. Las actualizaciones
  quedan en espera y se aplican solo al pulsar **Actualizar ahora** (sin recargar en la primera
  instalación). El botón **Cola** abre el resumen local de pendientes/rechazadas/para revisar, el
  estado de almacenamiento persistente (con solicitud manual si el navegador no lo concedió), la
  limpieza de recibos locales de más de 30 días y el descarte de rechazados. También hay un botón
  de pantalla completa como base de modo kiosco; el bloqueo dedicado del sistema operativo queda
  fuera de la app.
- **Pendiente para Fases 3/4/5**: validación en hardware real, impresión silenciosa y extras de
  configuración de la plataforma. El backend de sincronización, el contrato v1, las ventas/cajas/
  devoluciones en `/app`, el equipo/PIN en `/app/team` y el POS `/pos` están documentados en
  `docs/sync-contract.md`.

## Reportes (Tanda 5A)

- Ruta `/app/reports` (`ReportController` + `App\Services\Reports\ReportService`), protegida con
  `tenant.can:reports.view` (dueño/admin; cajero y almacén no tienen acceso). Página
  `resources/js/pages/tenant/reports/index.tsx`.
- Filtros por rango de fechas (`from`/`to`, por defecto el mes en curso) y sucursal (`branch_id`,
  validada contra las sucursales del tenant). Los límites de fecha se interpretan en la zona horaria
  del tenant y se convierten a UTC para consultar `sold_at`/`returned_at`.
- **Ventas:** suma las ventas registradas (aceptadas y `needs_review`, con su conteo) y las notas de
  crédito por fecha de devolución. `ventas netas = total de ventas − total de notas de crédito`.
  Las propinas se muestran aparte y no forman parte de ventas netas ni de la utilidad.
- **Utilidad:** `ventas netas sin impuestos = subtotal de ventas − subtotal de notas de crédito`;
  `costo neto = Σ(cantidad vendida × unit_cost) − Σ(cantidad devuelta × unit_cost de la línea
  original)`; `utilidad bruta = ventas netas sin impuestos − costo neto`. El `unit_cost` se guarda
  como snapshot desde `products.cost` al procesar el push de la venta; los datos históricos previos
  a la migración tienen costo 0 hasta que se vuelvan a vender. El margen se calcula sobre las ventas
  netas sin impuestos.
- **Productos:** top 10 por ingresos netos (subtotal sin impuestos menos devoluciones), con cantidad
  vendida, devuelta, neta, costo neto y utilidad; se agrupan por `product_uuid` con snapshot de
  nombre/SKU.
- **Cajeros:** agrupa ventas y notas de crédito por `cashier_uuid`/snapshot de nombre; las ventas
  sin cajero caen en “Sin cajero”. Muestra ventas, bruto, devoluciones, neto, propinas y ticket
  promedio.
- **Cajas:** lista las sesiones abiertas/cerradas del periodo con fondo, esperado (calculado en vivo
  para sesiones abiertas), contado, diferencia y cajeros; resume sesiones, esperado total, contado,
  diferencia total y cuántas tienen diferencia.
- **Cobros por método:** cobros de `sale_payments` y reembolsos de `credit_notes.refund_method`
  agrupados por método (`Efectivo`, `Tarjeta`, `Transferencia` y otros métodos presentes), con neto.
- **Inventario valorizado y rotación estimada:** stock actual por producto (sumando almacenes de
  la sucursal filtrada) × `products.cost`, total de unidades/valor, alertas de stock bajo por
  almacén (`min_quantity > 0 && quantity <= min_quantity`) y rotación estimada = costo neto de
  ventas del periodo / valor actual del inventario. Es una referencia: no hay snapshots históricos
  de inventario para un promedio real.
- **Compras, pagos y cuentas por pagar:** compras por fecha de compra dentro del rango y sucursal
  (almacén), separando recibidas, borradores y canceladas; resumen por estado, totales, pagado y
  saldo pendiente; agrupación por proveedor con su pagado/saldo y tabla de pagos realizados en el
  periodo por fecha de pago. El saldo pendiente descuenta los pagos registrados en
  `purchase_payments` (solo compras recibidas); no se permiten pagos en borrador/canceladas, sin
  monto positivo, con método inválido o que superen el saldo.
- **Exportaciones CSV/Excel:** `GET /app/reports/export/{section}/{format?}` (mismo permiso
  `reports.view` y filtros; `format` `csv` por defecto o `xls`) descarga secciones `summary`,
  `daily_sales`, `payment_methods`, `products`, `cashiers`, `cash_sessions`, `inventory`,
  `purchases`, `suppliers` y `purchase_payments` en CSV UTF-8 con BOM o en Excel compatible
  SpreadsheetML 2003 `.xls`, con comillas y escape de fórmulas en celdas de texto. Se descargan
  desde la tarjeta **Exportar reportes** de la página.
- **Reportes programados por correo:** `/app/reports/schedule` (mismo permiso `reports.view`;
  enlace desde `/app/reports`), con múltiples programas por tienda. Cada programa define nombre,
  frecuencia diaria/semanal/mensual, día/hora en la zona horaria del tenant, sucursal opcional,
  destinatarios (dueños actuales y/o hasta 20 correos adicionales), contenido (reporte completo o
  secciones elegidas) y formatos (CSV y/o Excel). El periodo automático es el día anterior, la
  semana anterior de lunes a domingo o el mes anterior. Incluye envío de prueba, historial de
  ejecuciones y borrado. `ReportScheduleService` arma los adjuntos reutilizando `ReportService` y
  los exportadores: Excel es un libro con una hoja por sección y CSV un archivo por sección; el
  correo se encola con `ScheduledReportMail`. El comando `reports:send-scheduled` se ejecuta cada
  minuto desde el scheduler (`php artisan reports:send-scheduled` para ejecutarlo a mano), omite
  tiendas inactivas y es idempotente por programa y periodo mediante la tabla
  `report_schedule_runs` (índice único por `tenant_id`, programa y periodo). Los reportes son de
  solo lectura: no modifican ventas, stock ni cajas.

## Soporte y chat en tiempo real

- **Rutas:** `/app/support` (tienda, permiso `support.view` para dueño/admin/cajero/almacén) y
  `/admin/soporte` (bandeja Filament exclusiva de platform admins). La tienda crea consultas con
  asunto, categoría, mensaje y hasta 3 adjuntos JPG/PNG/WebP/PDF de 10 MB; cada tienda ve solo sus
  conversaciones y los archivos se guardan en disco privado bajo `support/{tenant_id}/{conversation_id}`
  con descarga/preview autenticada (`/support/attachments/{id}`).
- **Estados:** `ai` (Asistente IA atendiendo), `open` (requiere soporte / asignada), `pending`
  (soporte respondió y espera a la tienda) y `closed`. Los mensajes son inmutables con snapshots
  del remitente; los no leídos se calculan por usuario con `support_conversation_reads`.
- **Asignación:** los platform admins pueden asignar, reasignar, asignarse o dejar sin asignar una
  conversación. Al escalar o crear una consulta sin IA se elige al admin con menos conversaciones
  activas (`SUPPORT_AUTO_ASSIGN=true` por defecto). La barra lateral de la tienda y el menú de
  Filament muestran contadores de no leídos.
- **Asistente IA:** `App\Services\Support\SupportAiResponder` llama a una API compatible con Chat
  Completions de OpenAI usando la guía `resources/support/ai-guide.md` y los últimos 20 mensajes.
  Se activa con `SUPPORT_AI_ENABLED=true`, `SUPPORT_AI_API_KEY`, `SUPPORT_AI_BASE_URL` y
  `SUPPORT_AI_MODEL`; la key es solo del servidor. Si no está configurado, falla, devuelve una
  respuesta inválida, el usuario pide una persona o el modelo marca `needs_human`, la conversación
  se escala a un humano con un mensaje de traspaso y `ai_enabled=false`. Cuando un humano responde,
  la IA queda desactivada hasta que un admin la reactive desde la bandeja.
- **Tiempo real:** eventos `SupportMessageSent` en `presence-support.conversation.{id}` y
  `SupportConversationUpdated` en `private-support.tenant.{tenantId}` y `private-support.platform`.
  La autorización de canales exige membresía + `support.view` para la tienda y `is_platform_admin`
  para la bandeja; `config/filament.php` habilita Echo/Reverb también en Filament. Requiere el
  worker de colas y Reverb corriendo (`composer dev`). No hay notificaciones por correo del chat
  todavía; queda previsto para después.

## Catálogo

- **Categorías** e **impuestos** propios de cada tienda, administrados inline en
  `/app/categories` y `/app/taxes`.
- **Productos** en `/app/products`: nombre, SKU, código de barras, categoría, impuesto, unidad,
  precio, costo, descripción y estado.
- El SKU y el código de barras son únicos dentro de cada tienda, no globalmente.
- Al crear un producto con “Controlar stock” se puede indicar almacén, cantidad inicial y stock
  mínimo. Se crea una fila en `stocks` y un movimiento `initial` en `stock_movements`.
- `App\Services\Inventory\StockManager` centraliza el stock inicial; el stock no se edita
  directamente desde el formulario de producto. Los ajustes y transferencias llegan con el módulo
  de Inventario.
- Un producto con movimientos de inventario no se puede eliminar (el historial es append-only);
  se desactiva con `is_active`. Sin historial, el borrado es físico y arrastra su fila de stock.
- **Importación CSV** en `/app/products/import`: plantilla descargable (columnas en español o sus
  alias en inglés, separador coma o punto y coma, BOM tolerado). El archivo se guarda en disco
  privado por tenant y se muestra una vista previa por fila (crear, actualizar o error);
  confirmar importa solo las filas válidas. Un SKU existente actualiza el producto sin tocar su
  stock; el stock inicial/mínimo solo se registra para productos nuevos con el almacén elegido vía
  `StockManager`. Categorías e impuestos se resuelven por nombre exacto dentro de la tienda; SKU y
  código de barras deben ser únicos en el archivo y no chocar con otro producto.
- El formulario valida que categoría, impuesto y almacén pertenezcan a la tienda activa.

## Inventario

- `/app/inventory` muestra el stock por producto y almacén, con filtro por almacén y “solo stock
  bajo”.
- `/app/inventory/movements` muestra el historial de movimientos con filtros por almacén y tipo.
- **Ajuste manual**: se escribe la cantidad contada y se registra la diferencia como movimiento
  `adjustment` con cantidad firmada.
- **Transferencia**: mueve stock entre dos almacenes/sucursales y genera dos movimientos,
  `transfer_out` y `transfer_in`. Si no hay stock suficiente, se rechaza la operación. Para tener
  varios almacenes, gestiónalos en `/app/locations`.
- Las alertas de stock bajo se muestran en inventario y en el panel de la tienda cuando
  `quantity <= min_quantity` y el mínimo es mayor que cero.
- `App\Services\Inventory\StockManager` centraliza `recordInitial`, `adjust` y `transfer`. Los
  movimientos son inmutables y el stock no se modifica directamente desde otros lugares.
- Los ajustes y transferencias usan transacciones y bloqueo de la fila de stock.

## Proveedores y compras

- `/app/suppliers`: directorio de proveedores (nombre, documento, contacto, correo, teléfono,
  dirección y notas). No se puede eliminar un proveedor con compras registradas.
- `/app/purchases`: listado de compras con filtros por proveedor, estado y rango de fechas.
- **Nueva compra**: se crea en `draft` con proveedor, almacén de destino, fecha, documento y líneas
  de producto. Los totales se calculan con el impuesto del producto en ese momento.
- **Editar compra**: solo mientras siga en `draft`; recalcula líneas y totales con el impuesto
  vigente y no toca el stock.
- El número de documento es único por proveedor dentro de la tienda; una compra cancelada no
  bloquea volver a registrar el mismo documento.
- **Recibir compra**: pasa a `received`, registra un movimiento `purchase` por cada línea y suma el
  stock al almacén. No se puede recibir dos veces.
- **Cancelar**: solo compras en borrador; no toca el stock.
- **Pagos a proveedores**: las compras recibidas admiten pagos parciales o totales desde su detalle
  (`POST /app/purchases/{purchase}/payments`, permiso `purchasing.manage`) con monto, método
  (`Efectivo`, `Transferencia`, `Tarjeta`, `Cheque`), fecha, referencia y notas. Se guardan en
  `purchase_payments` con snapshot del usuario; el detalle muestra pagado, saldo pendiente y el
  historial de pagos. No se puede pagar una compra en borrador/cancelada ni exceder el saldo.
- Las líneas guardan snapshot de nombre, SKU, impuesto y totales, para conservar el historial aunque
  el producto cambie o se elimine.
- Los movimientos de compra guardan referencia polimórfica a la compra (`reference_type` /
  `reference_id`).
- **Lectura de tickets y facturas (Tandas 1A, 1B y 1C)**: `/app/purchases` tiene el botón **Importar ticket**
  y `/app/supplier-documents` lista los documentos procesados.
  - Se aceptan **fotos JPG, PNG o WebP**, **PDF**, **XML CFDI 4.0/3.3** y una foto opcional del
    **QR** (máximo 10 MB). La subida se guarda en disco privado (`storage/app/private`) y un job en
    cola la procesa fijando y restaurando el `TenantContext`.
  - El caso principal son **tickets no fiscales de proveedor** (preventas, notas de remisión,
    órdenes de venta sin RFC/QR), por ejemplo los formatos de LALA, DIZORY, Pedigree o
    distribuidores de tabaco. Se suben como foto o PDF y se revisan antes de crear la compra.
  - `TesseractOcrExtractor` lee fotos/PDF con herramientas locales (Tesseract + poppler):
    `pdftotext` si el PDF trae texto y, si es escaneado, `pdftoppm` + Tesseract por página
    (`spa+eng`, `--psm 6`, DPI y timeout configurables en `config/purchasing.php`). Antes de
    Tesseract, `ImagePreprocessor` recorta el papel sobre fondos oscuros, elimina tinta azul de
    bolígrafo (y su contorno), convierte a escala de grises y escala la imagen
    (`PURCHASING_OCR_PREPROCESS=true` por defecto). Si un ticket viene en formato
    `NO. CLAVE CANT PRECIO IMPORTE` y el pase normal pierde precios, se reintenta con `--psm 4` y
    se combinan texto de líneas y totales.
  - `SupplierTicketTextParser` reconoce varios formatos de ticket y extrae proveedor (cuando se
    identifica), fecha (`dd/mm/yyyy` o fecha larga en español), folio opcional (ignora `#` y `0`),
    líneas con código/cantidad/precio/importe, subtotal, IVA/IEPS, descuento y total. Calcula costo
    unitario cuando solo viene el total por línea, infiere cantidades si el OCR las pierde
    (validando `cantidad × precio ≈ importe`), detecta si el precio incluye impuesto comparando la
    suma de líneas contra subtotal/total, tolera redondeo (±$0.05) y corrige totales mal leídos
    como `017.50` en lugar de `617.50`. Ejemplos soportados: descripción + fila
    `fila clave cant precio importe`; `$precio, CANT: n, TOTAL: $x`; orden de venta con código y
    fila `cant precio desc subtotal`; distribuidor con columnas `Cant Descripcion Tot`.
  - `CfdiXmlExtractor` sigue disponible para XML y obtiene emisor/RFC, folio o UUID, fecha, moneda,
    conceptos, impuestos trasladados por línea y totales.
  - `OcrInvoiceTextParser` conserva el flujo genérico anterior para facturas/tickets con RFC y
    `ProductMatcher` relaciona el proveedor por RFC o, si no hay RFC (tickets), por nombre
    normalizado; cada línea se asocia por mapping proveedor → código de barras → SKU → nombre
    aproximado. La revisión permite corregir proveedor, almacén, documento, fecha, cantidades,
    costos, impuesto y producto, ignorar líneas o **crear un producto nuevo** por línea desde un
    diálogo; el producto nace sin stock inicial y se vincula como match manual. Se muestra un aviso
    si los totales calculados no coinciden con los del documento (tolerancia $0.05 en tickets,
    $0.01 en XML).
  - Al confirmar se crea la compra con `PurchaseManager` (respetando la tasa de impuesto de cada
    línea) y se guarda el mapping proveedor ↔ producto para futuras facturas. Se puede elegir
    **Guardar borrador** o **Confirmar y recibir**; esta última usa la misma recepción a stock de
    `PurchaseManager`/`StockManager`. El documento confirmado queda enlazado a la compra y no se
    puede confirmar dos veces.
  - **QR desde cámara/foto (opcional, para CFDI)**: en la pantalla de subida, dentro de un bloque
    colapsable, se puede adjuntar una foto del QR; el servidor la decodifica con `zbarimg` y
    `QrInvoicePayloadParser` lee la URL SAT (UUID, RFC emisor/receptor, total y moneda). El QR
    mexicano estándar no incluye conceptos, por lo que las líneas siguen requiriendo XML, PDF o
    foto del ticket.
  - Los extractores implementan `InvoiceExtractor` y se habilitan en `config/purchasing.php`:
    `CfdiXmlExtractor` y `TesseractOcrExtractor` están activos por defecto; `CloudOcrExtractor`
    (Google Cloud Vision) y `AiVisionExtractor` (Chat Completions compatible con OpenAI, imagen o
    PDF) están implementados pero **deshabilitados por defecto** hasta definir credenciales. La
    integración local se controla en `.env` con `PURCHASING_TESSERACT_ENABLED`,
    `PURCHASING_OCR_PREPROCESS` y `PURCHASING_QR_ENABLED`.

## Estructura relevante

```
app/
  Console/Commands/         SendTrialEndingReminders, SendScheduledReports, ProcessBillingSubscriptions
  Enums/                    SubscriptionStatus, SaleStatus, CashSessionStatus, MembershipRole, SupplierDocumentStatus, SupplierDocumentSource
  Filament/                 Panel de plataforma + página SupportInbox (`/admin/soporte`)
  Http/Controllers/Tenant/  Workspace, Product, Category, Tax, Inventory, Location, PosDevice, Supplier, SupplierDocument, Purchase, PurchasePayment, Sale, CashSession, CreditNote, Team, Report, ReportSchedule, Support controllers
  Http/Controllers/         BillingController, BillingWebhookController, DashboardController, SupportAttachmentController (descarga/preview privada de adjuntos de soporte)
  Http/Controllers/Api/Pos/ PosAuthController (emparejamiento/me), SyncController (pull/push/cash-sessions), NumberingController (rangos)
  Http/Middleware/          ResolveTenant, EnsureTenant, EnsureTenantMembership, EnsureTenantPermission, AuthenticatePosDevice, Inertia
  Http/Requests/            RegisterRequest, UpdateTenantSettingsRequest, Tenant/*Request, Api/Pos/*
  Jobs/                     ProcessSupplierDocument, GenerateSupportAiReply, ProcessBillingWebhook
  Mail/                     Correos transaccionales, PaymentFailedMail, PaymentReceivedMail, SubscriptionCanceledMail y ScheduledReportMail
  Models/Concerns/          BelongsToTenant, Syncable
  Models/                   Tenant, Membership, Branch, Warehouse, Product, Category, Tax, Stock, StockMovement, Supplier, SupplierDocument, SupplierDocumentLine, SupplierProductMapping, Purchase, PurchaseItem, PurchasePayment, PosDevice, PosNumberRange, PosNumberSequence, Sale, SaleItem, SalePayment, CashSession, CashMovement, CreditNote, CreditNoteItem, SyncTombstone, ReportSchedule, ReportScheduleRun, SupportConversation, SupportMessage, SupportAttachment, SupportConversationRead
  Policies/                 TenantPolicy
  Services/Billing/         SubscriptionManager, BillingNotifier, BillingManager, PlanAccess, StripeGateway, MercadoPagoGateway, Contracts/BillingGateway
  Services/Inventory/       StockManager
  Services/Pos/             PosDeviceManager, PosSyncService, PosNumberingService, SaleSyncService, CashSessionManager, PosCashierResolver, PosDiscountPolicy
  Services/Reports/         ReportService (ventas, utilidad, productos, cajeros, cajas, métodos de pago, inventario, compras/pagos), exportadores CSV/Excel (SpreadsheetML) y ReportScheduleManager/ReportScheduleService
  Services/Sales/           CreditNoteManager
  Services/Support/         SupportManager, SupportAiResponder
  Services/Purchasing/      PurchaseManager, PurchasePaymentManager, SupplierDocumentManager, ProductMatcher
  Services/Purchasing/Extraction/ InvoiceExtractor, InvoiceExtractorManager, ExtractedInvoice, ExtractedInvoiceLine, CfdiXmlExtractor, TesseractOcrExtractor, CloudOcrExtractor, AiVisionExtractor, OcrInvoiceTextParser, SupplierTicketTextParser
  Services/Purchasing/Extraction/Ocr/ ProcessRunner, SymfonyProcessRunner, ProcessResult, ImagePreprocessor
  Services/Purchasing/Extraction/Qr/ QrCodeDecoder, QrInvoicePayloadParser, QrInvoiceData
  Services/Tenancy/         TenantProvisioner, TeamManager
  Tenancy/                  TenantContext, TenantAccess, PosDeviceContext
config/billing.php
config/catalog.php
config/pos.php
config/purchasing.php
config/support.php          Chat de soporte y asistente IA (SUPPORT_AI_*)
config/tenancy.php
config/filament.php         Broadcasting Echo/Reverb del panel Filament
docs/sync-contract.md       Contrato v1 de sincronización POS
database/migrations/        tenants, branches, warehouses, categories, taxes, products, stocks, stock_movements, suppliers, purchases, purchase_items, purchase_payments, supplier_documents, supplier_document_lines, supplier_product_mappings, pos_devices, pos_number_sequences, pos_number_ranges, sales, sale_items, sale_payments, sync_tombstones, report_schedules, report_schedule_runs, support_conversations, support_messages, support_attachments, support_conversation_reads; uuid de sincronización y qr_payload
resources/js/
  components/               UI compartida + tenant-sidebar + tenant/product-form + tenant/purchase-form + flash-messages
  layouts/                  Layouts central y tenant
  pages/                    Páginas Inertia (central, tenant, catálogo, inventario, ubicaciones, proveedores, compras, supplier-documents, pos-devices, ventas, cajas, devoluciones, reportes/reportes programados, soporte y equipo)
  pos/                      PWA POS (main.tsx, db.ts, sync.ts, cash.ts, cashier.ts, returns.ts, sales.ts, pricing.ts, componentes)
resources/views/mail/       Plantillas de correo
resources/views/filament/  Vista Blade de la bandeja de soporte
resources/support/          Guía de uso para el Asistente IA (`ai-guide.md`)
routes/
  web.php                   Rutas centrales + descarga de adjuntos de soporte
  api.php                   API POS (/api/pos/pair, /api/pos/me, /api/pos/sync/pull, /api/pos/sync/push, /api/pos/sync/cash-sessions, /api/pos/sync/cash-movements, /api/pos/sync/returns, /api/pos/sync/numbering/claim)
  tenant.php                Workspace /app del tenant (incluye `/app/support`)
  channels.php              Canales de broadcasting y autorización de soporte/tienda/plataforma
  auth.php / settings.php   Autenticación y ajustes
tests/bootstrap.php         Fuerza SQLite/array/sync antes de cargar .env
```

## Realtime

Reverb corre en `0.0.0.0:8080` con `php artisan reverb:start` (incluido en `composer dev`).
El cliente Inertia se configura en `resources/js/app.tsx` con
`configureEcho({ broadcaster: 'reverb' })`; Filament lo hace con `config/filament.php` y la
página de soporte usa listeners de Livewire sobre Echo. Los canales de soporte están descritos en
la sección **Soporte y chat en tiempo real**. Las credenciales de `.env.example` son solo para
desarrollo: cámbialas en producción.

Para producción, Reverb debe ir detrás de Nginx con proxy WebSocket y TLS (`wss`). Redis solo es
necesario si se escala Reverb a varias instancias.

## Pruebas y calidad

```bash
php artisan test
npx tsc --noEmit
vendor/bin/pint --test
npm run build
```

Los tests se ejecutan siempre con SQLite en memoria: `tests/bootstrap.php` fija el entorno antes de
que Laravel cargue `.env`, y `.env.testing` contiene la configuración de pruebas. No necesitas
MariaDB para correr la suite.

El flujo de GitHub Actions (`.github/workflows/ci.yml`) ejecuta todo lo anterior.

### Pruebas E2E (Playwright)

Cubren el frontend por tandas y módulos: autenticación, dashboard central, workspace de tienda,
catálogo, inventario, compras, POS y panel de plataforma. Requieren la app levantada con el worker
de cola activo y los assets disponibles. El comando principal es `composer dev`; la alternativa con
Docker es `docker compose up -d` (y `npm run dev` en el host si necesitas Vite/HMR).

Una sola vez: `npx playwright install chromium`.

1. Prepara el tenant dedicado `pos-e2e`, sus usuarios por rol, datos base y códigos de un solo uso:

```bash
# Principal (con composer dev corriendo en otra terminal):
php tests/e2e/prepare.php > tests/e2e/.state.json

# Alternativa con Docker:
docker compose exec -T app php tests/e2e/prepare.php > tests/e2e/.state.json
```

2. Ejecuta la suite completa o una tanda/módulo:

```bash
npm run test:e2e
npx playwright test tests/e2e/specs/auth.spec.ts
npx playwright test tests/e2e/specs/workspace.spec.ts
npx playwright test tests/e2e/specs/categories.spec.ts
npx playwright test tests/e2e/specs/taxes.spec.ts
npx playwright test tests/e2e/specs/products.spec.ts
npx playwright test tests/e2e/specs/products-import.spec.ts
npx playwright test tests/e2e/specs/inventory.spec.ts
npx playwright test tests/e2e/specs/suppliers.spec.ts
npx playwright test tests/e2e/specs/purchases.spec.ts
npx playwright test tests/e2e/specs/supplier-documents.spec.ts
npx playwright test tests/e2e/specs/pos-devices.spec.ts
npx playwright test tests/e2e/specs/support.spec.ts
npx playwright test tests/e2e/specs/team.spec.ts
npx playwright test tests/e2e/specs/sales.spec.ts
npx playwright test tests/e2e/specs/returns.spec.ts
npx playwright test tests/e2e/specs/cash-sessions.spec.ts
npx playwright test tests/e2e/specs/reports.spec.ts
npx playwright test tests/e2e/specs/report-schedules.spec.ts
```

Specs actuales: `auth`, `central`, `account`, `settings`, `workspace`, `locations`, `categories`,
`taxes`, `products`, `products-import`, `inventory`, `suppliers`, `purchases`, `supplier-documents`,
`pos-devices`, `support`, `team`, `sales`, `returns`, `cash-sessions`, `reports`,
`report-schedules` y `pos-sale` (se irán sumando por tanda).

Las pruebas de backend cubren la matriz de paquetes, overrides, gating de `/dashboard` y
`/app/locations`, `/app/suscripcion`, cancelación manual y carga inicial de 2,000 productos en
`tests/Feature/Billing/PackageExperienceTest.php`.
`prepare.php` refresca el trial, el stock base, los PIN POS y los códigos de emparejamiento; vuelve a
ejecutarlo antes de cada corrida completa (el token de recuperación de contraseña es de un solo uso).
Nota: la suite Playwright manual aún asume el flujo anterior (login a `/dashboard` y plan `basico`
con todas las funciones); actualizarla para la experiencia Paquete 1 queda pendiente y no corre en CI.
Playwright inicia sesión una vez por rol (`owner`, `admin`, `cashier`, `warehouse`, `platformAdmin`)
más `settings` (dueño de `e2e-settings`), `locations` (dueño de `e2e-locations`), `catalog`
(dueño de `e2e-catalog`), `products` (dueño de `e2e-products`), `import` (dueño de `e2e-import`) e
`inventory` (dueño de `e2e-inventory`), `suppliers` (dueño de `e2e-suppliers`), `purchases`
(dueño de `e2e-purchases`), `documents` (dueño de `e2e-documents`), `posDevices` (dueño de
`e2e-pos-devices`), `support` (dueño de `e2e-support`), `team` (dueño de `e2e-team`), `teamAdmin`
(administrador de `e2e-team`), `sales` (dueño de `e2e-sales`), `salesCashier` (cajera de
`e2e-sales`), `returns` (dueño de `e2e-returns`), `returnsCashier` (cajera de `e2e-returns`),
`cashSessions` (dueño de `e2e-cash-sessions`), `cashSessionsCashier` (cajera de
`e2e-cash-sessions`), `reports` (dueño de `e2e-reports`) y `reportSchedules` (dueño de
`e2e-report-schedules`), y
guarda las sesiones en
`tests/e2e/.auth/`. El estado
(`tests/e2e/.state.json`), las sesiones y los
resultados (`test-results/`) están ignorados por git. Las pruebas de workspace/POS/facturas de
proveedor/terminales POS/soporte de tienda/equipo/ventas/devoluciones/cajas/reportes/reportes
programados envían el header
`X-Tenant` (aceptado en `local`/`testing`) para no depender de DNS de subdominios. Las pruebas que
descubren un bug se dejan fallando y se documentan en `docs/e2e-known-issues.md`. Playwright aún no
se ejecuta en CI.

## Roadmap

| Fase | Contenido |
|---|---|
| 0 | Fundaciones, auth, multi-tenancy, panel, Reverb, CI |
| 1 | Registro/onboarding y facturación automática (hecho: usuario + tienda + trial + dueño + paquetes con límites/funciones y precios IVA incluido + Stripe/MercadoPago/webhooks + gracia de 5 días + portal/cancelación + correos + configuración inicial); pendiente facturación fiscal CFDI/PAC y credenciales reales de producción |
| 2 | En curso: workspace, sucursales/almacenes, catálogo (con importación CSV), inventario, compras (edición en borrador y deduplicación), lectura de tickets y facturas de proveedor (fotos/PDF de tickets no fiscales con OCR Tesseract y parser multiformato, XML CFDI, QR opcional y creación de producto en revisión, Tandas 1A-1C) y sincronización POS 2A-2C; faltan catálogo maestro/variantes, credenciales de OCR nube/IA (opcional) y cierre de pendientes de Fases 3/4 |
| 3 | POS online: carrito, pagos, tickets y ventas en espera hechos en `/pos`; faltan caja, devoluciones, descuentos con permiso, propina, roles/cajero y pruebas E2E en CI |
| 4 | POS offline: PWA, IndexedDB, outbox/colas sin red, reintentos, storage persistente, actualización controlada, pantalla completa y prueba Playwright de red intermitente hechos; faltan hardware real, impresión silenciosa y bloqueo kiosco del sistema operativo |
| 5 | Reportes básicos/avanzados (ventas, utilidad, productos, cajeros, cajas, inventario valorizado/rotación estimada, compras/proveedores con pagos y CxP real, CSV/Excel), reportes programados por correo, chat/soporte en tiempo real con IA, configuración inicial y permisos hechos; faltan configuración avanzada, dashboard de plataforma e impersonation |
| 6 | Endurecimiento, respaldos, monitoreo, migración del sistema anterior y beta |

## POS offline (decisión de arquitectura)

El backoffice usa Inertia, pero el POS será una **PWA independiente** servida en `/pos` y con su
propio service worker (scope `/pos/`). Así puede arrancar sin red y operar con IndexedDB.

- Ventas con UUID generado en el cliente para idempotencia.
- Sincronización por lotes (`pull` de catálogo y `push` de ventas/movimientos).
- Inventario basado en movimientos inmutables para evitar conflictos entre cajas.
- Numeración de tickets por rangos reservados a cada terminal.
- El servidor recalcula los totales al sincronizar y marca diferencias para revisión.

## Recepción de tickets y facturas de proveedor

Objetivo: leer el ticket/factura del proveedor (aunque no sea comprobante fiscal) y cargar
cantidades al inventario, siempre con revisión humana.

Flujo implementado (Tandas 1A, 1B y 1C, México):

1. **Entrada**: subida de foto (JPG, PNG, WebP), PDF o XML CFDI 4.0/3.3 desde
   `/app/supplier-documents/create` (el archivo queda en disco privado y el procesamiento corre en
   cola). El caso principal son tickets no fiscales de proveedor (preventas, notas de remisión,
   órdenes de venta); opcionalmente, dentro de un bloque colapsable, se puede adjuntar una foto del
   QR de un CFDI: el servidor la decodifica con `zbarimg`, `QrInvoicePayloadParser` extrae UUID, RFC
   emisor/receptor, total y moneda de la URL SAT y asocia el `qr_payload` a la próxima factura.
2. **Extracción**: `CfdiXmlExtractor` devuelve proveedor (RFC y nombre), folio o UUID, fecha,
   moneda, líneas (código, descripción, cantidad, costo, tasa de impuesto) y totales. Para fotos/PDF,
   `ImagePreprocessor` normaliza la imagen (recorta el papel sobre fondos oscuros, elimina tinta
   azul/bolígrafo y su contorno, escala de grises y reescala) y `TesseractOcrExtractor` usa
   `pdftotext` si el PDF trae texto o `pdftoppm` + Tesseract si es escaneado/foto (`spa+eng`). Los
   tickets con columnas `NO. CLAVE CANT PRECIO IMPORTE` se reintentan con `--psm 4` si ese pase
   detecta más filas con precio. `SupplierTicketTextParser` interpreta formatos de ticket no fiscal
   (descripción + fila código/cantidad/precio/importe, `$precio, CANT: n, TOTAL: $x`, órdenes con
   `Cant. Precio Desc. SubTot`, distribuidores `Cant Descripcion Tot`), fechas `dd/mm/yyyy` y largas
   en español, IVA/IEPS incluidos o agregados, descuentos, redondeo y cantidades perdidas. El flujo
   genérico `OcrInvoiceTextParser` queda para documentos con RFC/folio. El texto crudo se guarda en
   `raw_text`; si no se detectan líneas el documento queda en error con un mensaje claro. También
   pueden habilitarse `CloudOcrExtractor` (Google Cloud Vision) o `AiVisionExtractor` (Chat
   Completions compatible con OpenAI); ambos están deshabilitados por defecto.
3. **Coincidencia**: proveedor por RFC o, en tickets sin RFC, por nombre normalizado (si no hay
   coincidencia se elige manualmente); líneas por mapping proveedor (código del proveedor →
   producto), código de barras, SKU y nombre aproximado, con nivel de coincidencia visible.
4. **Revisión humana**: `/app/supplier-documents/{id}` permite corregir proveedor, almacén,
   documento, fecha, cantidades, costos, impuestos y productos, ignorar líneas o crear un producto
   nuevo por línea desde un diálogo. Si el proveedor no existe o los totales no cuadran, se avisa
   antes de confirmar. Los PDF/imágenes muestran una vista previa inline del archivo original (solo
   autenticada y aislada por tenant).
5. **Aplicación**: **Guardar borrador** crea la compra en `draft`; **Confirmar y recibir** crea la
   compra y ejecuta la misma recepción a stock existente (`PurchaseManager`/`StockManager`). En
   ambos casos se guarda el mapping proveedor ↔ producto y el documento queda enlazado a la compra.

La importación nunca mueve stock directamente ni confirma dos veces un documento. Los productos
creados desde la revisión nacen sin stock inicial; el inventario se mueve solo al recibir la compra.
Las compras importadas conservan la tasa de impuesto de cada línea de la factura y se sigue aplicando
la regla de documento único por proveedor (una compra cancelada no bloquea).

Requisitos y configuración del OCR/QR local:

- La imagen Docker instala `poppler-utils`, `tesseract-ocr`, `tesseract-ocr-eng`,
  `tesseract-ocr-spa` y `zbar-tools`; después de actualizar el `Dockerfile` hay que reconstruir con
  `docker compose up -d --build --force-recreate`. El worker de colas del compose usa timeout 180
  segundos para dar margen al OCR.
- **Variable de control en `.env`**: `PURCHASING_TESSERACT_ENABLED=true|false` habilita/deshabilita
  la lectura local con Tesseract. Si tu sistema no tiene Tesseract/poppler instalados, ponlo en
  `false`: la app rechazará PDF/fotos con un mensaje claro y solo aceptará XML CFDI (la pantalla de
  subida también oculta PDF/fotos). `PURCHASING_QR_ENABLED=true|false` hace lo equivalente para la
  lectura local de QR con `zbarimg`. `PURCHASING_OCR_PREPROCESS=true|false` controla la
  normalización de imagen antes de Tesseract (por defecto activa).
- El idioma, DPI del PDF, modo de segmentación (`psm`), timeout y rutas de binarios se ajustan en
  `config/purchasing.php` (`ocr`); por defecto `spa+eng`, 200 DPI, `--psm 6` y 120 s. `.env.example`
  documenta las variables opcionales.
- **Drivers en la nube/IA**: `PURCHASING_CLOUD_OCR_ENABLED=true` + `PURCHASING_CLOUD_OCR_API_KEY`
  (Google Cloud Vision) y `PURCHASING_AI_VISION_ENABLED=true` + `PURCHASING_AI_VISION_API_KEY`
  (compatible con OpenAI; modelo y URL base configurables con `PURCHASING_AI_VISION_MODEL` y
  `PURCHASING_AI_VISION_BASE_URL`). Están deshabilitados por defecto; requieren credenciales y
  validarse con el proveedor real.
- Los tests no necesitan Tesseract, poppler, zbarimg ni credenciales externas:
  `TesseractOcrExtractor` y `QrCodeDecoder` reciben `ProcessRunner` y la suite inyecta
  `FakeOcrProcessRunner`; los drivers nube/IA se prueban con `Http::fake`. Los formatos de ticket,
  el preprocesador de imagen, el reintento `--psm 4`, la coincidencia por nombre y la
  confirmación/recepción se cubren en `SupplierTicketOcrTest` con textos transcritos; las fotos
  reales de prueba quedan en `storage/app/private/samples` (ignorado por git).

Pendientes y limitaciones:

- Otros formatos de ticket de proveedores distintos a los soportados pueden requerir ajustar
  `SupplierTicketTextParser`; la pantalla de revisión siempre permite corregir las líneas.
- El QR estándar mexicano solo identifica el CFDI (UUID, RFC, total): no trae conceptos. No se
  descarga automáticamente un XML desde la URL del QR para evitar SSRF; las líneas requieren subir
  el XML, PDF o foto del ticket.
- Los drivers `CloudOcrExtractor` / `AiVisionExtractor` están implementados pero deshabilitados por
  defecto hasta definir proveedor, credenciales y modelo compatibles.
- Para OCR real se usa la imagen Docker (incluye Tesseract+poppler); en un host sin esos binarios
  solo funciona el XML CFDI.

## Datos de productos

No conviene importar el catálogo anterior sin limpiar. La estrategia será:

- Catálogo con el **código de barras como identificador principal**.
- Un catálogo maestro de plataforma (producto, marca, categoría, imagen) y precios por tienda.
- Importación CSV con validación, detección de duplicados y pantalla de revisión.
- Enriquecimiento opcional con Open Food Facts u otra base pública para productos empacados,
  siempre verificando el resultado.

## Producción

- Configurar MySQL/PostgreSQL, Redis, colas con supervisor y `php artisan schedule:work`.
- Ejecutar `php artisan filament:assets` en cada despliegue (los assets publicados no se versionan).
- Servir Reverb detrás de Nginx/WSS.
- Respaldos automáticos y probar la restauración.
- HTTPS obligatorio y `SESSION_DOMAIN` con el dominio raíz para compartir sesión entre subdominios.
