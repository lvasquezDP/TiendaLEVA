# Contrato de sincronización POS — v1

> Estado: **Tanda 2A implementada** (UUIDs, tombstones, emparejamiento y autenticación de
> terminales). Los endpoints de `pull`/`push` descritos en la sección 5 son el contrato objetivo
> para las Tandas 2B y 2C; todavía no están implementados.

## 1. Principios

- El POS offline es una PWA independiente servida en `/pos` sobre el subdominio de la tienda.
- Los datos que viajan entre servidor y terminal usan **UUID**, nunca los IDs numéricos internos.
- El servidor es la autoridad para precios, impuestos, stock y numeración de tickets; el POS
  offline recalcula totales localmente y el servidor los valida al recibir la venta.
- Toda entidad sincronizable es tenant-owned (`tenant_id`) y está aislada por `BelongsToTenant`.
- Los movimientos de stock son append-only y solo se crean en el servidor mediante `StockManager`.

## 2. Tenancy y API

- Base de API: `/api/pos`.
- El tenant se resuelve por subdominio/dominio de la tienda (global `ResolveTenant`). En local y
  testing también se acepta la cabecera `X-Tenant` con el slug de la tienda.
- Las rutas usan el prefijo de versión en el payload (`api_version: "1"`); los cambios
  incompatibles futuros implicarán `/api/v2` o una bandera de versión explícita.
- Las respuestas son JSON y las fechas se serializan en ISO 8601 UTC.

## 3. Emparejamiento y autenticación de terminales

### 3.1 Alta de terminal en el backoffice

1. Un miembro del tenant abre `/app/pos-devices`.
2. Crea una terminal con nombre, sucursal y almacén (el almacén debe pertenecer a la sucursal y
   ambos al tenant activo).
3. El servidor genera un **código de emparejamiento** de 8 caracteres alfanuméricos en mayúsculas,
   de un solo uso, con vigencia configurable (`POS_PAIRING_CODE_TTL_MINUTES`, 15 minutos por
   defecto). El código solo se muestra una vez en pantalla.
4. En base de datos se guardan hashes HMAC-SHA256 (`app.key`) del código y del token; nunca el
   valor en claro. El código y el token se invalidan al regenerar el código o revocar la terminal.

Estados de la terminal:

- `pending`: existe código de emparejamiento vigente, aún sin token.
- `paired`: tiene token activo y `paired_at`.
- `revoked`: fue revocada, sin token; puede reemparejarse generando un código nuevo.

### 3.2 `POST /api/pos/pair` (público con tenant resuelto, throttle 10/min)

Request:

```json
{ "code": "ABCD2345" }
```

Respuesta `201`:

```json
{
  "api_version": "1",
  "token_type": "Bearer",
  "token": "<token en claro, solo se devuelve aquí>",
  "device": {
    "uuid": "550e8400-e29b-41d4-a716-446655440000",
    "name": "Caja 1",
    "paired_at": "2026-12-17T10:00:00+00:00",
    "last_seen_at": "2026-12-17T10:00:00+00:00",
    "branch": { "uuid": "…", "name": "Sucursal principal" },
    "warehouse": { "uuid": "…", "name": "Almacén principal" },
    "tenant": { "slug": "demo", "name": "Tienda Demo", "currency": "MXN", "timezone": "America/Mexico_City" }
  },
  "server_time": "2026-12-17T10:00:00+00:00"
}
```

Errores: `422` si el código es inválido, ya se usó, expiró o la terminal fue revocada; `404` si
no hay tenant resuelto.

### 3.3 `GET /api/pos/me` (requiere `Authorization: Bearer <token>`)

Respuesta `200`:

```json
{
  "api_version": "1",
  "device": { "...": "mismo formato que en pair" },
  "server_time": "2026-12-17T10:00:00+00:00"
}
```

- El middleware `pos.device` busca el hash del token dentro del tenant activo, exige `paired_at`
  no nulo y `revoked_at` nulo, actualiza `last_seen_at` y expone la terminal en
  `PosDeviceContext` / `$request->attributes['pos_device']`.
- Errores: `401` si falta el token o es inválido/revocado o pertenece a otra tienda.
- La PWA guarda el token en almacenamiento local; no debe incluirlo en logs ni en URLs.

## 4. Identidad y cursores (implementado en Tanda 2A)

### 4.1 UUID

Las siguientes tablas tienen columna `uuid` (UUID v4, único por `tenant_id`, índice
`<tabla>_tenant_uuid_unique`) generada automáticamente por el trait
`App\Models\Concerns\Syncable`:

- `branches`
- `warehouses`
- `categories`
- `taxes`
- `products`
- `stocks`
- `stock_movements`

Las terminales POS (`pos_devices`) también tienen `uuid` y se exponen por ese identificador.
La migración de metadatos rellena UUIDs de registros existentes.

### 4.2 Cursor y actualizaciones

