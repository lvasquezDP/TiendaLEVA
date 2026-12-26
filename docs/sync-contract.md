# Contrato de sincronización POS — v1

> Estado: **Tandas 2A-2C, 2D, 3A-3D, 3F, 3G, 4A, 4B, 4C y movimientos manuales de efectivo
> implementadas** (UUIDs, tombstones, emparejamiento/autenticación de terminales,
> `GET /api/pos/sync/pull` incremental —incluidos cajeros/PIN—, `POST /api/pos/sync/push`
> idempotente de ventas con descuentos por línea, propina y stock vía `StockManager`, rangos de
> numeración por terminal con `POST /api/pos/sync/numbering/claim`, sesiones de caja con
> `POST /api/pos/sync/cash-sessions`, movimientos manuales de efectivo con
> `POST /api/pos/sync/cash-movements`, atribución de cajero en ventas/cajas, devoluciones/notas de
> crédito con `POST /api/pos/sync/returns` y endurecimiento offline de la terminal). La PWA POS en
> `/pos` (caja offline, cajero/PIN, devoluciones, descuentos, propina, ajuste a la cuenta con
> teclado tipo calculadora, movimientos manuales, vistas Panel/Vender/Productos/Ventas,
> imágenes de producto en caché local y cola/reintentos offline) y el backoffice de
> ventas/cajas/equipo/devoluciones ya existen.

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
  "numbering": {
    "default_series": "POS",
    "default_range_size": 100,
    "max_range_size": 1000,
    "claim_endpoint": "/api/pos/sync/numbering/claim",
    "ranges": []
  },
  "cash_session": null,
  "discounts": { "cashier_limit_percent": "10.00" },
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
  "numbering": {
    "default_series": "POS",
    "default_range_size": 100,
    "max_range_size": 1000,
    "claim_endpoint": "/api/pos/sync/numbering/claim",
    "ranges": [{ "series": "POS", "start": 1, "end": 100 }]
  },
  "discounts": { "cashier_limit_percent": "10.00" },
  "cash_session": {
    "uuid": "660e8400-e29b-41d4-a716-446655440000",
    "status": "open",
    "status_label": "Abierta",
    "branch_uuid": "…",
    "warehouse_uuid": "…",
    "device_uuid": "…",
    "opening_amount": "500.00",
    "expected_amount": "500.00",
    "counted_amount": null,
    "difference": null,
    "opened_at": "2026-12-21T15:00:00+00:00",
    "closed_at": null,
    "notes": null
  },
  "server_time": "2026-12-17T10:00:00+00:00"
}
```

- `cash_session` es la sesión de caja abierta de la terminal o `null` si no hay ninguna; el POS la
  usa para recuperar la caja tras recargar/emparejar sin perder el fondo inicial.
- `discounts.cashier_limit_percent` es el límite vigente para descuentos por línea cuando el
  cajero tiene rol `cashier`; el POS lo guarda en Dexie (`meta.discounts`) para validar antes de
  enviar. `owner`/`admin` no tienen límite (`100%` efectivo como máximo por línea).

- El middleware `pos.device` busca el hash del token dentro del tenant activo, exige `paired_at`
  no nulo y `revoked_at` nulo, actualiza `last_seen_at` y expone la terminal en
  `PosDeviceContext` / `$request->attributes['pos_device']`.
- Errores: `401` si falta el token o es inválido/revocado o pertenece a otra tienda.
- La PWA guarda el token en almacenamiento local; no debe incluirlo en logs ni en URLs.

## 4. Identidad y cursores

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
- `sales` (el UUID lo genera el cliente para idempotencia)
- `cash_sessions` (el UUID lo genera el cliente y es la clave de idempotencia de apertura/cierre)
- `memberships` (se expone como recurso `cashiers`; UUID generado/backfill y tombstone al eliminar
  la membresía)

Las terminales POS (`pos_devices`) también tienen `uuid` y se exponen por ese identificador.
La migración de metadatos rellena UUIDs de registros existentes.

### 4.2 Cursor y actualizaciones

- Cada tabla sincronizable tiene índice compuesto `(tenant_id, updated_at)`.
- El cursor de sincronización es `updated_at` en UTC; para desempatar registros con el mismo
  timestamp los endpoints de pull usan `(updated_at, id)` de forma opaca en el cursor devuelto al
  cliente. El cursor es un JSON base64url con un estado por recurso y un estado para los
  tombstones.
- Los cambios de stock actualizan `updated_at` porque `StockManager` usa `update`/`increment`
  de Eloquent; los cambios de catálogo también.
- Las desactivaciones (`is_active = false`) viajan como actualizaciones normales de la entidad.
- La paginación usa `POS_SYNC_PAGE_SIZE` (200 registros por recurso/tombstones por defecto). Si un
  recurso o los tombstones tienen más cambios pendientes que el límite, la respuesta marca
  `has_more: true` y devuelve un cursor nuevo para continuar; el cliente debe seguir llamando con
  ese cursor hasta que `has_more` sea `false`.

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

## 5. Endpoints de sincronización

### 5.1 `GET /api/pos/sync/pull` — catálogo y stock (implementado en Tanda 2B)

Requiere `Authorization: Bearer <token>` de una terminal emparejada (`tenant.required` +
`pos.device`). Responde `401` si el token falta, es inválido, está revocado o pertenece a otra
tienda. Desde la Tanda 2026-12-26 el payload de productos incluye `image_thumb_url` e
`image_version` para la caché local de miniaturas (sección 5.8).

Parámetros:

- `cursor` opcional: cursor opaco base64url devuelto por la llamada anterior; si se omite, hace
  snapshot completo de los recursos solicitados. Un cursor malformado responde `422` con error en
  `cursor`.
- `resources` opcional: lista separada por comas (`products,categories,taxes,branches,warehouses,stocks,cashiers`).
  Por defecto todas las necesarias para operar el POS. Un recurso desconocido responde `422` con
  error en `resources`.

Respuesta (sólo incluye en `changes` los recursos solicitados; `deleted` incluye los tombstones de
esos recursos):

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

Campos serializados por recurso (todos usan `uuid` para referencias; los relacionados se exponen
como `*_uuid`):

- `products`: `uuid`, `category_uuid`, `tax_uuid`, `name`, `brand`, `presentation`, `sku`,
  `barcode`, `description`, `unit`, `price`, `cost`, `track_stock`, `is_active`,
  `image_thumb_url`, `image_version`, `updated_at`. `image_thumb_url` es una URL absoluta servida
  por TiendaLEVA (`/api/pos/products/{uuid}/image?v=...`) o `null` si el producto no tiene imagen;
  `is_active` viaja como `false` si el precio es cero aunque la fila esté marcada activa por error.
- `categories`: `uuid`, `name`, `description`, `is_active`, `updated_at`.
- `taxes`: `uuid`, `name`, `rate`, `is_included`, `is_active`, `updated_at`.
- `branches`: `uuid`, `name`, `address`, `phone`, `is_active`, `updated_at`.
- `warehouses`: `uuid`, `branch_uuid`, `name`, `code`, `is_default`, `updated_at`.
- `stocks`: `uuid`, `product_uuid`, `warehouse_uuid`, `quantity`, `min_quantity`, `updated_at`.
- `cashiers`: `uuid`, `name`, `role`, `role_label`, `can_operate_pos`, `pin_salt`, `pin_hash`,
  `updated_at`. `pin_salt`/`pin_hash` son `null` si el miembro no puede operar POS o no tiene PIN.
  El PIN nunca viaja en claro: `pin_hash = sha256(pin_salt + ":" + pin)` (PIN de 4 dígitos), que la
  terminal verifica localmente para bloquear/desbloquear turnos; es un bloqueo operativo local, no
  una frontera de autenticación de la API. Las membresías eliminadas generan tombstone con
  `resource: "cashiers"` para que la terminal borre al cajero.

Reglas:

- El POS aplica los cambios dentro de una transacción local (IndexedDB) y avanza su cursor solo
  cuando `has_more` es `false`. Debe repetir la llamada con el cursor devuelto mientras
  `has_more` sea `true`.
- En cada página, cada recurso devuelve como máximo `POS_SYNC_PAGE_SIZE` registros y los
  tombstones hasta el mismo límite; `has_more` es `true` si cualquiera de ellos quedó con cambios
  pendientes.
- Los precios, costos, tasas y cantidades se envían como string decimal para evitar errores de
  punto flotante; el POS conserva la precisión acordada (precio/costo/tasa 2 decimales, cantidad 3).
- Los recursos se consultan siempre con el `tenant_id` de la terminal autenticada. La respuesta no
  mezcla datos de otras tiendas y los tombstones de otros tenants no se incluyen.
- `server_time` se expone en ISO 8601 UTC; los `updated_at` y `deleted_at` también.

### 5.2 `POST /api/pos/sync/push` — ventas y movimientos (implementado en Tanda 2C)

Requiere `Authorization: Bearer <token>` de una terminal emparejada (`tenant.required` +
`pos.device`). Acepta hasta 200 ventas por lote y responde `200` con un resultado por venta; los
errores estructurales del request (por ejemplo `sales` vacío o un campo con tipo inválido)
responden `422`.

Request:

```json
{
  "sales": [
    {
      "uuid": "550e8400-e29b-41d4-a716-446655440000",
      "series": "POS",
      "number": 1,
      "sold_at": "2026-12-17T10:30:00-06:00",
      "cash_session_uuid": "660e8400-e29b-41d4-a716-446655440000",
      "cashier_uuid": "770e8400-e29b-41d4-a716-446655440000",
      "tip_amount": "20.00",
      "adjustment_amount": "15.00",
      "adjustment_reason": "Cargo por envío",
      "notes": "Venta mostrador",
      "items": [
        {
          "product_uuid": "…",
          "quantity": "2",
          "unit_price": "150.00",
          "discount_type": "percent",
          "discount_value": "10",
          "discount_reason": "Promo mostrador",
          "tax_rate": "16.00",
          "tax_included": false
        }
      ],
      "payments": [
        { "method": "cash", "amount": "348.00", "reference": null }
      ],
      "totals": { "subtotal": "300.00", "tax_total": "48.00", "total": "348.00" }
    }
  ]
}
```

- `uuid` es generado por el cliente y es la clave de idempotencia por tenant.
- `series` y `number` deben caer dentro de un rango de folios reclamado por la terminal
  (sección 5.3) y el folio `(series, number)` es único por tenant. `series` se normaliza a
  mayúsculas.
- `sold_at` es la fecha/hora local de la venta (se acepta `created_at` como alias si no viene
  `sold_at`; si faltan ambos se usa la hora del servidor).
- `cash_session_uuid` es opcional para compatibilidad, pero el POS lo envía siempre con la sesión
  de caja abierta. Si viene, la sesión debe existir, pertenecer a la misma terminal y estar
  abierta; la venta queda vinculada por `cash_session_id` y sus pagos en efectivo suman al
  esperado de la caja. Los eventos de caja deben enviarse en orden: apertura, ventas y cierre.
- `cashier_uuid` es opcional para compatibilidad, pero el POS lo envía siempre con el cajero
  desbloqueado. Si viene, debe ser el UUID de una membresía del tenant cuyo rol pueda operar POS
  (`owner`, `admin` o `cashier`); la venta guarda `cashier_membership_id` (FK nullable), el snapshot
  `cashier_uuid` y `cashier_name`. Un UUID inexistente, de otro tenant o de un rol no habilitado
  rechaza la venta sin guardar nada.
- Descuentos por línea (opcionales): `discount_type` (`percent` o `amount`), `discount_value`
  (>= 0) y `discount_reason` (hasta 120 caracteres). El descuento se calcula sobre
  `quantity * unit_price` antes de impuestos (capado al importe de la línea) y los totales de línea
  se calculan sobre la base neta; `discount_total` es la suma de descuentos. Si hay descuento se
  exige `cashier_uuid`: rol `cashier` solo puede aplicar hasta
  `POS_CASHIER_DISCOUNT_LIMIT_PERCENT` (default 10%) efectivo por línea; `owner`/`admin` no tienen
  límite. Descuento porcentual >100, monto mayor al importe de la línea o límite excedido rechazan la
  venta (`rejected`) sin guardar nada.
- `tip_amount` (opcional, >= 0) es propina y se guarda separada del total de productos. La suma de
  pagos se compara contra `total + tip_amount` (no contra `total`); una diferencia marca
  `payments_mismatch` con el total exigible en `server`. La propina no forma parte de `subtotal` ni
  `total`, no se devuelve en notas de crédito y sí suma en los pagos en efectivo de la caja.
- `adjustment_amount` (opcional, firmado) es el **ajuste a la cuenta** posterior a impuestos y
  separado de descuentos por línea y propina: `total = subtotal + tax_total + adjustment_amount`
  (donde `subtotal + tax_total` ya es la suma de `line_total` con descuentos de línea aplicados).
  El POS lo captura con el teclado tipo calculadora (expresiones `+ - * /` con precedencia estándar,
  redondeadas a 2 decimales) y el servidor lo recalcula/valida. El total nunca puede quedar
  negativo: si `total < 0` la venta se rechaza sin guardar nada. Un ajuste negativo (descuento a la
  cuenta) exige cajero identificado y respeta el límite de descuento del rol `cashier` (porcentaje
  efectivo `|adjustment_amount| / total_de_líneas_antes_del_ajuste` contra
  `POS_CASHIER_DISCOUNT_LIMIT_PERCENT`, vía `PosDiscountPolicy::accountAdjustmentError`); `owner` y
  `admin` no tienen límite. Un ajuste positivo no tiene límite. `adjustment_reason` es opcional
  (máximo 120 caracteres) y solo se guarda cuando el ajuste es distinto de cero. Ventas antiguas en
  cola que omiten `adjustment_amount` valen `0.00`. El ajuste queda en `sales.adjustment_amount` /
  `sales.adjustment_reason`; `totals.total` enviado por el cliente y devuelto por el servidor ya lo
  incluye, por lo que un `totals` sin el ajuste marca `totals_mismatch`. Los pagos se validan contra
  `total + tip_amount`; el efectivo esperado de caja sigue usando los pagos y reembolsos reales, que
  ya reflejan el total ajustado. Los reportes exponen `adjustment_total`, `net_adjustment` y
  `returns_adjustment_total`, y la utilidad bruta del resumen incorpora el ajuste neto; los
  reportes por producto y cajero siguen agrupando líneas/montos cobrados reales (el bruto por
  cajero ya incluye el ajuste porque sale de `sales.total`).
- La sucursal y el almacén de la venta son los de la terminal autenticada (`PosDevice`); no se
  aceptan IDs de sucursal/almacén en el payload.
- Cada línea referencia el producto por `product_uuid` del tenant. `tax_rate` y `tax_included` son
  snapshots del POS; si se omiten se usan el impuesto configurado en el producto.
- El servidor ignora el precio/total declarado para calcular: recalcula `line_subtotal`,
  `line_tax`, `line_total` y los totales de la venta a partir de `quantity`, `unit_price`,
  `tax_rate` y `tax_included` (misma convención que compras: si `tax_included` es true, el precio
  incluye impuesto). Los totales del servidor son los que quedan guardados.
- Los pagos se guardan tal cual (`method`, `amount`, `reference`) y su suma se compara contra el
  total calculado.

Respuesta `200`:

```json
{
  "api_version": "1",
  "server_time": "2026-12-17T10:35:00+00:00",
  "results": [
    {
      "uuid": "550e8400-e29b-41d4-a716-446655440000",
      "status": "accepted",
      "series": "POS",
      "number": 1,
      "folio": "POS-1",
      "sale_status": "accepted",
      "cashier_uuid": "770e8400-e29b-41d4-a716-446655440000",
      "cashier_name": "Cajera Ana",
      "discount_total": "30.00",
      "tip_amount": "20.00",
      "adjustment_amount": "15.00",
      "adjustment_reason": "Cargo por envío",
      "totals": { "subtotal": "270.00", "tax_total": "43.20", "total": "328.20" },
      "review_reasons": [],
      "errors": []
    }
  ]
}
```

Estados por venta:

- `accepted`: venta guardada con `sale_status: "accepted"`, líneas, pagos y movimientos de stock.
- `duplicate`: ya existía una venta con el mismo `uuid` en el tenant; no se duplican venta,
  pagos, folios ni movimientos, y se devuelven los datos guardados (`sale_status` real).
- `needs_review`: la venta se guardó con `sale_status: "needs_review"` usando los totales del
  servidor; `review_reasons` detalla los motivos:
  - `insufficient_stock`: `{type, product_uuid, product_name, requested, available}`. Política
    de sobreventa offline: la venta no se rechaza; el stock se descuenta igual y puede quedar
    negativo para que el inventario refleje la realidad y el backoffice lo revise.
  - `totals_mismatch`: `{type, field, client, server}` por cada campo de `totals` enviado que no
    coincida (tolerancia 0.01).
  - `payments_mismatch`: `{type, client, server}` si la suma de pagos difiere del total calculado.
- `rejected`: la venta no se guarda ni mueve stock; `sale_status` y `totals` son `null` y
  `errors` contiene la lista de motivos. Motivos: folio fuera de un rango asignado a la terminal,
  folio ya usado por otra venta del tenant, producto inexistente en el tenant, sesión de caja
  inexistente/cerrada/de otra terminal, cajero inexistente/de otro tenant/sin permiso POS, o datos
  de línea/pago inválidos.

Stock y referencias:

- Los movimientos se crean únicamente mediante `StockManager::recordSale` (transacción con
  `lockForUpdate` por producto/almacén), con `type: "sale"`, cantidad negativa, `unit_cost` del
  costo del producto, `notes: "Venta SERIE-NUMERO"` y referencia polimórfica a `Sale`.
- Los productos con `track_stock = false` no generan stock ni movimiento; sí se guardan en la
  venta.
- Las ventas se guardan en `sales`, las líneas snapshot en `sale_items` (nombre, SKU,
  `product_uuid`, precio, impuesto, totales y `unit_cost` capturado del costo del producto al
  sincronizar para reportes de utilidad) y los pagos en `sale_payments`.
- Si la terminal reintenta un lote, las ventas ya aceptadas vuelven como `duplicate` y las
  rechazadas pueden reenviarse corregidas con el mismo `uuid` (no se persistieron).

### 5.3 Rangos de numeración por terminal (implementado en Tanda 2C)

`POST /api/pos/sync/numbering/claim` (requiere Bearer token de terminal)

Request opcional:

```json
{ "series": "POS", "size": 100 }
```

- `series`: 1-10 caracteres `[A-Z0-9-]` (se normaliza a mayúsculas). Default
  `POS_NUMBERING_SERIES` (`POS`).
- `size`: entero positivo. Default `POS_NUMBERING_RANGE_SIZE` (`100`), máximo
  `POS_NUMBERING_MAX_RANGE_SIZE` (`1000`).

Respuesta `201`:

```json
{
  "api_version": "1",
  "device_uuid": "…",
  "series": "POS",
  "start": 1,
  "end": 100,
  "size": 100,
  "server_time": "2026-12-17T10:00:00+00:00"
}
```

Reglas:

- Los rangos de una misma serie son **disjuntos por tenant y terminal**: el servidor lleva
  `pos_number_sequences` por `(tenant_id, series)` y crea un rango consecutivo en
  `pos_number_ranges` ligado a la terminal, por lo que dos terminales nunca reciben folios
  solapados.
- La terminal usa los números de su rango para vender sin conexión y los envía en cada venta
  (`series`, `number`). El push rechaza folios fuera de sus rangos o ya usados por otra venta.
- `GET /api/pos/me` y `POST /api/pos/pair` incluyen la configuración de numeración y los últimos 20
  rangos de la terminal en el objeto `numbering` del handshake.

### 5.4 `POST /api/pos/sync/cash-sessions` — apertura y cierre de caja (implementado en Tanda 3D)

Requiere `Authorization: Bearer <token>` de una terminal emparejada (`tenant.required` +
`pos.device`). Acepta hasta 200 eventos por lote y responde `200` con un resultado por evento;
errores estructurales del request responden `422`.

Request:

```json
{
  "events": [
    {
      "uuid": "660e8400-e29b-41d4-a716-446655440000",
      "type": "opened",
      "opened_at": "2026-12-21T09:00:00-06:00",
      "opening_amount": "500.00",
      "cashier_uuid": "770e8400-e29b-41d4-a716-446655440000"
    },
    {
      "uuid": "660e8400-e29b-41d4-a716-446655440000",
      "type": "closed",
      "closed_at": "2026-12-21T18:00:00-06:00",
      "counted_amount": "620.00",
      "cashier_uuid": "880e8400-e29b-41d4-a716-446655440000",
      "notes": "Faltó cambio"
    }
  ]
}
```

Respuesta `200`:

```json
{
  "api_version": "1",
  "server_time": "2026-12-21T18:01:00+00:00",
  "results": [
    {
      "uuid": "660e8400-e29b-41d4-a716-446655440000",
      "type": "closed",
      "status": "accepted",
      "session": {
        "uuid": "660e8400-e29b-41d4-a716-446655440000",
        "status": "closed",
        "status_label": "Cerrada",
        "branch_uuid": "…",
        "warehouse_uuid": "…",
        "device_uuid": "…",
        "opening_amount": "500.00",
        "expected_amount": "600.00",
        "counted_amount": "620.00",
        "difference": "20.00",
        "opened_at": "2026-12-21T15:00:00+00:00",
        "closed_at": "2026-12-22T00:00:00+00:00",
        "opened_by": { "uuid": "770e8400-e29b-41d4-a716-446655440000", "name": "Cajera Ana" },
        "closed_by": { "uuid": "880e8400-e29b-41d4-a716-446655440000", "name": "Cajero Beto" },
        "notes": "Faltó cambio"
      },
      "errors": []
    }
  ]
}
```

Reglas:

- `uuid` identifica la sesión de caja (generado por el POS) y es la clave de idempotencia. La
  sesión pertenece siempre a la sucursal, almacén y terminal autenticadas.
- `type: "opened"`: crea la sesión `open` con `opening_amount` (>= 0) y `opened_at` opcional. Solo
  puede existir una sesión `open` por terminal; un segundo intento abierto responde `rejected`
  con `errors`. Repetir el mismo `opened` responde `duplicate` con la sesión existente.
- `type: "closed"`: solo aplica a una sesión de la terminal autenticada. Calcula
  `expected_amount = opening_amount + suma de pagos en efectivo de ventas vinculadas a la sesión -
  reembolsos en efectivo de notas de crédito vinculadas a la misma sesión + efecto neto de
  movimientos manuales de efectivo` (sección 5.7), guarda `counted_amount` (>= 0),
  `difference = counted_amount - expected_amount`, `closed_at`, `notes` opcional y marca
  `closed`. Repetir el mismo `closed` responde `duplicate`; una sesión cerrada ya no acepta
  ventas, devoluciones ni movimientos manuales nuevos vinculados.
- `cashier_uuid` es opcional en ambos eventos (el POS lo envía): se valida como membresía del
  tenant con rol habilitado para POS y se guarda snapshot de apertura (`opened_by_uuid/name`, FK
  `opened_by_membership_id`) y cierre (`closed_by_uuid/name`, FK `closed_by_membership_id`). Un
  cajero inválido rechaza el evento sin cambios; puede ser distinto al de apertura (cambio de
  turno). La respuesta `session` incluye `opened_by` y `closed_by` (`{uuid, name}` o `null`).
- El estado por evento es `accepted`, `duplicate` o `rejected`; en `rejected`, `session` es `null`
  y `errors` explica el motivo (sin guardar cambios).
- `GET /api/pos/me` y `POST /api/pos/pair` devuelven `cash_session` con la sesión abierta actual o
  `null`.
- El POS encola apertura/cierre en `cash_events` (Dexie) y los mezcla con las ventas del `outbox`
  por una secuencia local para enviar apertura -> ventas -> cierre. Al recargar o reemparejar,
  adopta la sesión abierta que devuelve `GET /api/pos/me`/`POST /api/pos/pair` si no tiene estado
  local; el cierre pendiente se reintenta al reconectar o al pulsar Sincronizar.
- Los movimientos manuales de efectivo (retiros, depósitos y ajustes) usan el endpoint dedicado
  `POST /api/pos/sync/cash-movements` (sección 5.7) y su efecto neto se suma al `expected_amount`
  de la sesión; no cambian el contrato de apertura/cierre.
- El backoffice expone `/app/cash-sessions` (`CashSessionController`) con filtros por estado,
  terminal y fechas, y detalle con esperado/contado/diferencia, ventas vinculadas y movimientos
  manuales (tipo, monto, efecto, motivo, cajero y fecha). Las sesiones se aíslan por tenant; un
  miembro de otra tienda obtiene `404`.

### 5.5 `POST /api/pos/sync/returns` — devoluciones y notas de crédito (implementado en Tanda 3F)

Requiere `Authorization: Bearer <token>` de una terminal emparejada (`tenant.required` +
`pos.device`). Acepta hasta 200 devoluciones por lote y responde `200` con un resultado por
devolución; los errores estructurales del request responden `422`.

Request:

```json
{
  "returns": [
    {
      "uuid": "990e8400-e29b-41d4-a716-446655440000",
      "sale_uuid": "550e8400-e29b-41d4-a716-446655440000",
      "cash_session_uuid": "660e8400-e29b-41d4-a716-446655440000",
      "cashier_uuid": "770e8400-e29b-41d4-a716-446655440000",
      "refund_method": "cash",
      "returned_at": "2026-12-21T12:00:00-06:00",
      "notes": "Producto dañado",
      "items": [
        { "product_uuid": "…", "quantity": "1" }
      ]
    }
  ]
}
```

Respuesta `200`:

```json
{
  "api_version": "1",
  "server_time": "2026-12-21T18:01:00+00:00",
  "results": [
    {
      "uuid": "990e8400-e29b-41d4-a716-446655440000",
      "status": "accepted",
      "credit_note": {
        "uuid": "990e8400-e29b-41d4-a716-446655440000",
        "series": "NC",
        "number": 1,
        "folio": "NC-1",
        "source": "pos",
        "refund_method": "cash",
        "refund_amount": "116.00",
        "adjustment_amount": "0.00",
        "subtotal": "100.00",
        "tax_total": "16.00",
        "total": "116.00",
        "returned_at": "2026-12-21T18:00:00+00:00",
        "notes": "Producto dañado",
        "cashier_uuid": "770e8400-e29b-41d4-a716-446655440000",
        "cashier_name": "Cajera Ana",
        "items": [
          {
            "product_uuid": "…",
            "product_name": "…",
            "sku": "…",
            "quantity": "1.000",
            "unit_price": "100.00",
            "tax_rate": "16.00",
            "tax_included": false,
            "line_subtotal": "100.00",
            "line_tax": "16.00",
            "line_total": "116.00"
          }
        ]
      },
      "errors": []
    }
  ]
}
```

Reglas:

- `uuid` lo genera el POS y es la clave de idempotencia por tenant; repetir la devolución
  responde `duplicate` con la nota guardada sin volver a mover stock ni crear otra nota.
- `sale_uuid` referencia una venta del tenant; `items` indica `product_uuid` + `quantity` a
  devolver. El servidor recalcula importes desde los snapshots de `sale_items` (misma fórmula de
  impuesto incluido/excluido que ventas) aplicando el descuento de línea de forma proporcional a la
  cantidad devuelta y **sin** incluir la propina; **nunca** confía en totales del cliente. No se
  puede devolver más cantidad de la vendida menos devoluciones previas (acumulado entre notas); si
  se excede responde `rejected`. Cada línea de la nota guarda `discount_amount` como snapshot.
- **Ajuste a la cuenta en devoluciones (criterio proporcional):** si la venta tiene
  `adjustment_amount` distinto de cero, cada devolución incluye su parte proporcional al total de
  líneas devueltas sobre el total de líneas originales de la venta. La nota guarda
  `adjustment_amount` (con signo) y `total`/`refund_amount = líneas devueltas + adjustment_amount`;
  la devolución que completa la venta recibe el remanente por redondeo, de modo que la suma de
  `refund_amount` de todas las notas de una venta completamente devuelta cuadra exactamente con
  `sales.total`. `subtotal` y `tax_total` de la nota siguen siendo los de las líneas devueltas
  (sin ajuste). Los reembolsos en efectivo restan `refund_amount` (incluido el ajuste prorrateado)
  del esperado de la caja; el POS replica la misma fórmula en `returns.ts`/`ReturnModal` y el
  criterio está cubierto en `SaleAdjustmentTest`.
- `refund_method` es `cash`, `card` o `transfer`. Con rol `cashier` debe existir entre los métodos
  de pago de la venta original; solo `owner`/`admin` pueden reembolsar con un método distinto
  (override). En backoffice el permiso equivalente es `returns.refund_override`.
- `cashier_uuid` es obligatorio y se valida con `PosCashierResolver` (membresía del tenant con rol
  habilitado para POS); se guarda FK nullable + snapshot de UUID/nombre. `cash_session_uuid` es
  opcional: si viene debe ser una sesión abierta de la misma terminal; si el reembolso es en
  efectivo, su monto se resta del `expected_amount` de esa sesión.
- La nota usa folio consecutivo por tenant con serie `POS_RETURN_SERIES` (default `NC`), guarda
  snapshots de líneas en `credit_note_items`, `source: "pos"`, notas y auditoría (`created_by` es
  el usuario del cajero). El stock devuelto se repone en el almacén de la venta original
  únicamente mediante `StockManager::recordReturn`, que crea movimientos positivos `type: "return"`
  con referencia polimórfica a `CreditNote`.
- `status`: `accepted`, `duplicate` o `rejected`; en `rejected`, `credit_note` es `null` y `errors`
  explica los motivos (venta/producto inexistente o ajeno, cantidad excedida, cajero inválido,
  método de reembolso no permitido o sesión de caja inválida).
- El POS encola las devoluciones en `return_outbox` (Dexie) y las mezcla por secuencia con ventas y
  eventos de caja; las notas locales se guardan en `credit_notes` (estado `pending`/`accepted`/
  `rejected`) para calcular cantidades ya devueltas y el efectivo esperado de la caja. El backoffice
  expone `/app/credit-notes` y el formulario de devolución en `/app/sales/{sale}`.

### 5.6 Operación offline y sincronización de la terminal (implementado en Tanda 4C)

No agrega endpoints nuevos; endurece el comportamiento del cliente `/pos` sobre el mismo contrato:

- **Cola y orden:** `outbox` (ventas), `cash_events` (caja), `cash_movements` (movimientos
  manuales pendientes) y `return_outbox` (devoluciones) se ordenan por `seq` y se vacían con un
  solo proceso activo a la vez. Ventas se envían en lotes de hasta 200; cualquier fallo de
  red/5xx deja lo no procesado en Dexie para reintentar por UUID (idempotencia del servidor) sin
  duplicar ventas, eventos de caja, movimientos ni notas de crédito.
- **Reintentos en segundo plano:** al fallar la sincronización o el vaciado, o si queda cola
  pendiente, la terminal reintenta automáticamente con backoff exponencial de 5 s a 60 s (intento
  1, 2, 3...); al volver `online` reintenta de inmediato, al tener éxito reinicia el contador y
  `QueueModal` muestra cuenta regresiva, pendientes, ventas rechazadas con errores, ventas
  `needs_review` y el estado del almacenamiento local.
- **Fallos después de encolar:** si una venta o devolución ya se guardó localmente y el vaciado
  falla por red/5xx, el POS muestra el ticket/devolución como pendiente y limpia el carrito o
  formulario para evitar cobros o devoluciones duplicadas. Una venta rechazada por el servidor
  (`status: rejected`) se guarda como recibo local `rejected` con `rejection_errors` y se descarta
  manualmente desde la cola (o por retención).
- **Folios offline:** al sincronizar (`pair`/`me`/`sync`) el POS pre-reclama un rango con
  `POST /api/pos/sync/numbering/claim` y lo guarda en `meta.numbering_state`, de modo que vender sin
  red no requiere llamar al servidor. Si el rango se agota sin conexión, el cobro se bloquea con un
  mensaje claro hasta sincronizar; desemparejar limpia el rango local.
- **Almacenamiento y actualización:** al iniciar la sesión se solicita
  `navigator.storage.persist()` (el resultado se muestra en la cola y se puede reintentar) y se
  limpian recibos locales con más de 30 días. El service worker precachea el shell `/pos`, manifest,
  icono y los assets versionados de `/build/` referenciados por el HTML; las nuevas versiones quedan
  en espera y solo se activan cuando el usuario pulsa **Actualizar ahora** (`pos-update-available` /
  `pos-apply-update`), sin recargar en la primera instalación.

### 5.7 `POST /api/pos/sync/cash-movements` — movimientos manuales de efectivo

Requiere `Authorization: Bearer <token>` de una terminal emparejada (`tenant.required` +
`pos.device`). Acepta hasta 200 movimientos por lote y responde `200` con un resultado por
movimiento; los errores estructurales del request responden `422`.

Request:

```json
{
  "movements": [
    {
      "uuid": "aa0e8400-e29b-41d4-a716-446655440000",
      "cash_session_uuid": "660e8400-e29b-41d4-a716-446655440000",
      "type": "withdrawal",
      "amount": "150.00",
      "reason": "Retiro a bóveda",
      "cashier_uuid": "770e8400-e29b-41d4-a716-446655440000",
      "occurred_at": "2026-12-21T13:00:00-06:00"
    }
  ]
}
```

Respuesta `200`:

```json
{
  "api_version": "1",
  "server_time": "2026-12-21T19:00:01+00:00",
  "results": [
    {
      "uuid": "aa0e8400-e29b-41d4-a716-446655440000",
      "type": "withdrawal",
      "status": "accepted",
      "movement": {
        "uuid": "aa0e8400-e29b-41d4-a716-446655440000",
        "cash_session_uuid": "660e8400-e29b-41d4-a716-446655440000",
        "type": "withdrawal",
        "type_label": "Retiro",
        "amount": "150.00",
        "effect_amount": "-150.00",
        "reason": "Retiro a bóveda",
        "cashier_uuid": "770e8400-e29b-41d4-a716-446655440000",
        "cashier_name": "Cajera Ana",
        "occurred_at": "2026-12-21T19:00:00+00:00",
        "synced_at": "2026-12-21T19:00:01+00:00"
      },
      "session": { "uuid": "660e8400-e29b-41d4-a716-446655440000", "status": "open", "expected_amount": "350.00" },
      "errors": []
    }
  ]
}
```

Reglas:

- `uuid` del movimiento es la clave de idempotencia por tenant; repetir el mismo UUID responde
  `duplicate` con el movimiento existente y la sesión actual, sin volver a afectar el esperado. Un
  UUID existente de otra terminal se rechaza.
- `cash_session_uuid` debe referenciar una sesión `open` de la terminal autenticada; una sesión
  cerrada, inexistente o de otra terminal/tenant responde `rejected` sin guardar nada.
- `type` es `withdrawal` (retiro), `deposit` (depósito) o `adjustment` (ajuste).
  `withdrawal`/`deposit` requieren `amount > 0` y su efecto se guarda con signo: retiro `-amount`,
  depósito `+amount`. `adjustment` usa el signo capturado (positivo suma, negativo resta) y no
  puede ser cero. `reason` es obligatorio (máx. 255) y `cashier_uuid` se valida con
  `PosCashierResolver`, guardando FK nullable + snapshot de UUID/nombre.
- `occurred_at` es opcional y se normaliza a UTC; si falta se usa la hora del servidor.
- El estado por movimiento es `accepted`, `duplicate` o `rejected`; en `rejected`, `movement` y
  `session` son `null` y `errors` explica el motivo. `session.expected_amount` de la respuesta ya
  incluye el efecto del movimiento.
- El POS guarda los movimientos en Dexie (`cash_movements`) con estado `pending`/`accepted`/
  `rejected`, los ordena con la cola por `seq` y los reintenta igual que ventas/caja/notas. El
  esperado local suma movimientos no rechazados y el cierre calcula la diferencia con ese esperado.

### 5.8 Imágenes de producto en la terminal POS (Tanda 2026-12-26)

Las imágenes nunca se muestran por hotlink externo: el servidor las guarda en disco local (propias
de la tienda en `tenant-products/{tenant_id}/` o compartidas del catálogo semilla en
`seed-catalog/`) y el POS las descarga con su propio Bearer token.

- `GET /api/pos/products/{product}/image` (requiere `tenant.required` + `pos.device`, donde
  `{product}` es el UUID del producto del tenant autenticado) devuelve la miniatura JPEG/PNG/WebP
  con `Content-Type` de imagen, `Cache-Control: private, max-age=86400` y
  `X-Content-Type-Options: nosniff`. Responde `404` si el producto no existe en ese tenant o no
  tiene imagen; un token de otra tienda nunca puede leerla. El endpoint no acepta IDs numéricos.
- El POS sigue el `image_thumb_url` recibido en el pull y lo solicita con `Authorization: Bearer`;
  guarda el `Blob` en Dexie `product_images` (clave `product_uuid`, `url`, `size`,
  `last_access_at`). La carga es perezosa al hacerse visible la tarjeta (IntersectionObserver), se
  reutiliza la URL de objeto en memoria y la caché se limita a 300 miniaturas / 20 MB eliminando
  primero las menos usadas. En cada sincronización se reconcilian URLs cambiadas/eliminadas y al
  desemparejar o recibir `401` se limpia toda la caché de imágenes.
- Sin red, las miniaturas ya cacheadas se muestran desde Dexie en carrito, catálogo y resultados de
  búsqueda; si faltan o fallan se usa el placeholder de iniciales. Precios, stock, ventas y cola
  offline no dependen de Open Food Facts ni de la descarga de imágenes.

## 6. Seguridad y operación

- Los códigos y tokens se almacenan como HMAC-SHA256 con `app.key`; no se guardan en claro.
- El emparejamiento está limitado a 10 intentos por minuto por IP (`throttle:10,1`).
- Revocar una terminal invalida inmediatamente su token; regenerar el código también lo invalida.
- Cada respuesta API expone solo UUIDs y datos del tenant/terminal autenticados, nunca IDs
  internos ni información de otras tiendas.
- Los endpoints `tenant.required` y `pos.device` son obligatorios en toda ruta POS.
- Las ventas no se pueden modificar por la API de push; el reintento con el mismo UUID es
  idempotente. Las devoluciones/notas de crédito se crean solo con `POST /api/pos/sync/returns`
  (sección 5.5); las cancelaciones de venta siguen pendientes.
- El arqueo de caja es responsabilidad de la terminal: la sesión se abre/cierra offline y el
  servidor recalcula el esperado al cerrar incluyendo ventas en efectivo, devoluciones y
  movimientos manuales; la diferencia no modifica stock ni ventas por sí sola.
- El PIN POS se guarda en BD como hash SHA-256 con sal aleatoria por membresía y se descarga en el
  pull para verificación offline; nunca se guarda ni transmite el PIN en claro. Los endpoints de
  push confían en el `cashier_uuid` enviado por la terminal autenticada (el Bearer token sigue
  siendo la credencial de la terminal), validando que pertenezca al tenant y tenga rol habilitado.
