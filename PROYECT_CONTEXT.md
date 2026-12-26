# PROYECT_CONTEXT.md — TiendaLEVA

> Documento vivo del proyecto. Sirve para saber qué existe, qué falta y qué decisiones están tomadas.
> Última actualización: **2026-12-26** (ajuste a la cuenta de punta a punta, terminal POS con
> vistas Panel/Vender/Productos/Ventas, imágenes de producto guardadas en el sistema y catálogo
> semilla compartido con carga inicial/captura de precios).
>
> Leyenda:
> - `[x]` hecho y probado.
> - `[~]` parcial o con limitaciones conocidas.
> - `[ ]` pendiente.

---

## 1. Qué es TiendaLEVA

SaaS multi-tienda para punto de venta, inventario, compras, reportes y soporte en tiempo real.

Cada negocio (tenant) se registra, paga una mensualidad, tiene su propio subdominio y usa el sistema
de forma aislada. La plataforma tiene un panel propio para administrar todas las tiendas,
suscripciones y métricas.

**Estado general:** Fase 0 completada. Fase 1 completa en cobro automático: paquetes con precio
mensual con IVA incluido, límites y funciones, suscripciones con Stripe o MercadoPago seleccionable
por `.env`, webhooks idempotentes, portal/cancelación, periodo de gracia de 5 días y activación
manual desde `/admin`. Fase 2 en curso: catálogo, inventario y compras operativos (incluye edición de
borradores, deduplicación de documentos, pagos a proveedores con cuentas por pagar reales y lectura de
tickets/facturas de proveedor en México: XML CFDI en Tanda 1A, fotos/PDF de tickets no fiscales y
CFDI con Tesseract local en Docker (Tanda 1B), lectura de QR y creación de producto en revisión más
drivers nube/IA configurables (Tanda 1C). Para tickets no fiscales se agregó preprocesamiento de
imagen (recorte, limpieza de tinta azul), parser multiformato, coincidencia de proveedor por nombre
y prueba real con fotos de preventas LALA/LEGIL/DIZORY/Pedigree. La sincronización 2A,
2B y 2C está hecha: UUIDs y tombstones en entidades sincronizables, contrato en `docs/sync-contract.md`,
emparejamiento/autenticación de terminales POS (`/app/pos-devices`, `/api/pos/pair`, `/api/pos/me`),
`GET /api/pos/sync/pull` incremental de catálogo/stock/tombstones con cursor opaco/filtro/paginación,
`POST /api/pos/sync/push` idempotente de ventas/líneas/pagos con descuento de stock vía `StockManager`
y `POST /api/pos/sync/numbering/claim` para rangos de folios por terminal. La importación CSV de
catálogo (Tanda 2D), el backoffice de ventas (3A), el POS `/pos` con carrito, pagos, ticket y ventas en
espera (3B/3C) y las sesiones de caja por terminal con backoffice `/app/cash-sessions`, sync y
apertura/cierre/arqueo offline en el POS (Tandas 3D/4A), los roles/permisos/equipo del backoffice
(Tanda 3E), el cajero/PIN con atribución en el POS (Tanda 4B), las devoluciones/notas de crédito con
backoffice y POS (Tanda 3F), los descuentos por línea con propina (Tanda 3G), el endurecimiento
offline del POS (Tanda 4C: rangos pre-reclamados, reintentos con backoff, storage persistente,
cola/mantenimiento, actualización controlada, pantalla completa y prueba Playwright de red
intermitente) y los reportes básicos (Tanda 5A: ventas, utilidad, productos, cajeros, cajas y métodos
de pago en `/app/reports`), los movimientos manuales de efectivo (retiros/depósitos/ajustes desde el
POS con `POST /api/pos/sync/cash-movements`, auditoría y efecto en caja), los reportes avanzados
(inventario valorizado/rotación estimada, compras/proveedores con pagos y CxP real, y exportación
CSV/Excel), los reportes programados por correo, el chat/soporte en tiempo real con asistente IA y
escalamiento humano, y los pagos a proveedores también están hechos; la lectura de tickets reales de
proveedores (fotos con Tesseract en Docker) está probada y cubierta por tests; faltan credenciales
reales de cobro, credenciales de OCR nube/IA (opcional) y facturación fiscal (CFDI/PAC queda para un
sistema separado); producción sigue pendiente. La **tanda de experiencia Paquete 1 (tienda única)**
del 2026-12-26 está hecha: `/app` es el destino de auth/onboarding/verificación, suscripción en
`/app/suscripcion`, gating de `/dashboard` por `multi_store` y de `/app/locations` por `locations`,
funciones `multi_store`/`locations` en `Plan::FEATURES`, matriz Paquete 1 (`basico`, 5,000
productos) + Paquete 2 en el seeder y `tenants.limit_overrides` con auditoría. Queda para la tanda
multi-tienda el panel de métricas en `/dashboard`, crear la segunda tienda desde `/admin` enlazada
al dueño y la acción «Cambiar paquete».

---

## 2. Stack y entorno

| Capa | Tecnología |
|---|---|
| Backend | Laravel 12.77, PHP 8.2 |
| Frontend tenant/central | React 19, Inertia 2, TypeScript, Tailwind 4, shadcn/ui |
| Panel de plataforma | Filament 4.17.1 (fijado por seguridad) |
| Tiempo real | Laravel Reverb + Echo (chat/soporte en tiempo real con presencia y canales privados) |
| Base local | MariaDB 11.8 en Docker, `127.0.0.1:3306`, base `tiendaleva` |
| Base de tests | SQLite en memoria (forzado por `tests/bootstrap.php` y `.env.testing`) |
| Colas / scheduler | Base de datos local; `composer dev` levanta worker y scheduler. El worker de Docker usa timeout 180 para OCR |
| Correo local | SMTP en `127.0.0.1:1025`; tests usan driver `array` |
| CI | GitHub Actions: build, TypeScript, Pint y tests |
| API POS | `routes/api.php` bajo `/api/pos`; emparejamiento por código, Bearer token hasheado (sin Sanctum), pull incremental, push de ventas y numeración |
| Cobro de suscripciones | `BILLING_GATEWAY=manual|stripe|mercadopago`; Checkout/Portal de Stripe y `preapproval` de MercadoPago; webhooks firmados en `/webhooks/billing/{provider}`; gracia `BILLING_GRACE_DAYS=5`; scheduler `billing:process-subscriptions` |

**Comandos principales**

```bash
composer dev                         # HTTP + queue + Reverb + scheduler + Vite
php artisan test                     # tests (SQLite en memoria)
npx tsc --noEmit                     # typecheck
npm run build                        # assets
vendor/bin/pint --test               # estilo PHP
php artisan migrate --seed           # migraciones + datos demo
php artisan schedule:list            # recordatorios y reportes programados
php artisan tenants:send-trial-reminders
php artisan reports:send-scheduled
php artisan billing:process-subscriptions  # pruebas vencidas, gracia y cancelaciones
```

---

## 3. Arquitectura y modelo de dominio

### Jerarquía

```text
Plataforma (SaaS)
  └── Tenant / negocio (subdominio, suscripción, catálogo, datos aislados)
        ├── Membership (usuario ↔ tenant + rol)
        ├── Branch / sucursal
        │     └── Warehouse / almacén
        │           └── Stock
        ├── Product / producto (SKU y código de barras únicos por tenant)
        │     ├── Category
        │     └── Tax
        ├── Supplier / proveedor
        │     ├── SupplierDocument / factura XML CFDI
        │     │     └── SupplierDocumentLine
        │     ├── SupplierProductMapping / código proveedor ↔ producto
        │     └── Purchase / compra
        │           └── PurchaseItem
        ├── StockMovement (inicial, ajuste, transferencia, compra, futuras ventas)
        └── Subscription (proveedor, gracia, cancelación) → Plan / paquete (precio IVA incluido,
              límites numéricos y features JSON)
BillingWebhookEvent (plataforma: provider + event_id idempotente, payload y processed_at)
```

### Separación de superficies

| URL | Qué es | Quién entra |
|---|---|---|
| `/` | Landing | Público |
| `/register` | Registro de negocio + trial + dueño | Público |
| `/dashboard` | Panel central multi-tienda: “Mis tiendas”, suscripción, uso, checkout/portal/cancelar. Solo platform admin o dueño de una tienda con `multi_store`; si no, redirige a `/app` de su tienda (o `/app/suscripcion` si está suspendida) | Dueño multi-tienda / platform admin |
| `/stores/{tenant}/settings` | Configuración inicial/tienda | Dueño/admin del tenant o platform admin |
| `/app` | Workspace operativo de una tienda (destino de login, registro, verificación, recuperación y onboarding) | Miembros del tenant; platform admin para soporte |
| `/app/suscripcion` | Plan actual, uso vs. límites, funciones, estado/periodo y cancelar al final del periodo | Solo dueño (o platform admin); resoluble aún suspendida |
| `/auth/handoff/{user}` | Puente SSO firmado temporal (`redirect` limitado a `/app`) cuando la cookie de sesión no cubre otro host (localhost o dominio propio) | Usuario con URL firmada |
| `/admin` | Panel de plataforma: tiendas, paquetes, suscripciones | Solo `is_platform_admin` |
| `/webhooks/billing/{provider}` | Webhooks firmados de Stripe/MercadoPago (sin CSRF) | Proveedor de pago |
| `/pos` | POS PWA (Fases 3/4): emparejamiento, catálogo, ventas, devoluciones, caja y cajero/PIN offline | Terminal emparejada por tienda |

**Importante:** “Mis tiendas” son cuentas de negocio, no sucursales. Las sucursales viven dentro del
tenant y se gestionan en `/app/locations`.

### Multi-tenancy

- Una sola base de datos, `tenant_id` en tablas de negocio.
- `App\Models\Concerns\BelongsToTenant`: global scope + relleno/bloqueo de `tenant_id`.
- `App\Tenancy\TenantContext`: tienda activa durante la petición.
- `ResolveTenant`: resuelve por subdominio/dominio y limpia `TenantContext` por petición; `X-Tenant` solo en local/testing. Una tienda suspendida solo se resuelve para `/app/suscripcion` (el resto de `/app` da 404).
- `tenant.required` + `tenant.member` protegen `/app`; platform admins pueden entrar.
- `tenant.can:<permiso>` aplica roles/permisos; `tenant.feature:<feature>` aplica funciones del
  paquete (platform admin exento) y responde 403 si el paquete no la incluye.
- Regla: toda tabla de negocio debe tener `tenant_id`, usar el trait e incluir `tenant_id` en sus
  índices únicos. Cada módulo necesita pruebas de aislamiento.

### Dinero, impuestos y stock

- Precios/costos: `decimal(12,2)`; cantidades: `decimal(12,3)`.
- Los impuestos se guardan por producto (`tax_id`) y se congelan como snapshot en las compras. Las
  compras importadas desde factura pueden conservar la tasa por línea del documento
  (`PurchaseManager::syncItems` acepta `tax_rate`/`tax_included` en el ítem).
- Las tiendas nuevas usan **MXN** y **America/Mexico_City** por defecto (`config/tenancy.php`).
- `stock_movements` es el historial; `stocks` es el saldo por almacén. Todo cambio pasa por
  `App\Services\Inventory\StockManager`.
- Movimientos firmados: `initial` y `purchase` positivos; `adjustment` puede ser positivo o negativo;
  transferencias generan `transfer_out` y `transfer_in`.
- Las compras nacen en `draft`; solo al **recibir** se suman al stock.

---

## 4. Estado por fases

## Fase 0 — Fundaciones

**Estado: completada.**

- [x] Laravel 12 + React 19 + Inertia 2 + TypeScript.
- [x] Vite 6 + Tailwind 4 + shadcn/ui + tema oscuro por defecto.
- [x] Autenticación: registro, login, logout, recuperación de contraseña y perfil.
- [~] Verificación de correo: rutas/plantillas presentes, pero no es obligatoria para usar la
      cuenta.
- [x] Multi-tenant base: `Tenant`, `Membership`, `TenantSetting`, contexto, middleware y trait.
- [x] Resolución por subdominio/dominio y cabecera local.
- [x] Panel de plataforma con Filament en `/admin`, restringido a `is_platform_admin`.
- [x] Reverb + Echo configurados (sin funcionalidad de chat todavía).
- [x] CI con build, TypeScript, Pint y tests. Incluye SQLite forzado, eliminación de la testsuite
      Unit vacía y rutas de Inertia en minúsculas para Linux.
- [x] Tests forzados a SQLite en memoria (CI no depende de MariaDB).
- [x] MariaDB local y seed demo.

## Fase 1 — Onboarding, paquetes y facturación automática

**Estado: completa en cobro automático y paquetes; faltan credenciales reales de producción,
precios definitivos y facturación fiscal (CFDI/PAC diferida a un sistema separado).**

- [x] Registro que crea usuario + tienda + trial de 14 días + membresía `owner`.
- [x] Slugs normalizados, reservados y únicos por tienda.
- [x] `RegisterRequest` (validación fuera del controlador).
- [x] Paquetes (`plans`, antes “planes”) CRUD en `/admin/plans` con etiqueta **paquetes**: precio
      mensual con **IVA incluido**, moneda, `stripe_price_id`, límites numéricos (`max_employees`,
      `max_pos_devices`, `max_warehouses`, `max_branches`, `max_products`, `max_suppliers`; `null` =
      ilimitado, `0` = no permitido) y `features` JSON (`supplier_documents`, `advanced_reports`,
      `scheduled_reports`, `support_chat`; `null` legado = todas, `[]` = ninguna).
- [x] Suscripción por tenant con estados `trialing`, `active`, `past_due`, `suspended`, `canceled` y
      campos de proveedor (`billing_provider`, `provider_customer_id`, `provider_subscription_id`,
      `provider_status`, `cancel_at_period_end`, `grace_ends_at`, `last_payment_at`,
      `last_payment_failed_at`, `canceled_at`).
- [x] Acciones manuales en `/admin/tenants`: extender prueba, activar con paquete, suspender.
- [x] Límites aplicados centralmente con `PlanAccess` y `PlanLimitException` en empleados (sin contar
      al dueño), terminales POS, sucursales/almacenes, productos, proveedores, productos nuevos por
      CSV e importación desde factura de proveedor. Bajar de límite no borra datos: solo bloquea
      creaciones nuevas; editar/actualizar sigue permitido.
- [x] Funciones de paquete aplicadas con middleware `tenant.feature`: bloquea facturas de proveedor,
      reportes avanzados/exportaciones, reportes programados, chat de soporte y `locations`
      (`/app/locations` + sucursales/almacenes); sidebar, panel y reportes reciben
      `tenantFeatures`/`features` para ocultar lo no incluido. Platform admin exento. `multi_store`
      y `locations` se agregaron a `Plan::FEATURES`; `features = null` legado solo conserva las
      cuatro funciones originales (`Plan::LEGACY_FEATURES`).
- [x] Tanda 2026-12-26 experiencia Paquete 1: matriz Paquete 1 en `basico` (1 empleado, 1 terminal,
      1 sucursal, 1 almacén, 5,000 productos, proveedores ilimitados, solo `supplier_documents` +
      `support_chat`) y `paquete-2` en el seeder (4 empleados, 3 terminales, 2 sucursales, 2
      almacenes, productos/proveedores ilimitados, todas las funciones, precio 0 marcador);
      `tenants.limit_overrides` con `PlanAccess` override > plan y UI «Límites personalizados» en
      `/admin/tenants/{id}/edit` con auditoría y vuelta al valor del plan; `/dashboard` bloqueado
      por `multi_store`/dueño y `/app/locations` por `locations`; login/registro/verificación/
      recuperación/onboarding caen en `/app` (con handoff firmado si la cookie no cruza de host);
      `/app/suscripcion` solo dueño con uso vs. límites y cancelación manual al final del periodo;
      callbacks Stripe/MercadoPago a `/app/suscripcion`; interfaz Paquete 1 sin sucursales/almacenes
      (menú, tarjetas, selectores de una opción); chat y reportes básicos visibles.
- [x] Correo de bienvenida, prueba extendida, suscripción activada, pago recibido, pago fallido con
      gracia, suscripción cancelada y tienda suspendida.
- [x] Recordatorio de fin de prueba (comando + scheduler diario 09:00).
- [x] Cobro automático con **Stripe** o **MercadoPago** seleccionable en `.env`
      (`BILLING_GATEWAY=manual|stripe|mercadopago`, default `manual`) mediante `BillingManager` +
      `BillingGateway`: Stripe Checkout Session (`mode=subscription`), portal de pagos y cancelación
      al final del periodo; MercadoPago `preapproval` mensual y cancelación.
- [x] Webhooks públicos firmados e idempotentes (`/webhooks/billing/stripe` y
      `/webhooks/billing/mercadopago`, CSRF exento) verificados con `Stripe-Signature` / `x-signature`,
      guardados en `billing_webhook_events` (único `provider+event_id`) y procesados por
      `ProcessBillingWebhook`; eventos Stripe de checkout, suscripción, factura pagada/fallida y
      borrado; MercadoPago preapproval y authorized_payments con consulta a su API.
- [x] Ciclo de vida centralizado en `SubscriptionManager`: prueba vencida o pago fallido pasa a
      `past_due` con `grace_ends_at = vencimiento + BILLING_GRACE_DAYS` (5 días por defecto); al
      expirar la gracia suspende tienda y suscripción; cancelación programada se ejecuta al final del
      periodo; pago exitoso reactiva y limpia la gracia. Scheduler `billing:process-subscriptions`
      cada 10 minutos.
- [x] Dashboard central `/dashboard` muestra paquete (precio con IVA incluido), uso por recurso y
      funciones; solo dueño o admin de plataforma puede iniciar checkout, abrir portal o cancelar.
- [x] Configuración inicial de tienda: nombre, moneda, zona horaria y pie de ticket.
- [x] Página de configuración con layout central o de tenant según contexto.
- [x] Mensajes flash en el workspace.
- [x] Reinicio de prueba desde `/admin` y registro de correos en cola (`BillingNotifier`).
- [ ] Credenciales reales/sandbox de Stripe y MercadoPago y validación de webhooks en producción.
- [ ] Facturas/recibos de suscripción e historial de pagos locales (el historial vive en el
      proveedor).
- [ ] Precios definitivos de paquetes (el seeder crea `basico`/Paquete 1 y `paquete-2` con precio 0
      como marcador).
- [ ] Tanda multi-tienda (siguiente): panel central con métricas en `/dashboard`, crear la segunda
      tienda desde `/admin` enlazada al dueño y acción «Cambiar paquete» (la base de funciones,
      gating y overrides ya existe).
- [ ] Preferencias de notificación de cobro por usuario/tienda.
- [ ] Facturación fiscal CFDI/PAC (diferida a un sistema de facturación separado; los precios se
      manejan con IVA incluido).

## Fase 2 — Catálogo, inventario y compras

**Estado: en curso. Núcleo operativo, importación CSV de catálogo (Tanda 2D), lectura de facturas
(XML CFDI, OCR local Tesseract, QR, creación de producto y drivers nube/IA opcionales) y
sincronización POS 2A/2B/2C hechos; faltan catálogo maestro/variantes y la validación real de
facturas con credenciales externas. El POS online/offline avanzó en las Tandas 3A-3C.**

### Workspace y ubicaciones

- [x] Workspace `/app` con layout, sidebar y rutas tenant.
- [x] `tenant.required` + `tenant.member`.
- [x] `TenantProvisioner`: sucursal principal + almacén principal para tenants nuevos/existentes.
- [x] Backfill de tenants existentes.
- [x] `/app/locations`: crear/editar sucursales y almacenes; un solo almacén principal.
- [x] Enlaces desde panel, inventario y sidebar.
- [~] No hay eliminación de sucursales/almacenes para proteger stock e historial.

### Catálogo

- [x] Categorías CRUD (por tenant).
- [x] Impuestos CRUD (tasa, incluido en precio, activo).
- [x] Productos CRUD: nombre, SKU, código de barras, categoría, impuesto, unidad, precio, costo,
      descripción, activo.
- [x] SKU y código de barras únicos por tenant.
- [x] Búsqueda por nombre/SKU/código de barras y paginación.
- [x] Stock inicial al crear producto (almacén, cantidad y mínimo).
- [x] Validación de categoría/impuesto/almacén contra la tienda activa.
- [x] Importación CSV del catálogo en `/app/products/import` (Tanda 2D): plantilla descargable,
      archivo privado por tenant, vista previa por fila con creación/actualización/errores,
      upsert por SKU que no toca el stock existente y stock inicial/mínimo solo para productos
      nuevos vía `StockManager::recordInitial` (hasta 1000 filas, 2 MB; categorías/impuestos por
      nombre exacto; unicidad de SKU/código de barras en archivo y contra el catálogo).
- [x] Imágenes de producto guardadas en TiendaLEVA (Tanda 2026-12-26): columnas `image_path`,
      `image_thumb_path`, `image_source`, `image_source_url`, `image_checksum`,
      `image_size_bytes`, `image_updated_at`, `brand`, `presentation` y `seed_catalog_item_id`;
      subida/reemplazo/eliminación en el formulario con validación JPG/PNG/WebP y miniatura JPEG
      (`ProductImageService` + `ImageProcessor`), archivos propios por tienda en
      `tenant-products/{tenant_id}/`, rutas autenticadas `/app/products/{product}/image` y
      `/api/pos/products/{product}/image`, y prohibición de activos con precio cero.
- [x] Catálogo semilla compartido (`seed_catalog_items`, global, ODbL/CC BY-SA con `source` y
      `source_url`): CSV v2 y atribución versionados en `database/data/seed-catalog/`, importador
      idempotente por código de barras (`seed-catalog:import`/`SeedCatalogSeeder`), descarga única
      en cola de imágenes (no versionadas, van a `storage/app/private/seed-catalog/`) con validación
      de tipo/tamaño, miniatura, checksum y estado (`DownloadSeedCatalogImage` +
      `SeedCatalogImageService`), reintento de fallidas y panel Filament
      `/admin/seed-catalog-items` con conteos/tamaño/acciones. El POS cachea miniaturas en Dexie
      `product_images` (LRU 300/20 MB) y las muestra en carrito/productos/búsqueda offline.
- [x] Carga inicial de tienda desde `/app/products/catalog` (explorar/buscar por categoría,
      seleccionar todo/categoría/sueltos, duplicados por código de barras y límite del paquete) y
      captura rápida `/app/products/catalog/price-capture` (precio > 0 obligatorio para activar,
      costo/impuesto/stock inicial opcional vía `StockManager`, sin sobrescribir existentes).
      Pruebas `SeedCatalogTest`/`SeedCatalogAdminTest` y Playwright `initial-catalog.spec.ts`.
- [~] Catálogo maestro compartido y enriquecimiento por EAN (Open Food Facts u otra fuente):
      catálogo semilla base e imágenes descargadas hechos; el suplemento de limpieza de 54 productos
      y el enriquecimiento por escaneo quedan pendientes.
- [ ] Variantes de producto (talla/color). Decisión actual: un SKU por producto.
- [~] Eliminación de producto: bloqueada si tiene movimientos de inventario (se desactiva en su
      lugar); sin historial es física y arrastra su fila de stock. Evaluar soft delete con ventas.

### Inventario

- [x] Stock por producto/almacén con filtros.
- [x] Filtro y alertas de stock bajo (`quantity <= min_quantity`, mínimo > 0).
- [x] Ajuste manual por cantidad contada, con movimiento firmado.
- [x] Transferencias entre almacenes con dos movimientos y validación de stock suficiente.
- [x] Historial `/app/inventory/movements` con filtros por almacén/tipo.
- [x] Transacciones y bloqueo de fila al ajustar/transferir.
- [x] Movimientos inmutables; el stock no se edita directamente.
- [ ] Ajustes masivos / importación de conteo.
- [ ] Transferencias con estados (borrador/en tránsito/recibida).
- [ ] Costeo avanzado (promedio ponderado, PEPS) y valorización de inventario.

### Proveedores y compras

- [x] Proveedores CRUD; nombre/documento únicos por tienda.
- [x] No se puede eliminar un proveedor con compras.
- [x] Compras en `draft` con proveedor, almacén, fecha, documento y líneas.
- [x] Totales con impuesto del producto congelado por línea.
- [x] Snapshot de nombre/SKU/impuesto/totales en `purchase_items`.
- [x] Recibir compra: `received`, movimientos `purchase` y entrada de stock.
- [x] No se puede recibir dos veces ni cancelar una compra recibida.
- [x] Cancelar borrador sin tocar stock.
- [x] Referencia polimórfica compra → movimiento de stock.
- [x] Edición de compras en borrador con recálculo de líneas y totales.
- [x] Filtro por rango de fechas en el historial de compras.
- [x] Pagos a proveedores / cuentas por pagar: `purchase_payments` inmutables vía
      `PurchasePaymentManager` (solo compras recibidas, monto positivo contra saldo con
      `lockForUpdate`), detalle con pagado/saldo/historial y reportes/CxP con pagos reales.
- [x] Lectura XML CFDI 4.0/3.3 (México): emisor/RFC, folio o UUID, fecha, moneda, conceptos,
      impuestos trasladados por línea y totales (`CfdiXmlExtractor` + `config/purchasing.php`).
      Las retenciones se guardan en metadata pero no se descuentan del costo de compra; el aviso de
      totales de la revisión evidencia diferencias si existen.
- [x] Subida privada de XML, PDF o fotos JPG/PNG/WebP (límite 10 MB), job en cola
      `ProcessSupplierDocument` que fija y restaura `TenantContext`, y estados
      `uploaded`/`processing`/`review`/`confirmed`/`failed`.
- [x] Coincidencia de proveedor por RFC y de líneas por mapping proveedor → código de barras → SKU
      → nombre aproximado, con confianza visible en la revisión.
- [x] Pantallas `/app/supplier-documents`: listado, subida y revisión editable (cantidad, costo,
      impuesto, ignorar líneas, seleccionar proveedor/producto/almacén), con aviso si los totales
      calculados no cuadran con la factura.
- [x] Confirmar crea la compra en borrador vía `PurchaseManager` (o confirma y recibe en un paso
      usando la misma recepción a stock), enlaza el documento con la compra y guarda los mappings
      proveedor ↔ producto para futuras facturas.
- [x] Deduplicación por proveedor + número de documento (una compra cancelada no bloquea) también
      al confirmar facturas; un documento confirmado no se puede confirmar dos veces.
- [x] Lectura de PDF/fotos con Tesseract local (Tanda 1B): `TesseractOcrExtractor` usa
      `pdftotext -layout` para PDF con texto y, si es escaneado o no tiene texto útil, `pdftoppm`
      + Tesseract por página; las imágenes van directo a Tesseract (`spa+eng`, `--psm 6`, DPI y
      timeout configurables en `config/purchasing.php` -> `ocr`).
      `OcrInvoiceTextParser` heurístico extrae RFC, proveedor, folio, fecha, moneda, líneas
      (cantidad, descripción/código, costo), impuesto y totales; el texto crudo se guarda en
      `supplier_documents.raw_text`. Si no detecta líneas, marca el documento como `failed` con
      mensaje en español para subir una imagen más nítida.
- [x] Tickets de proveedor no fiscales (preventas, notas, órdenes de venta) con fotos reales:
      `ImagePreprocessor` recorta el papel sobre fondo oscuro, elimina tinta azul/bolígrafo con
      dilatación de máscara, convierte a escala de grises y reescala (`PURCHASING_OCR_PREPROCESS=true`
      por defecto; si la imagen es inválida no la toca). `TesseractOcrExtractor` reintenta con
      `--psm 4` los tickets `NO. CLAVE CANT PRECIO IMPORTE` cuando detecta más filas con precio y
      combina líneas con los totales del pase normal. `SupplierTicketTextParser` soporta 4 layouts
      observados (filas con código tipo LALA, `$precio, CANT: n, TOTAL: $x` tipo DIZORY, orden con
      `Cant. Precio Desc. SubTot` tipo Pedigree y columnas `Cant Descripcion Tot` tipo LEGIL),
      fechas `dd/mm/yyyy` y largas en español, folios opcionales, descuentos/IVA/IEPS, detección de
      impuesto incluido, tasas efectivas, costo derivado de total/cantidad, inferencia de cantidad
      por importe/precio, tolerancia de redondeo y corrección de totales mal leídos; `meta.ticket_layout`
      y `meta.document_type=ticket` se muestran en revisión. `ProductMatcher::matchSupplier` busca
      primero por RFC y luego por nombre normalizado (tickets sin RFC); proveedor no identificado se
      elige manual. La UI usa “tickets/facturas”, oculta el QR en un bloque colapsable y muestra el
      aviso de totales con tolerancia $0.05 en tickets. Tests en `SupplierTicketOcrTest` con fixtures
      de texto; fotos reales quedan en `storage/app/private/samples` (ignoradas).
- [x] Dockerfile con `poppler-utils`, `tesseract-ocr`, `tesseract-ocr-eng`, `tesseract-ocr-spa`,
      `zbar-tools` y copia de `lang/`; worker de Docker con `--timeout=180`. `docker-compose.yml`
      monta `./storage` compartido en todos los servicios y `docker-compose.override.yml` monta
      código/tests/lang/config en `app`, `queue`, `reverb` y `scheduler` para desarrollo. Los tests
      usan `FakeOcrProcessRunner` (no requieren binarios instalados); la validación real con fotos se
      hizo dentro de Docker (Tesseract 5.3 + spa/eng).
- [x] La integración local se controla desde `.env`: `PURCHASING_TESSERACT_ENABLED=true|false` y
      `PURCHASING_QR_ENABLED=true|false`. Si todos los motores OCR están apagados, la subida de
      PDF/fotos se rechaza con mensaje claro y solo se aceptan XML CFDI; la página de subida oculta
      PDF/fotos y el QR según corresponda. Valores documentados en `.env.example` (también en `.env`).
- [x] Vista previa del archivo original en la revisión (y en estado fallido): ruta autenticada
      `/app/supplier-documents/{id}/preview` inline solo para PDF/imágenes, con Content-Type seguro
      y `X-Content-Type-Options: nosniff`; el tenant no puede acceder a archivos de otro tenant.
- [x] Lectura de QR desde cámara/foto (Tanda 1C): `/app/supplier-documents/qr` recibe una foto del QR,
      la decodifica con `zbarimg` vía `ProcessRunner` (`QrCodeDecoder`) y
      `QrInvoicePayloadParser` extrae UUID, RFC emisor/receptor, total y moneda de la URL SAT;
      relaciona el proveedor por RFC y la muestra en la pantalla de subida. El `qr_payload` se
      adjunta a la próxima factura (`supplier_documents.qr_payload`) y completa RFC proveedor,
      número de documento, moneda o total cuando el extractor no los detectó. El QR estándar
      mexicano no trae conceptos, así que las líneas siguen requiriendo XML/PDF/foto.
- [~] Descarga automática de XML desde una URL del QR: no implementada para evitar SSRF; el flujo
      actual usa el QR para cabecera y pide subir el XML o una foto/PDF del ticket.
- [x] Creación de producto desde la revisión: diálogo por línea que crea el producto tenant con
      validación de SKU/código de barras/categoría/impuesto, relaciones contra la tienda activa y lo
      vincula a la línea como match manual (`SupplierDocumentManager::createProductForLine`). No
      crea stock inicial ni movimientos; el stock entra solo al recibir la compra.
- [x] Drivers en la nube/IA implementados y deshabilitados por defecto: `CloudOcrExtractor` llama a
      Google Cloud Vision (`DOCUMENT_TEXT_DETECTION`, `PURCHASING_CLOUD_OCR_*`) y
      `AiVisionExtractor` llama a un endpoint compatible con OpenAI Chat Completions con imagen o
      archivo PDF (`PURCHASING_AI_VISION_*`, modelo y URL base configurables). Ambos reutilizan
      `OcrInvoiceTextParser` y se prueban con `Http::fake`; requieren credenciales y validación con
      un proveedor real.
- [~] Adjuntos de factura y conciliación avanzada (XML/PDF/imagen original queda guardado,
      descargable y previsualizable solo para el tenant; falta conciliación automática de
      diferencias/notas de crédito).

### Sincronización (contrato para el POS offline)

- [x] Tanda 2A: UUIDs en entidades sincronizables (`Branch`, `Warehouse`, `Category`, `Tax`,
      `Product`, `Stock`, `StockMovement`) con trait `Syncable`, índice único por tenant y backfill
      de registros existentes.
- [x] Índices de cursor `(tenant_id, updated_at)` y tabla `sync_tombstones` con registro automático
      al borrar entidades `Syncable` (`tenant_id`, `resource`, `entity_uuid`, `deleted_at`).
- [x] Contrato v1 documentado en `docs/sync-contract.md` (identidad UUID, cursores, tombstones,
      auth de terminales y formato objetivo de pull/push).
- [x] Terminal POS (`PosDevice`) y pantalla `/app/pos-devices`: alta con sucursal/almacén, código de
      emparejamiento de 8 caracteres de un solo uso con HMAC y TTL configurable
      (`POS_PAIRING_CODE_TTL_MINUTES`, default 15), regeneración que invalida el token anterior y
      revocación. Códigos y tokens se guardan hasheados, nunca en claro.
- [x] Autenticación API de terminales sin Sanctum: `POST /api/pos/pair` (throttle 10/min) y
      `GET /api/pos/me`; middleware `pos.device` valida Bearer token dentro del tenant resuelto,
      actualiza `last_seen_at`, expone la terminal en `PosDeviceContext` y responde 401 si es
      inválido/revocado/ajeno. Payloads usan UUIDs y datos del tenant/terminal, no IDs internos.
- [x] Tanda 2B: `GET /api/pos/sync/pull` con `tenant.required` + `pos.device`; parámetros `cursor`
      opaco base64url (estado por recurso `(updated_at, id)` y tombstones `(deleted_at, id)`) y
      `resources` opcional (`products,categories,taxes,branches,warehouses,stocks`).
      `PosSyncService` serializa por UUID con decimales como string y fechas ISO 8601 UTC, incluye
      `deleted` (tombstones), pagina con `POS_SYNC_PAGE_SIZE` (default 200) y marca `has_more`.
      Cursor/recurso inválido responden 422; datos y tombstones se filtran por tenant; el contrato
      está actualizado en `docs/sync-contract.md`.
- [x] Tanda 2C: tablas `sales`, `sale_items`, `sale_payments`, `pos_number_sequences` y
      `pos_number_ranges`; modelos `Sale` (con `SaleStatus` accepted/needs_review, `Syncable`),
      `SaleItem`, `SalePayment`, `PosNumberSequence`, `PosNumberRange`.
- [x] `POST /api/pos/sync/push` (tenant.required + pos.device) procesa lotes de hasta 200 ventas:
      idempotencia por `uuid` (`duplicate` sin efectos), folio dentro de rango de la terminal y
      único por tenant/serie (`rejected` si no), productos por `product_uuid` del tenant
      (`rejected` si falta), líneas y pagos snapshot, totales recalculados por el servidor
      (desde cantidad/precio/tasa/impuesto incluido; `totals`/pagos del cliente sólo se comparan),
      stock descontado únicamente vía `StockManager::recordSale` con movimientos `sale` negativos
      y referencia a `Sale`. Respuesta por venta `accepted`/`duplicate`/`needs_review`/`rejected`;
      `needs_review` cubre `totals_mismatch`, `payments_mismatch` e `insufficient_stock` (política
      de sobreventa offline: permite stock negativo y marca la venta con `review_reasons`).
- [x] Numeración por terminal: `POST /api/pos/sync/numbering/claim` (`series`/`size` opcionales)
      asigna rangos consecutivos y disjuntos por tenant/serie/terminal; configuración
      `POS_NUMBERING_SERIES` (POS), `POS_NUMBERING_RANGE_SIZE` (100) y
      `POS_NUMBERING_MAX_RANGE_SIZE` (1000). `/api/pos/pair` y `/api/pos/me` exponen `numbering`
      con defaults, endpoint de reclamo y últimos 20 rangos de la terminal.
- [x] Tanda 3D: sesiones de caja por terminal/sucursal/almacén (`CashSession`,
      `CashSessionStatus`, `CashSessionManager`): `POST /api/pos/sync/cash-sessions` con eventos
      `opened`/`closed` idempotentes por UUID, una sesión abierta por terminal, cierre con
      `expected_amount = opening_amount + pagos en efectivo de ventas vinculadas`, contado,
      diferencia y notas; las ventas aceptan `cash_session_uuid` de una sesión abierta de la misma
      terminal. `/api/pos/me` y `/api/pos/pair` exponen `cash_session`; backoffice `/app/cash-sessions`
      con filtros y detalle. Los movimientos manuales de efectivo (retiros/depósitos/ajustes por
      `POST /api/pos/sync/cash-movements`, tabla `cash_movements`, idempotentes por UUID y con efecto
      firmado en el esperado) se completaron en la Tanda 4C/5 junto con el modal del POS y el detalle
      auditable en caja.
- [x] Tanda 4A: caja offline en el POS `/pos` (`resources/js/pos/cash.ts` + `cash_events` en
      Dexie): apertura con fondo inicial, chip de caja abierta, cierre con arqueo local
      (fondo + pagos en efectivo de ventas locales), notas y resumen de cierre; bloquea el cobro
      sin sesión abierta. La cola local mezcla eventos de caja y ventas por secuencia para enviar
      apertura -> ventas -> cierre; recupera la sesión abierta desde `GET /api/pos/me`/`pair` al
      recargar o reemparejar.
- [x] Tanda 4B: cajeros/PIN y atribución en el POS. `Membership` es `Syncable` con recurso
      `cashiers` (UUID, `pos_pin_salt/hash/set_at`); `PUT /app/team/{membership}/pos-pin` configura
      PIN de 4 dígitos hasheado (SHA-256 con sal) para roles que operan POS. El pull incluye
      `cashiers` con hash/sal y tombstones; el POS lista cajeros, desbloquea turno con PIN offline y
      permite bloquear/cambiar cajero. Ventas (`cashier_uuid`, snapshot nombre/FK) y cajas
      (`opened_by_*`, `closed_by_*`) validan cajero del tenant vía `PosCashierResolver`; backoffice
      de ventas/cajas muestra cajero(s).
- [x] Tanda 3F: devoluciones y notas de crédito inmutables (`CreditNote`,
      `CreditNoteItem`, `CreditNoteManager`): devolución total/parcial por venta con folio propio
      (`POS_RETURN_SERIES`, default `NC`), recálculo en servidor desde snapshots, límite acumulado
      por línea, reembolso por método original u override (`returns.refund_override` / rol
      owner-admin en POS), reposición de stock solo vía `StockManager::recordReturn` (movimientos
      `return` positivos con referencia a la nota), auditoría de cajero/usuario y backoffice
      `/app/credit-notes` + formulario en `/app/sales/{sale}`. POS: búsqueda de ticket local,
      devolución offline en `return_outbox`/`credit_notes`, `POST /api/pos/sync/returns`
      idempotente y resta de reembolsos en efectivo del esperado de caja.
- [x] Tanda 3G: descuentos por línea y propina opcional. Descuento `percent`/`amount` con motivo
      sobre `quantity * unit_price` antes de impuestos; `sales.discount_total` y snapshots en
      `sale_items`; recálculo autoritativo en `SaleSyncService` + `pricing.ts`. Límite por línea
      para rol cajero (`POS_CASHIER_DISCOUNT_LIMIT_PERCENT`, default 10%, expuesto en
      `pair`/`me` -> `meta.discounts`) y dueño/admin sin límite; ventas con descuento exigen
      cajero identificado. Propina opcional (`tip_amount`) separada del total de productos, validada
      contra pagos (`total + tip_amount`), incluida en tickets y efectivo de caja pero excluida de
      notas de crédito; devoluciones aplican descuento proporcional por cantidad.
- [x] Tanda 2026-12-26: ajuste a la cuenta (`sales.adjustment_amount` firmado después de
      impuestos + `sales.adjustment_reason` opcional, separado de descuentos por línea y propina)
      con `total = líneas + ajuste` nunca negativo, validación autoritativa en `SaleSyncService`,
      límite de descuento del cajero para ajustes negativos (`PosDiscountPolicy::
      accountAdjustmentError`, dueño/admin sin límite), payload offline/idempotente (ventas viejas
      sin campo = 0), teclado tipo calculadora seguro en `pricing.ts`, ticket, detalle de venta,
      reportes/exportaciones (`adjustment_total`, `net_adjustment`, `returns_adjustment_total`),
      devoluciones proporcionales (`credit_notes.adjustment_amount`) que cuadran con `sales.total`
      y efectivo esperado con pagos/reembolsos ajustados. Terminal POS `/pos` con riel de iconos y
      vistas Panel (métricas locales offline sin costos/utilidad), Vender (carrito tipo tarjetas,
      teclado de ajuste, Tipo integrado a `PaymentModal`, ventas en espera), Productos (catálogo
      local solo lectura) y Ventas (historial local 30 días, detalle, reimpresión y devolución);
      carrito y ajuste se conservan al navegar. Pruebas `SaleAdjustmentTest` y Playwright
      `pos-sale.spec.ts`/`pos-terminal.spec.ts`; capturas en `test-results/pos-*.png`.
- [~] PWA POS offline y UI de ventas/backoffice (Fases 3/4): POS `/pos` con carrito/pagos/ticket,
      descuentos por línea y propina, caja offline, cajero/PIN y devoluciones; backoffice de
      ventas/cajas/devoluciones/equipo, endurecimiento offline (4C), reportes básicos/avanzados
      con CSV, reportes programados y pagos a proveedores hechos; falta impresión silenciosa.

## Fase 3 — POS online

**Estado: en curso (POS `/pos` con carrito, pagos, ticket, ventas en espera, caja offline con
movimientos manuales, cajero/PIN con atribución, devoluciones, descuentos por línea, propina y
endurecimiento offline; roles, permisos, equipo del backoffice, reportes básicos/avanzados con
exportación CSV por cajero e impresión silenciosa pendiente).**

- [x] Backoffice de ventas `/app/sales`: listado con filtros (estado, terminal, fechas), detalle
      con líneas/pagos y revisión de ventas `needs_review` (`reviewed_at`/`reviewed_by`).
- [x] Carrito con búsqueda por nombre/SKU/código de barras y lectura del lector como teclado.
- [x] Teclado numérico, atajos (`F2` buscar, `F4` cobrar, `Esc` cerrar) y ventas en espera locales.
- [x] Ventas con snapshot de precio/costo/impuesto (vía `SaleSyncService`).
- [x] Descuentos con permiso y ventas en espera: ventas en espera hechas; descuentos por línea
      (`percent`/`amount` con motivo) en Tanda 3G, límite configurable para cajero y sin límite para
      dueño/admin, validados también en servidor.
- [x] Pagos mixtos, cálculo de cambio y propina opcional: pagos mixtos (efectivo/tarjeta/
      transferencia), cambio y propina opcional separada del total de productos (Tanda 3G).
      La tarjeta solo se registra como método de pago local; aún no hay cobro real al procesador.
- [ ] Cobros con tarjeta reales en POS (siguiente tanda): integración con terminal física **Clip** y
      **Tap to Pay en Android/iPhone**. Falta definir API/credenciales, modelo de cuentas por tienda
      y comisiones, autorización/captura, propina en terminal, cancelaciones, devoluciones reales,
      conciliación, política offline y pruebas con hardware/dispositivos reales.
- [x] Sesiones de caja (Tandas 3D/4A): apertura, cierre y arqueo por terminal con backoffice
      `/app/cash-sessions`, sync y flujo offline en el POS.
- [x] Movimientos manuales de efectivo: retiros, depósitos y ajustes desde `/pos` (modal
      `CashMovementModal`, motivo obligatorio, cajero/fecha y cola offline `cash_movements`),
      endpoint idempotente `POST /api/pos/sync/cash-movements` (`CashSessionManager::pushMovements`,
      tabla `cash_movements`), efecto en `expected_amount` (retiros restan, depósitos suman,
      ajustes con signo) y detalle auditable (neto + filas) en `/app/cash-sessions`.
- [x] Numeración consecutiva por tienda/terminal (`PosNumberingService` + reclamo de rangos y
      consumo de folios en el POS).
- [~] Ticket 58/80 mm: vista imprimible con ancho seleccionable y pie de ticket; impresión
      silenciosa (QZ Tray o app de escritorio) pendiente/opcional.
- [x] Devoluciones/notas de crédito (Tanda 3F): folio propio `NC` configurable, devolución
      parcial/total desde backoffice y POS, stock vía `StockManager::recordReturn`, reembolso por
      método original o override con permiso, backoffice `/app/credit-notes` y auditoría.
- [x] Tanda 3E: roles `owner`/`admin`/`cashier`/`warehouse` (`MembershipRole`) con permisos por
      módulo aplicados en rutas `/app` vía `tenant.can` (`EnsureTenantPermission` + `TenantAccess`),
      props Inertia `tenantRole`/`tenantPermissions` y navegación/acciones adaptadas. Página
      `/app/team` (`TeamController` + `TeamManager`) para agregar miembros nuevos o existentes,
      cambiar roles y eliminar; solo dueños administran dueños, nadie se edita/elimina a sí mismo y
      siempre queda al menos un dueño. Configuración sigue restringida a dueño/admin.
- [x] Turnos/ventas por cajero: cajero/PIN con desbloqueo/bloqueo en el POS, atribución de ventas
      y cajero de apertura/cierre en cajas hechos (4B); reporte de ventas por cajero y su
      exportación CSV en `/app/reports` hechos (5A/5B), conciliación de pagos a proveedores y
      reportes programados.
- [x] Descuento de stock transaccional y control de sobreventa (en el push: sobreventa permitida
      con stock negativo y `needs_review`).
- [~] Pruebas Playwright del flujo de venta: emparejamiento + venta en efectivo + ticket +
      devolución parcial + venta offline en cola/sincronización al reconectar en
      `tests/e2e/pos-sale.spec.ts`; navegación de terminal, Panel vacío/con ventas, Productos,
      Vender con ajuste por teclado, venta offline con ajuste, Ventas con detalle/reimpresión/
      devolución y efectivo esperado en `tests/e2e/pos-terminal.spec.ts` (manual, no en CI aún; el
      SW está bloqueado en Playwright). Capturas de escritorio/tablet en `test-results/pos-*.png`.

## Fase 4 — POS offline (PWA)

**Estado: operativo con pendientes de hardware/impresión (shell PWA, emparejamiento, catálogo
	local, venta, caja, cajero/PIN, devoluciones, descuentos/propina y endurecimiento 4C hechos).**

- [x] Shell PWA independiente en `/pos` (Blade + Vite propio, manifest y service worker con
      scope `/pos/` que precachea shell, manifest, icono y assets versionados de `/build/`
      detectados en el HTML; navegación network-first con fallback offline; actualizaciones
      controladas con aviso y sin recarga en la primera instalación; servidos por rutas desde
      `resources/pos/`).
- [x] Dexie/IndexedDB: catálogo, precios, impuestos, sucursales, almacenes, stock, cajeros
      (`cashiers`), outbox, recibos, meta de caja (`cash_session`), cola de eventos de caja
      (`cash_events`), movimientos manuales de efectivo (`cash_movements`), notas de crédito
      locales (`credit_notes`), cola de devoluciones (`return_outbox`) y meta local (cursor,
      numeración, descuentos, ventas en espera).
- [x] Cajero/PIN offline: selección de cajero sincronizado con PIN POS, desbloqueo local con hash,
      bloqueo/cambio de cajero, `cashier_uuid` en ventas/eventos de caja y ticket con cajero; el
      turno se bloquea al recargar y no se cobra sin cajero desbloqueado.
- [x] Devoluciones offline: búsqueda de ticket por folio en recibos sincronizados, cantidades
      parciales con validación local, método de reembolso permitido por rol, cola `return_outbox`
      ordenada con ventas/caja, actualización de stock local y resta de reembolsos en efectivo del
      esperado de la caja; las ventas aún en cola no se pueden devolver hasta sincronizarse.
- [x] Descuentos y propina offline: editor de descuento por línea en el carrito con límite de
      cajero desde `meta.discounts`, propina opcional en el modal de cobro, ticket con descuentos y
      propina, y validación de pagos contra total + propina.
- [x] Caja offline en POS: modal de apertura con fondo inicial, indicador de sesión abierta,
      cierre con efectivo contado/notas/diferencia calculada localmente (incluye movimientos),
      resumen de cierre con estado de sincronización, modal de movimientos manuales con historial
      local y cola ordenada de eventos de caja + movimientos + ventas. El POS bloquea el cobro sin
      caja abierta y recupera la sesión abierta del servidor al iniciar.
- [x] Outbox y sincronización push/pull con reintentos: ventas/devoluciones/caja encoladas por
      UUID, un solo vaciado activo ordenado por secuencia, rango de folios pre-reclamado al
      sincronizar para vender sin red, ticket pendiente si el servidor no responde, recibos
      rechazados visibles en la cola, y reintentos automáticos en segundo plano con backoff
      exponencial (5 s a 60 s) disparados al reconectar, al fallar o si queda cola pendiente.
- [x] UUID generado en cliente e idempotencia (cada venta usa `crypto.randomUUID()` y push
      idempotente; los recibos y la cola sobreviven recargas).
- [x] Emparejamiento de terminales y tokens de dispositivo (pantalla de pairing en `/pos`, token
      guardado en Dexie y verificado con `GET /api/pos/me`).
- [x] Rangos de numeración reservados por terminal (el POS reclama rangos y consume folios).
- [~] Inventario event-sourced y política de sobreventa (backend `needs_review` y marca en ticket;
      falta vista de revisión dentro del POS).
- [x] Recalculo de totales en servidor y marcado de diferencias (`SaleSyncService` + modal de
      ticket con estados `accepted`/`needs_review`/`queued`).
- [x] Storage persistente (`navigator.storage.persist` al iniciar y solicitud manual en la cola),
      modal de cola/mantenimiento (pendientes, rechazadas, para revisar, uso de almacenamiento,
      limpieza de recibos >30 días), actualización controlada del SW y botón de pantalla completa
      como base de modo kiosco (el bloqueo dedicado del sistema operativo queda fuera de la app).
- [~] Pruebas de red intermitente/offline: `pos-sale.spec.ts` vende con `context.setOffline(true)`,
      verifica el ticket en cola y la sincronización automática al reconectar; Playwright sigue
      bloqueando el SW, por lo que la recarga sin red no está cubierta por E2E automatizado.

## Fase 5 — Reportes, empleados, chat y configuración avanzada

**Estado: parcial (configuración inicial, reportes básicos 5A, reportes avanzados/CSV 5B, pagos
a proveedores, exportación Excel, reportes programados por correo y chat/soporte en tiempo real
con IA y escalamiento humano hechos).**

- [x] Configuración inicial: nombre, moneda, zona horaria y pie de ticket.
- [x] Tanda 5A: reportes básicos en `/app/reports` (`ReportController` + `ReportService`, permiso
      `reports.view` solo dueño/admin) con filtros de fecha (zona horaria del tenant) y sucursal:
      ventas brutas/netas, descuentos, impuestos, propinas, devoluciones, costo de ventas y utilidad
      bruta con snapshot `sale_items.unit_cost`; cobros/reembolsos por método; ventas por día; top
      productos con devoluciones y utilidad; ventas por cajero; cierres de caja con esperado en
      vivo para sesiones abiertas y diferencias.
- [x] Tanda 5B (reportes avanzados): inventario valorizado actual (stock × costo), stock bajo,
      rotación estimada (costo neto vendido / valor actual del inventario), compras del periodo
      separadas por estado y agrupadas por proveedor, cuentas por pagar reales (compras recibidas
      menos pagos registrados) y exportación CSV UTF-8 con BOM de resumen, ventas diarias, métodos
      de pago, productos, cajeros, cajas, inventario, compras, proveedores y pagos a proveedores en
      `GET /app/reports/export/{section}/{format?}` (también Excel SpreadsheetML `.xls`; exportaciones
      y secciones avanzadas sujetas a la función `advanced_reports` del paquete).
- [x] Pagos a proveedores y CxP real: tabla/modelo `purchase_payments` (monto, método
      efectivo/transferencia/tarjeta/cheque, fecha, referencia, notas, usuario snapshot),
      `PurchasePaymentManager` con bloqueo/validación de saldo y solo compras recibidas,
      `POST /app/purchases/{purchase}/payments` bajo `purchasing.manage`, detalle de compra con
      pagado/saldo/historial/formulario y reportes/CxP calculados con pagos reales.
- [~] Inventario valorizado/rotación y compras/CxP: valorización, pagos, saldo y listado de pagos
      hechos; falta snapshots históricos de inventario para rotación promedio real.
- [x] Reportes programados por correo: `/app/reports/schedule` (permiso `reports.view`) con
      múltiples programas por tienda (`ReportSchedule`/`ReportScheduleRun`), frecuencia
      diaria/semanal/mensual, hora y día en zona horaria del tenant, sucursal opcional,
      destinatarios dueños actuales y/o correos adicionales, contenido completo o secciones
      elegidas, formatos CSV y/o Excel, envío de prueba e historial. `ReportScheduleService`
      reutiliza `ReportService` y los exportadores (Excel multihoja y CSV por sección) y encola
      `ScheduledReportMail` por destinatario; el comando `reports:send-scheduled` corre cada
      minuto, omite tiendas inactivas y envía una vez por programa/periodo gracias al índice
      único en `report_schedule_runs`.
- [~] Exportaciones: CSV y Excel compatible (SpreadsheetML 2003 `.xls`) por sección y envío
      programado por correo hechos, incluidas compras, proveedores y pagos a proveedores.
- [x] Gestión de empleados y roles con permisos por módulo (Tanda 3E/4B; `support.view` incluido
      para todos los roles en el chat de soporte).
- [x] Chat y soporte en tiempo real tienda ↔ plataforma (Reverb): `/app/support` para todos los
      roles con conversaciones compartidas por tienda, adjuntos privados, estados, no leídos por
      usuario, asignación y bandeja `/admin/soporte` solo para platform admins; el Asistente IA
      responde primero con `SupportAiResponder` (API OpenAI-compatible configurable por
      `SUPPORT_AI_*`, guía en `resources/support/ai-guide.md`) y escala a un humano con mensaje de
      traspaso, `ai_enabled=false` y autoasignación cuando falla, no está configurado o lo requiere;
      presencia y refresco en vivo con `SupportMessageSent` / `SupportConversationUpdated`, canales
      autorizados en `routes/channels.php` y `config/filament.php` para Echo en Filament. Sin
      notificaciones por correo del chat todavía.
- [ ] Configuración avanzada: logo, ticket, impresoras, impuestos por defecto, umbrales,
      notificaciones.
- [ ] Dashboard de plataforma con MRR, tiendas activas, churn y métricas reales.
- [ ] Impersonation de tienda para soporte y auditoría.

## Fase 6 — Producción, endurecimiento y beta

**Estado: pendiente.**

- [ ] Despliegue productivo: Nginx, PHP-FPM, MySQL/PostgreSQL, Redis, Reverb WSS.
- [ ] Worker de colas y scheduler con supervisor/systemd.
- [ ] Backups automáticos y prueba de restauración.
- [ ] Monitoreo, logs centralizados y alertas (Sentry/Pulse).
- [ ] 2FA para administradores de plataforma, rate limits y auditoría.
- [ ] Migración/importación del sistema anterior.
- [ ] Beta con 2–3 tiendas y retroalimentación.
- [ ] Precios/planes definitivos y facturación fiscal si aplica.
- [ ] Términos, privacidad y soporte.

---

## 5. Pendientes transversales

- [x] Cobros automáticos (Stripe y MercadoPago seleccionables por `.env`), checkout/portal/cancelación,
      webhooks idempotentes, paquetes con límites/funciones, periodo de gracia de 5 días y correos de
      cobro; faltan credenciales reales/sandbox de producción y facturación fiscal CFDI/PAC (diferida).
- [x] Suscripciones con prueba vencida → `past_due` con gracia → suspensión automática y cancelación
      programada al final del periodo vía `billing:process-subscriptions`.
- [~] Lectura de facturas/tickets de proveedor: XML CFDI (México), OCR local con Tesseract
      (PDF/fotos), QR + prellenado de cabecera, creación de producto en revisión y drivers nube/IA
      (deshabilitados por defecto) hechos; faltan credenciales/pruebas reales de proveedores
      externos y descarga automática de XML desde QR.
- [ ] Importación y limpieza del catálogo anterior.
- [~] Catálogo maestro/seed opcional e imágenes: catálogo semilla v2 (2,000), descarga de imágenes y
      carga inicial/captura rápida hechos; falta cargar suplementos futuros (p. ej. limpieza de 54)
      y enriquecimiento por código de barras/escaneo. Clave SAT queda pendiente para después.
- [~] Sincronización POS offline: Tandas 2A-2C (UUIDs, tombstones, contrato, auth, `pull`
      incremental, `push` idempotente de ventas, rangos de numeración), backoffice de ventas (3A),
      PWA `/pos` (3B/3C/4A/4B/3F/3G/4C), caja por terminal con sync/offline (3D/4A), devoluciones,
      cajero/PIN, descuentos/propina, endurecimiento offline y movimientos manuales de efectivo
      hechos; faltan validar con terminales reales.
- [~] POS online y offline: venta, caja, devoluciones, descuentos, propina, cajero/PIN y
      reintentos/storage/cola offline operativos en `/pos`; faltan cobros con tarjeta reales
      (terminal Clip + Tap to Pay Android/iPhone), impresión silenciosa, hardware real y bloqueo
      kiosco del sistema operativo.
- [~] Reportes: básicos 5A (ventas, utilidad, productos, cajeros, cajas), avanzados 5B
      (inventario valorizado/rotación estimada, compras/proveedores con pagos y CxP real, pagos a
      proveedores) y exportación CSV/Excel y reportes programados por correo hechos.
- [ ] Despliegue, backups, monitoreo y beta.
- [~] CI: arreglado (SQLite, testsuite Unit vacía y rutas Inertia case-sensitive); validar en GitHub
      tras el push.
- [~] Tests: 269 tests / 4668 assertions en la suite PHP al cierre de esta actualización (incluye
      `SeedCatalogTest` con importación idempotente, duplicados/límite, aislamiento, `Http::fake`
      de descarga/reintento de imágenes y sync POS de miniaturas, `SeedCatalogAdminTest` de Filament,
      además de
      `SupplierTicketOcrTest` con 4 layouts de ticket, preprocesador de imagen, reintento PSM,
      coincidencia de proveedor por nombre y confirmación/recepción; además de
      `BillingCheckoutTest`, `BillingWebhookTest` con formas legadas y Stripe API 2026,
      `BillingLifecycleTest`, `PlanLimitsTest`, `PlanManagementTest` con `Http::fake`, y
      `ReportScheduleTest` con el mensaje exacto de secciones personalizadas); Playwright E2E del
      POS es manual (no CI). El spec `report-schedules.spec.ts` se validó manualmente y pasa
      completo (incidencia #5 corregida con `lang/es/validation.php`). Se validaron en vivo:
      cobro de Stripe en modo test (checkout, activación por webhooks, portal y cancelación al
      final del periodo), suscripción de MercadoPago con cuentas vendedora/compradora de prueba
      (preapproval aprobado, activación por webhooks, cancelación al final del periodo, pago
      rechazado sin activar) y OCR real en Docker con fotos de 4 tickets (LALA, LEGIL, DIZORY,
      Pedigree) procesadas por el worker `ProcessSupplierDocument` (5 líneas en LALA, totales y
      fechas correctos). En Docker los tests también corren con `lang/` montado/copiado; el
      `Dockerfile` ahora copia `lang/` y `docker-compose.override.yml` monta código en los 4
      servicios más `./storage` compartido.
- [~] Seguridad: `is_platform_admin` y aislamiento por tenant; falta 2FA/auditoría.
- [x] Roles y permisos: `MembershipRole` (`owner`/`admin`/`cashier`/`warehouse`), `TenantAccess`,
      middleware `tenant.can`, props compartidos y `/app/team` con PIN POS (Tandas 3E/4B).

---

## 6. Invariantes técnicos

1. Toda tabla de negocio lleva `tenant_id` y su modelo usa `BelongsToTenant`.
2. Los índices únicos incluyen `tenant_id` (o `branch_id` cuando aplica).
3. El stock solo cambia por `StockManager`; los movimientos son el historial.
4. Una compra solo afecta stock al pasar de `draft` a `received`; no se recibe dos veces.
5. Las líneas de compra conservan snapshots aunque el producto cambie o se elimine.
6. Los tests deben correr en SQLite; no cambiar el bootstrap para usar MySQL.
7. Los assets de Filament no se versionan: en despliegue ejecutar `php artisan filament:assets`.
8. Precios y cantidades se almacenan como decimales; el código actual usa redondeo explícito.
   Evitar `float` para nuevas lógicas de dinero y validar siempre en servidor.
9. Las rutas `/app` requieren tenant resuelto y membresía.
10. “Mis tiendas” = negocios; “Sucursales” = `Branch` dentro de un negocio.
11. Los documentos de proveedor los orquesta `SupplierDocumentManager`: el archivo vive en disco
    privado, el job restaura el `TenantContext`, y confirmar siempre crea la compra con
    `PurchaseManager` (recibir usa el mismo `StockManager`; nunca se muta stock desde el importador).
12. Los extractores viven detrás de `InvoiceExtractor` + `InvoiceExtractorManager`; los drivers se
    habilitan/deshabilitan en `config/purchasing.php`. El OCR local ejecuta binarios mediante
    `App\Services\Purchasing\Extraction\Ocr\ProcessRunner` (nunca shell con entrada del usuario) y
    sus tests inyectan un runner falso.
13. Las vistas previas inline de archivos de proveedor solo se sirven para PDF/imágenes con
    extensiones permitidas, autenticadas y aisladas por tenant; el resto se descarga.
14. Las herramientas locales de OCR/QR se controlan con `PURCHASING_TESSERACT_ENABLED` y
    `PURCHASING_QR_ENABLED`; los drivers en la nube/IA (`PURCHASING_CLOUD_OCR_ENABLED`,
    `PURCHASING_AI_VISION_ENABLED`) están deshabilitados por defecto y sus credenciales viven en
    `.env`. El QR también se ejecuta por `ProcessRunner` y nunca se descarga una URL arbitraria.
15. Crear producto desde la revisión solo crea la ficha del catálogo (sin stock ni movimientos);
    la entrada de inventario sigue ocurriendo únicamente al recibir la compra.
16. Las entidades sincronizables usan el trait `Syncable`: UUID v4 único por tenant, actualización
    de `updated_at` para el cursor y tombstone en `sync_tombstones` al borrar. Los payloads de
    sincronización y la API POS usan UUID, nunca IDs numéricos internos.
17. Las terminales POS son `PosDevice` tenant-owned ligadas a una sucursal y almacén; los códigos
    de emparejamiento y tokens se guardan como HMAC-SHA256 con `app.key`, son de un solo uso o
    revocables, y las rutas `/api/pos/*` exigen `tenant.required` + `pos.device`. El tenant y la
    terminal salen del contexto autenticado, nunca del cuerpo de la petición.
18. El pull incremental lo orquesta `PosSyncService`: devuelve sólo UUIDs (nunca IDs numéricos),
    decimales como string, fechas ISO 8601 UTC, cambios por recurso y tombstones del tenant
    autenticado; el cursor es opaco con estado `(updated_at, id)` por recurso y de tombstones, y la
    paginación usa `POS_SYNC_PAGE_SIZE` con `has_more`. Al añadir un recurso sincronizable hay que
    actualizar `PosSyncService`, el contrato y las pruebas.
19. El push de ventas lo orquesta `SaleSyncService`: es idempotente por `uuid` de venta, usa la
    sucursal/almacén de la terminal autenticada, guarda snapshots en `sale_items`/`sale_payments`,
    recalcula totales en servidor desde las líneas (nunca confía en `totals` del cliente) y valida
    folio dentro de `pos_number_ranges` de esa terminal y único por tenant/serie. Los únicos
    movimientos de stock de venta los crea `StockManager::recordSale` (cantidad negativa, tipo
    `sale`, referencia `Sale`); la política de sobreventa offline permite stock negativo y marca
    `needs_review` con `review_reasons`, nunca otra ruta de mutación de stock.
20. Los rangos de numeración los asigna `PosNumberingService`: secuencia por tenant/serie con
    `lockForUpdate`, rangos consecutivos y disjuntos por terminal en `pos_number_ranges`; la
    configuración vive en `config/pos.php`/`.env` (`POS_NUMBERING_*`) y `/api/pos/me` expone los
    rangos de la terminal. Un push con folio fuera de rango o duplicado se rechaza sin persistir.
21. Las sesiones de caja las orquesta `CashSessionManager` (`POST /api/pos/sync/cash-sessions`):
    una sola sesión abierta por terminal (`lockForUpdate`), eventos idempotentes por UUID de sesión,
    cierre con `expected_amount = opening_amount + pagos en efectivo de ventas vinculadas -
    reembolsos en efectivo de notas de crédito + efecto neto de movimientos manuales` y
    `difference = counted_amount - expected_amount`. Las ventas con `cash_session_uuid` exigen una
    sesión abierta de la misma terminal y se vinculan por `cash_session_id`; una sesión cerrada
    rechaza ventas, devoluciones y movimientos nuevos. Los movimientos manuales
    (`POST /api/pos/sync/cash-movements`, tabla `cash_movements`) son idempotentes por UUID, exigen
    sesión abierta de la terminal, tipo `withdrawal`/`deposit`/`adjustment`, motivo y cajero
    validado; retiros restan (monto positivo), depósitos suman y ajustes usan el signo del monto.
    Deben seguir pasando por `CashSessionManager::expectedAmount`/`movementsNet`; nunca mutar el
    esperado por fuera. En el POS, la cola local ordena apertura, movimientos/ventas/devoluciones y
    cierre antes de enviar y nunca permite cobrar sin sesión abierta.
22. Los permisos de tienda viven en `MembershipRole` y los evalúa `TenantAccess`; cada ruta de
    módulo en `/app` debe llevar `tenant.can:<permiso>`. Los props `tenantRole`/`tenantPermissions`
    solo controlan visibilidad en la UI. Los cambios de equipo pasan por `TeamManager`: un admin no
    administra dueños, nadie se cambia/elimina a sí mismo y siempre debe quedar al menos un dueño;
    las membresías se buscan siempre dentro del tenant activo y nunca se elimina el `User`.
23. Las devoluciones/notas de crédito las orquesta `CreditNoteManager`: son inmutables, con folio
    consecutivo por tenant (`POS_RETURN_SERIES`), recalculan importes desde `sale_items`, validan
    cantidades acumuladas por línea, aplican override de método solo con permiso/rol, reponen stock
    únicamente con `StockManager::recordReturn` (movimiento positivo `return` con referencia a la
    nota y almacén de la venta) y restan los reembolsos en efectivo del esperado de la sesión de
    caja vinculada. `POST /api/pos/sync/returns` es idempotente por UUID y el POS encola las
    devoluciones en `return_outbox` junto con ventas/caja por secuencia.
24. Los descuentos por línea y la propina los procesa `SaleSyncService` con `PosDiscountPolicy`:
    el descuento se aplica sobre `quantity * unit_price` antes de impuestos y exige cajero
    identificado; cajero está limitado por `POS_CASHIER_DISCOUNT_LIMIT_PERCENT` (default 10%) y
    dueño/admin no tienen límite. La propina se guarda separada (`sales.tip_amount`), los pagos se
    comparan contra `total + tip_amount`, no entra en notas de crédito y sí en pagos/efectivo de
    caja. `pricing.ts` y PHP deben mantener la misma fórmula; el POS recibe el límite en
    `pair`/`me` (`discounts.cashier_limit_percent`).
25. Los cajeros del POS son membresías (`Syncable`, recurso `cashiers`) con rol que puede operar POS
    (`owner`/`admin`/`cashier`). El PIN POS de 4 dígitos se guarda con sal aleatoria y hash SHA-256
    (`salt:pin`), se sincroniza como hash/sal en el pull y se verifica offline en la terminal; nunca
    se guarda ni transmite en claro y es solo bloqueo operativo local. Las ventas y eventos de caja
    validan `cashier_uuid` con `PosCashierResolver` (mismo tenant y rol habilitado) y guardan FK
    nullable + snapshot de UUID/nombre; las cajas distinguen cajero de apertura y cierre.
26. El POS mantiene la operación offline con un vaciado único de cola ordenado por secuencia
    (`sales`/`cash_events`/`return_outbox`), reintentos en segundo plano con backoff 5-60 s, rango
    de folios pre-reclamado al sincronizar (unpair limpia `numbering_state`) y recibos/rechazos
    locales visibles en la cola. Las fallas después de encolar muestran la venta/devolución como
    pendiente para no duplicarla; el service worker precachea shell/assets de Vite, no se activa
    solo ante actualizaciones y el almacenamiento persistente se solicita sin bloquear la operación
    si el navegador lo deniega. Mantener `tsc`, build y el spec manual del POS en verde al tocar
    esta capa (no hay Vitest).
27. Los reportes viven en `ReportService` y `/app/reports` bajo `reports.view` (dueño/admin); son
    de solo lectura y respetan tenant, sucursal y rango de fechas en zona horaria del tenant. La
    utilidad usa el snapshot `sale_items.unit_cost` (copiado de `products.cost` al sincronizar la
    venta) y el costo de devoluciones se calcula con la cantidad devuelta por el costo de la línea
    original; las propinas nunca forman parte de ventas netas ni utilidad. Inventario valorizado
    usa stock actual × costo y rotación = costo neto vendido / valor actual (aproximación sin
    snapshots históricos); compras agrupa por proveedor y calcula pagado/saldo reales con
    `purchase_payments` (solo compras recibidas; el saldo no puede ser negativo). Los pagos se
    registran únicamente mediante `PurchasePaymentManager` desde el detalle de la compra recibida
    (`purchasing.manage`), validando monto positivo y saldo bajo `lockForUpdate`; son filas de
    auditoría inmutables. `ReportCsvExporter` sirve CSV UTF-8 con BOM y `ReportSpreadsheetExporter`
    Excel compatible `.xls` (SpreadsheetML 2003) por sección (`GET
    /app/reports/export/{section}/{format?}`, mismos filtros/permiso), incluidas
    `purchase_payments`, neutralizando fórmulas en texto. Los reportes programados viven en
    `ReportSchedule`/`ReportScheduleRun` (tenant, múltiples por tienda) y `/app/reports/schedule`
    bajo `reports.view`; `ReportScheduleService` reutiliza `ReportService`/exportadores, resuelve
    dueños dinámicamente y encola `ScheduledReportMail` con CSV por sección y/o Excel multihoja.
    Los periodos automáticos son día/semana (lunes a domingo)/mes anteriores en la zona horaria
    del tenant y el comando `reports:send-scheduled` (cada minuto, `withoutOverlapping`) es
    idempotente por `(tenant_id, report_schedule_id, period_key)` y omite tiendas inactivas; las
    pruebas usan `period_key` nulo. Si se agregan campos de costo, descuentos, pagos o secciones
    nuevas, actualizar `ReportService`, ambos exportadores, `ReportScheduleService::SECTION_LABELS`,
    la página de reportes, `TenantReportsTest`, `TenantAdvancedReportsTest`, `PurchasePaymentTest`,
    `ReportScheduleTest` y estos invariantes.
28. El chat de soporte vive en `SupportConversation`/`SupportMessage`/`SupportAttachment` (tenant) y
    `SupportConversationRead` (último mensaje leído por usuario); todas las mutaciones pasan por
    `SupportManager`. Los mensajes son inmutables con snapshots de remitente; los adjuntos quedan en
    disco privado `support/{tenant}/{conversation}` y solo se descargan vía
    `SupportAttachmentController` (miembro del tenant con `support.view` o platform admin). La IA
    es solo primera línea: `SupportAiResponder`/`GenerateSupportAiReply` usan
    `SUPPORT_AI_ENABLED` + `SUPPORT_AI_API_KEY` (compatible OpenAI) y la guía
    `resources/support/ai-guide.md`; si no hay key, falla, el modelo pide humano o hay palabras de
    escalamiento, se crea un mensaje de traspaso, se pasa a `open`, se desactiva `ai_enabled` y se
    autoasigna al admin con menos conversaciones activas. Un humano que responde desactiva la IA
    hasta que un admin la reactive. Los canales `support.conversation.{id}` (presencia),
    `support.tenant.{tenantId}` y `support.platform` (privados) se autorizan en
    `routes/channels.php` con aislamiento por tenant y `is_platform_admin`; `config/filament.php`
    configura Echo para `/admin/soporte`. Añadir notificaciones por correo del chat queda para
    después; actualizar `SupportChatTest`, `SupportInboxTest` y estos invariantes al cambiarlo.
29. La facturación de suscripciones vive en `SubscriptionManager` (`startTrial`, `extendTrial`,
    `activate`, `suspend`, `attachProviderDetails`, `activateFromProvider`, `renewFromProvider`,
    `markPastDue`, `markCancelAtPeriodEnd`, `markCanceled` y `processScheduledBilling`); ningún
    controlador muta estados de suscripción/tienda a mano. Los paquetes (`plans`, etiqueta
    **paquetes** en `/admin/plans`) llevan precio mensual con **IVA incluido**, `stripe_price_id`,
    límites numéricos (`max_employees`, `max_pos_devices`, `max_warehouses`, `max_branches`,
    `max_products`, `max_suppliers`; `null` = ilimitado, `0` = bloqueado) y `features` JSON
    (`supplier_documents`, `advanced_reports`, `scheduled_reports`, `support_chat`, `multi_store`,
    `locations`; `null` legado = solo `Plan::LEGACY_FEATURES` originales, `[]` = ninguna). Los
    límites se aplican al crear (empleados sin contar al dueño, terminales POS, sucursales/almacenes,
    productos, proveedores, productos nuevos por CSV y creación desde factura) con
    `PlanAccess::ensureWithinLimit` y `PlanLimitException` (422 JSON o flash de error); bajar de
    límite nunca borra datos existentes, solo bloquea altas nuevas. `tenants.limit_overrides` guarda
    overrides por tienda (`value` int|null, `reason`, `updated_by_id/name`, `updated_at`) y
    `PlanAccess` resuelve override > plan en `limit`, `ensureWithinLimit` y `usageSummary`; quitar
    el override vuelve al plan. Las funciones se aplican en rutas con middleware
    `tenant.feature:<feature>` (403; platform admin exento) y se reflejan en props compartidos
    `tenantFeatures`/`useTenantFeatures()` y `advancedEnabled`; no confiar solo en ocultar UI.
    `/dashboard` solo se permite a platform admins o dueños de una tienda con `multi_store` (los
    demás son redirigidos a `/app` o `/app/suscripcion`); `/app/suscripcion` es solo dueño.
    `BillingManager` selecciona `StripeGateway` o `MercadoPagoGateway` según `BILLING_GATEWAY`
    (default `manual` con activación manual en `/admin/tenants`). Checkout, portal y cancelación son
    solo para dueño o platform admin (`TenantPolicy::manageBilling`) desde `/app/suscripcion`
    (manual también permite cancelar al final del periodo) y `/dashboard` (`BillingController`). Los webhooks
    `/webhooks/billing/{provider}` son públicos sin CSRF pero exigen firma válida, se guardan una
    sola vez por `(provider, event_id)` en `billing_webhook_events` y procesan con
    `ProcessBillingWebhook`; nunca se confía en IDs de tenant sin verificar/relacionar el payload.
    Stripe API 2026+ expone el periodo en `items.data[].current_period_*` y la suscripción de un
    invoice en `parent.subscription_details.subscription`; `StripeGateway` soporta ambas formas
    (nueva y campos raíz legados). `BILLING_CA_BUNDLE` es opcional para cURL/Guzzle en Windows.
    `MercadoPagoGateway` exige `back_url` HTTPS: acepta `MERCADOPAGO_BACK_URL` para usar el túnel
    local y, si la API no devuelve `sandbox_init_point`, cae a `init_point`. Las suscripciones
    MercadoPago no tienen credenciales de prueba propias: para probar en sandbox se usa una cuenta
    vendedora de prueba con su app y credenciales de producción, más una cuenta compradora de prueba
    y el webhook configurado en esa app.
    Prueba vencida o pago fallido pasa a `past_due` con `grace_ends_at = vencimiento + 5 días`;
    `billing:process-subscriptions` (cada 10 minutos) suspende al expirar la gracia o al terminar
    un periodo con `cancel_at_period_end`, y un pago/reactivación limpia la gracia. Los correos
    salen por `BillingNotifier` (`SubscriptionActivatedMail`, `PaymentReceivedMail`,
    `PaymentFailedMail`, `SubscriptionCanceledMail`, `TenantSuspendedMail`, `TrialEndingSoonMail`,
    `TrialExtendedMail`, `TenantWelcomeMail`). CFDI/PAC queda para un sistema fiscal separado.
    Mantener `PlanLimitsTest`, `BillingCheckoutTest`, `BillingWebhookTest`, `BillingLifecycleTest`,
    `BillingMailTest` y `PlanManagementTest` en verde; los tests de proveedores usan `Http::fake` y
    nunca credenciales reales.

---

## 7. Decisiones abiertas

- **Sucursales:** el esquema y la gestión mínima ya existen; falta decidir si se profundiza en
  eliminación, horarios, direcciones y cajas por sucursal.
- **Variantes:** se dejaron fuera en v1; decidir cuándo agregar talla/color.
- **Catálogo maestro:** se acordó “productos por tienda + maestro compartido opcional”; falta
  construir el maestro y el importador.
- **Tickets y facturas de proveedor:** el caso real son tickets no fiscales (preventas, notas,
  órdenes de venta) que se suben como foto/PDF y se leen con Tesseract local en Docker. Se
  validaron 4 formatos reales (LALA, LEGIL, DIZORY, Pedigree) con preprocesamiento de imagen
  (recorte/tinta azul), parser multiformato, coincidencia de proveedor por nombre y revisión
  editable; XML CFDI 4.0/3.3 y QR opcional siguen soportados. Los drivers nube/IA están
  implementados pero deshabilitados por defecto: falta decidir si se contrata un proveedor para
  fotos muy difíciles; la descarga automática de XML desde el QR queda descartada por seguridad
  (SSRF). Otros formatos de ticket pueden requerir nuevas reglas en `SupplierTicketTextParser`.
- **Cobros:** Stripe y MercadoPago implementados y seleccionables globalmente con
  `BILLING_GATEWAY` (no por tienda); default `manual`. Planes mensuales por ahora (anual después),
  precios capturados con **IVA incluido**; el cobro automático solo para dueño (platform admin puede
  dar soporte). Faltan credenciales reales/sandbox y precios definitivos.
- **Cobros con tarjeta en POS:** se cuenta con terminal física **Clip** y se quiere habilitar
  **Tap to Pay en Android/iPhone**. Falta definir integración/API, credenciales, cuentas por tienda
  y comisiones, flujo de autorización/captura, propina, cancelaciones, devoluciones reales,
  conciliación offline/online y pruebas con hardware/dispositivos reales.
- **POS offline:** backend de sincronización 2A-2C, PWA `/pos` (3B/3C), backoffice de ventas (3A),
  caja por terminal con backoffice/sync (3D), caja offline en el POS (4A), roles/equipo del
  backoffice (3E), cajero/PIN con atribución (4B), devoluciones/notas de crédito (3F),
  descuentos/propina (3G), endurecimiento offline (4C), reportes básicos/avanzados/programados con
  CSV/Excel (5A/5B), pagos a proveedores y movimientos manuales de efectivo listos; faltan
  cancelaciones, definir hardware (PC/tablet) e impresión silenciosa/bloqueo kiosco del
  sistema operativo.
- **Dominio/sesión:** subdominio en producción y `SESSION_DOMAIN` para compartir sesión; en local
  (`localhost`/`127.0.0.1`) la cookie queda host-only y el puente firmado `/auth/handoff/{user}`
  inicia sesión en el subdominio; también cubre dominios propios de tienda.
- **Fiscalidad:** operación de tiendas y proveedores en México (MXN, `America/Mexico_City`, RFC de
  proveedor); CFDI/PAC de las suscripciones de TiendaLEVA queda diferido para un sistema de
  facturación fiscal separado que podrá integrarse después.

---

## 8. Últimos hitos de código

| Commit | Contenido |
|---|---|
| `dcef509` | Registro con tienda, trial y dueño; MariaDB local. |
| `417c8dc` | Planes, suscripciones, activación manual y `RegisterRequest`. |
| `66a1621` | Correos transaccionales y configuración inicial. |
| `eb3e725` | Workspace `/app` y sucursales/almacenes iniciales. |
| `0014d99` | Catálogo de productos, impuestos y stock inicial. |
| `719285d` | Tests/CI forzados a SQLite. |
| `3437ae9` | Inventario con ajustes, transferencias y stock bajo. |
| `36256ec` | Gestión de sucursales y almacenes. |
| `f0fbb22` | Eliminación de testsuite Unit vacía que rompía CI. |
| `ef7c090` | Proveedores y compras con recepción a stock. |
| `17451c7` | Entorno Docker de desarrollo y documentación. |
| `cc046f2` | Edición de compras en borrador, deduplicación y filtros por fecha. |
| `78b2cd1` | Bloqueo de borrado de productos con historial de stock. |
| `3b66389` | Chat de soporte en tiempo real en `/app/support` y bandeja `/admin/soporte`. |
| `31bd7e2` | Correcciones E2E de auth, ventas y notas de crédito. |
| `0a3403e` | Cobro automático con Stripe/MercadoPago y paquetes con límites/funciones, gracia y webhooks. |
| `bef45b3` | Lectura de tickets de proveedor con OCR, parser multiformato, Docker compartido y pruebas reales. |

---

## 9. Próximo paso recomendado

0. Tanda multi-tienda: panel central con métricas en `/dashboard`, crear la segunda tienda desde
   `/admin` enlazada al dueño y acción «Cambiar paquete» (sin precios inventados); la matriz de
   funciones, `limit_overrides` y el gating ya están listos.
1. Configurar credenciales reales/sandbox de Stripe y MercadoPago, validar webhooks y precios
   definitivos de los paquetes en producción.
2. Validación en hardware real/impresión silenciosa del POS y endurecimiento de producción
   (backups, monitoreo, 2FA, despliegue y beta).
3. Agregar más formatos de ticket de proveedor si aparecen (usar fotos reales en Docker y ampliar
   `SupplierTicketTextParser`); configuración avanzada de tienda, dashboard de plataforma con
   métricas reales e impersonation de soporte con auditoría.
4. Integrar facturación fiscal CFDI/PAC mediante un sistema separado cuando se decida.

> Al completar una tarea, cambiar `[ ]` por `[x]` en este archivo y añadir una nota breve si hay
> una limitación. Mantener las fases y los invariantes actualizados cuando cambie el diseño.