- Cada tabla sincronizable tiene índice compuesto `(tenant_id, updated_at)`.
- El cursor de sincronización es `updated_at` en UTC; para desempatar registros con el mismo
  timestamp los endpoints de pull usarán `(updated_at, id)` de forma opaca en el cursor devuelto
  al cliente.
- Los cambios de stock actualizan `updated_at` porque `StockManager` usa `update`/`increment`
  de Eloquent; los cambios de catálogo también.
- Las desactivaciones (`is_active = false`) viajan como actualizaciones normales de la entidad.

### 4.3 Tombstones

Los borrados físicos de entidades `Syncable` registran una fila en `sync_tombstones`:

- `tenant_id`
- `resource` (por ejemplo `products`, `categories`, `taxes`, `stocks`)
- `entity_uuid`
- `deleted_at`

`Syncable` captura el evento `deleted` mediante `updateOrCreate` por
`(tenant_id, resource, entity_uuid)`. En un borrado en cascada (por ejemplo la fila de stock al
eliminar un producto sin movimientos), el tombstone del producto es la fuente de verdad para que
el POS elimine el producto y su stock asociado. Los movimientos de stock son append-only.

## 5. Contrato objetivo de `pull` y `push` (Tandas 2B y 2C)

> Aún no implementado. Esta sección fija el formato que consumirán los endpoints de las
> siguientes tandas.

### 5.1 `GET /api/pos/sync/pull` — catálogo y stock

Parámetros propuestos:

- `cursor` opcional: cursor opaco devuelto por la llamada anterior; si se omite, hace snapshot
  completo.
- `resources` opcional: lista separada por comas (`products,categories,taxes,branches,warehouses,stocks`).
  Por defecto todas las necesarias para operar el POS.

Respuesta propuesta:

```json
{
  "api_version": "1",
  "cursor": "opaque-cursor",
  "has_more": false,
  "server_time": "2026-12-17T10:05:00+00:00",
  "changes": {
    "products": [{ "uuid": "…", "name": "…", "sku": "…", "barcode": "…", "price": "150.00", "cost": "100.00", "tax_uuid": "…", "category_uuid": "…", "unit": "unit", "track_stock": true, "is_active": true, "updated_at": "…" }],
    "categories": [],
    "taxes": [],
    "branches": [],
    "warehouses": [],
    "stocks": [{ "uuid": "…", "product_uuid": "…", "warehouse_uuid": "…", "quantity": "10.000", "min_quantity": "2.000", "updated_at": "…" }]
  },
  "deleted": [
    { "resource": "products", "uuid": "…", "deleted_at": "…" }
  ]
}
```

Reglas:

- El POS aplica los cambios dentro de una transacción local (IndexedDB) y avanza su cursor solo
  cuando `has_more` es `false`.
- Los precios, costos, impuestos y cantidades se envían como string decimal para evitar errores
  de punto flotante; el POS conserva la precisión acordada (precio/costo 2 decimales, cantidad 3).
- Los recursos se consultan siempre con el `tenant_id` de la terminal autenticada. La respuesta
  no mezcla datos de otras tiendas.

### 5.2 `POST /api/pos/sync/push` — ventas y movimientos (Tanda 2C)

- Cada venta lleva `uuid` generada en el cliente, sucursal/almacén (de la terminal), líneas con
  `product_uuid`, cantidades, precios/impuestos snapshot, pagos y `created_at` local.
- Idempotencia: si llega un `uuid` ya procesado, el servidor responde con el resultado previo y
  no duplica venta, pagos, movimientos de stock ni tickets.
- El servidor recalcula totales y valida stock; las diferencias se marcan para revisión o se
  resuelven según la política de sobreventa que se defina en 2C.
- Los movimientos de stock de venta se crean exclusivamente vía `StockManager`, con referencia
  polimórfica a la venta y `uuid` generado/aceptado de forma idempotente.
- La respuesta incluye por venta `status` (`accepted`, `duplicate`, `needs_review`, `rejected`),
  folio asignado, detalles de diferencias y el nuevo `server_time`.

### 5.3 Rangos de numeración por terminal

- Cada terminal tendrá rangos reservados de folios para vender sin conexión; el servidor
  garantizará unicidad por tenant/serie y expondrá los rangos disponibles en el handshake/pull.
- El diseño de series/rangos se cerrará junto con las tablas de ventas en 2C.

## 6. Seguridad y operación

- Los códigos y tokens se almacenan como HMAC-SHA256 con `app.key`; no se guardan en claro.
- El emparejamiento está limitado a 10 intentos por minuto por IP (`throttle:10,1`).
- Revocar una terminal invalida inmediatamente su token; regenerar el código también lo invalida.
- Cada respuesta API expone solo UUIDs y datos del tenant/terminal autenticados, nunca IDs
  internos ni información de otras tiendas.
- Los endpoints `tenant.required` y `pos.device` son obligatorios en toda ruta POS.
