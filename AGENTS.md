# AGENTS.md

TiendaLEVA is a multi-tenant POS SaaS in early build-out. **Phase 0 plus Phase 1 onboarding
exists**: auth, tenant foundation, Filament admin, Reverb, `/register` creating a user + store +
14-day trial + owner membership, packages/subscriptions with manual and automatic billing (Stripe
or MercadoPago via `BILLING_GATEWAY`), plan limits/features, transactional emails, and initial store
settings. **Phase 2 has started**: branches/warehouses, automatic default
provisioning, a tenant workspace under `/app`, a catalog (categories, taxes, products with
SKU/barcode and initial stock), inventory (adjustments, transfers, low-stock alerts, movement
history), and suppliers/purchases (draft, receive into stock, cancel). Supplier invoice/ticket reading Tandas 1A,
1B and 1C are done for Mexican CFDI XML, PDF/photos via local Tesseract OCR (including
non-fiscal supplier tickets such as preventas/órdenes de venta with multi-layout parsing),
QR header prefill/preview/review, product creation from review, and optional cloud/AI drivers
(disabled by default). Sync Tandas 2A/2B/2C are done: UUIDs/tombstones for catalog and inventory, sync contract in
`docs/sync-contract.md`, POS terminal pairing/Bearer auth (`/app/pos-devices`, `/api/pos/pair`,
`/api/pos/me`), incremental pull (`GET /api/pos/sync/pull`), idempotent sales push
(`POST /api/pos/sync/push`) with stock via `StockManager`, and per-device number ranges
(`POST /api/pos/sync/numbering/claim`). Catalog CSV import (2D), sales backoffice (3A), the POS PWA
at `/pos` (3B/3C), cash sessions by terminal with backoffice `/app/cash-sessions`, sync and
offline POS open/close/arqueo (3D/4A), backoffice roles/permissions/team management (3E), and POS
cashier PIN/unlock with sale/cash-session attribution (4B), returns/credit notes (3F), line
discounts/tips (3G), offline hardening (4C: background retries, persistent storage,
controlled PWA updates, queue maintenance and intermittent-network E2E), basic reports (5A:
sales, profit, products, cashiers, cash sessions), manual cash movements (withdrawals, deposits,
adjustments), advanced reports (inventory valuation/estimated rotation, purchases/suppliers with
real payments/AP, CSV and Excel exports), scheduled reports by email, supplier payments, and
real-time support chat (AI first line with human escalation), supplier payments, automatic
billing/paquetes (Stripe + MercadoPago, webhooks, 5-day grace, limits/features), line
discounts/tips, account adjustments (`adjustment_amount` + `adjustment_reason` on sales, prorated
into credit notes and reports/backoffice) and the terminal POS views Panel/Vender/Productos/Ventas
(cart-centric Vender with calculator adjustment keypad, local dashboard without costs, offline
sales/returns/queue) are done.
Product images (stored in TiendaLEVA, never hotlinked), the shared seed grocery catalog with
one-time queued image downloads, and the tenant initial-catalog wizard + quick price capture are
also done. The **Paquete 1 single-store experience** (2026-12-26) is done: `/app` is the landing for
auth/onboarding/settings, subscriptions live at `/app/suscripcion`, the `/app/locations` module is
feature-gated and hidden in single-store UI, `/dashboard` is gated to platform admins or owners of a
store whose plan includes `multi_store`, and `tenants.limit_overrides` allows per-store gifts.
Remaining: production billing credentials, cloud/AI OCR provider credentials/real validation
(optional), CFDI/PAC fiscal invoicing (deferred), and the multi-store panel/admin second-store flow
(next tanda).
`README.md` is the architecture/roadmap reference; keep it in sync when changing design.

## Commands

- Full dev stack (HTTP + queue + Reverb + scheduler + Vite): `composer dev`
- Tests: `php artisan test`
- One test: `php artisan test --filter=TenantIsolationTest` or `php artisan test tests/Feature/Tenancy/TenantIsolationTest.php`
- Reset local DB + demo data: `php artisan migrate:fresh --seed`
- TypeScript: `npx tsc --noEmit` (there is **no** npm script for this)
- Build assets: `npm run build`
- PHP format: `vendor/bin/pint`; check only: `vendor/bin/pint --test`
- Frontend format/lint: `npm run format`, `npm run format:check`, `npm run lint` (ESLint `--fix`)
- Filament assets: `php artisan filament:assets`
- Trial reminders: `php artisan tenants:send-trial-reminders`; scheduled reports:
  `php artisan reports:send-scheduled`; check schedule with `php artisan schedule:list`
- Seed catalog: `php artisan seed-catalog:import {file?} --download`,
  `php artisan seed-catalog:download-images [--limit=N] [--retry-failed]`,
  `php artisan seed-catalog:stats`, or `php artisan db:seed --class=SeedCatalogSeeder`
- Docker (PHP/Composer in Docker; Node/Vite on the host for HMR): `docker compose up -d` plus
  `npm run dev`. `docker-compose.override.yml` bind-mounts source (`app`, `config`, `database`,
  `lang`, `resources`, `routes`, `tests`, bootstrap files, `.env.testing`, `.vite`) into `app`,
  `queue`, `reverb` and `scheduler`, so PHP/Blade/job changes need no rebuild. `docker-compose.yml`
  mounts `./storage` into all app services so uploads/temp files are shared between web and queue.
  `vendor`, `public/build` and Filament assets come from the image; rebuild only for
  Dockerfile/composer changes (`docker compose up -d --build --force-recreate`). Vite writes
  `.vite/hot`, read via `Vite::useHotFile()` in local; HMR runs on port 5173. `.env` changes need
  `docker compose up -d --force-recreate` plus a Vite restart. Tests:
  `docker compose exec app php artisan test`. All environment variables live in `.env`;
  `docker-compose.yml` only uses `env_file` (no
  `environment:` keys). The compose joins `global_dev_network` (`DB_HOST=mariadb`,
  `MAIL_HOST=mailpit`, `REVERB_HOST=reverb`, `VITE_REVERB_HOST=localhost`). The Dockerfile copies
  `lang/` and installs Tesseract/poppler/zbarimg for local OCR; do not test OCR on a Windows host
  without those binaries, use Docker.

Pail/logs are **not** in `composer dev` because `pcntl` is unavailable on Windows. Use
`Get-Content storage/logs/laravel.log -Wait` there.

CI runs, in this order: `npm run build` → `npx tsc --noEmit` → `vendor/bin/pint --test` → `php artisan test`.
There is **no** PHPStan/Larastan, Vitest or Pest configured. Playwright is configured only for the
manual POS E2E (`npm run test:e2e`, not in CI). Do not invent commands for the others.

## Verification gotcha

`php artisan test` needs the Vite manifest because `resources/views/app.blade.php` uses `@vite` and
tests render Inertia pages. On a fresh clone/CI, run `npm run build` **before** tests, otherwise tests
fail with `Vite manifest not found`.

## Multi-tenancy contract (read before adding a model)

- One database, `tenant_id` on every business table. Add the FK, use
  `App\Models\Concerns\BelongsToTenant`, and include `tenant_id` in every unique index.
- The trait applies a global scope, fills `tenant_id` on create, and throws if the context is missing,
  mismatched, or if `tenant_id` is changed. Seeders/console/jobs must set `TenantContext` or pass
  `tenant_id` explicitly.
- `TenantContext` is a singleton. Long-running workers/Octane must set and `forget()` it per job.
- Resolution is global middleware in `bootstrap/app.php`: subdomain/custom domain, plus the `X-Tenant`
  header **only** in `local`/`testing`. `TENANCY_CENTRAL_DOMAIN` controls the suffix.
- Routes that must have a tenant use the `tenant.required` alias (`app/Http/Middleware/EnsureTenant.php`).
  Current UI routes are central-auth only; do not assume a tenant is present in controllers.
- The tenant workspace lives under `/app` (`routes/tenant.php`) and uses `auth`, `tenant.required`
  and `tenant.member` (`EnsureTenantMembership`). Platform admins bypass the membership check.
- `Branch` and `Warehouse` are tenant-owned and use `BelongsToTenant`; branches are unique per
  tenant, warehouses unique per branch. `TenantProvisioner` creates the default "Sucursal
  principal" + "Almacén principal"; call it on registration and Filament tenant creation, never
  create defaults ad hoc.
- Branch/warehouse management lives at `/app/locations` (`LocationController`, `BranchRequest`,
  `WarehouseRequest`). Only one warehouse is default per tenant; creating/updating a default unsets
  the previous one. There is no delete UI yet to protect stock history.
- Catalog models (`Category`, `Tax`, `Product`, `Stock`, `StockMovement`) are tenant-owned. Products
  use SKU and barcode unique per tenant, validated in `App\Http\Requests\Tenant\ProductRequest`.
  Category/tax/warehouse references must be validated against the active tenant.
- Initial stock goes through `App\Services\Inventory\StockManager`; it creates the `stocks` row and
  an `initial` `stock_movements` row. Do not edit `Stock.quantity` directly outside the service.
  Product edit intentionally does not change stock.
- Inventory adjustments and transfers also go through `StockManager` (`adjust`, `transfer`).
  Movements use signed quantities (`adjustment` can be negative, transfers create `transfer_out` +
  `transfer_in`). Do not add a second code path that mutates stock.
- Low-stock rows are `quantity <= min_quantity` with `min_quantity > 0` (`Stock::scopeLowStock`).
- Purchases are created and edited in `draft` by `App\Services\Purchasing\PurchaseManager`; receiving
  is the only path that adds stock (via `StockManager::receivePurchase`) and creates `purchase`
  movements with a polymorphic reference. Only draft purchases can be edited/received/canceled.
  `StorePurchaseRequest` rejects duplicate `document_number` per supplier unless the previous one is
  canceled. Purchase items keep product name/SKU/tax snapshots; suppliers with purchases cannot be
  deleted. Imported invoice lines can pass `tax_rate`/`tax_included` per item so the purchase matches
  the supplier document; manual purchase items still use the product tax.
- Supplier payments are `PurchasePayment` rows (`purchase_payments`: tenant, purchase, amount,
  method cash/transfer/card/check, reference, notes, paid_at date, created_by FK + name snapshot)
  registered only through `PurchasePaymentManager::register` from `POST
  /app/purchases/{purchase}/payments` (`purchasing.manage`). Only `received` purchases can be paid;
  amount must be > 0 and <= remaining balance under `lockForUpdate`, preventing overpayment. The
  purchase show page exposes paid/balance and payment history; reports compute paid/balance from
  payments and must never treat received_total as AP without subtracting payments. Payments are
  immutable audit rows; no delete/edit flow yet.
- Platform admin inbox `/admin/soporte` is a Filament page (`SupportInbox`) and is restricted to
  `is_platform_admin`; it lists every tenant's support conversations, replies with attachments,
  changes status, assigns agents and reactivates AI. Keep it inside Filament; its real-time
  refresh uses `window.Echo` configured from `config/filament.php`.
- Product images are stored on TiendaLEVA's private local disk (`tenant-products/{tenant_id}/` for
  tenant uploads, `seed-catalog/images|thumbs/` shared read-only for seed items), never hotlinked.
  `products` keeps `image_path`, `image_thumb_path`, `image_source` (`tenant_upload` or
  `seed_catalog`), `image_source_url` (origin attribution), `image_checksum`, `image_size_bytes`,
  `image_updated_at`, plus `brand`, `presentation` and nullable `seed_catalog_item_id`.
  `ProductImageService` validates JPG/PNG/WebP via `ImageProcessor`, generates a JPEG thumbnail,
  deletes previous tenant-owned files on replace/remove, and never deletes shared seed files.
  Product form uploads/replaces/removes images (`image`, `remove_image`); tenant members serve
  them at `GET /app/products/{product}/image` (tenant scoped, `nosniff`), POS terminals at
  `GET /api/pos/products/{product}/image` (`tenant.required` + `pos.device`). An active product
  must have `price > 0` (`ProductRequest` after hook); POS sync also forces `is_active=false` when
  price is zero.
- The global seed catalog lives in `seed_catalog_items` (not tenant-owned, no `BelongsToTenant`):
  barcode as text unique, name, brand, presentation, category, unit, image URL (attribution only),
  source/source_url, completeness/scans, and image download state (`image_status`
  pending/downloaded/failed/missing, `image_path`, `image_thumb_path`, `image_checksum`,
  `image_error`, `image_size_bytes`, `image_fetched_at`). `SeedCatalogImporter` +
  `seed-catalog:import` load CSV v2 versionado en
  `database/data/seed-catalog/catalogo_abarrotes_mexico_semilla_v2.csv` (default
  `config('catalog.seed.csv_path')`, sobrescribible con `SEED_CATALOG_CSV` o pasando otra ruta;
  mismas columnas para suplementos futuros; atribución/licencia en el `README.md` de esa carpeta)
  de forma idempotente por barcode. Image downloads run once in the
  queue via `DownloadSeedCatalogImage` / `SeedCatalogImageService` (allowed hosts in
  `catalog.seed.allowed_image_hosts`, response must be `image/*` and valid raster <= max bytes;
  stores original + thumbnail, checksum, status/error, propagates image fields to products waiting
  on `seed_catalog_item_id`). Failed items are retried from Filament `/admin/seed-catalog-items`
  (stats widget + download pending/retry failed actions) or
  `seed-catalog:download-images --retry-failed`; `seed-catalog:stats` reports counts and disk size.
  Never hotlink `image_url`; License/attribution (`source`, `source_url`) stays on each seed item.
- Tenant initial catalog: `/app/products/catalog` (`InitialCatalogController` +
  `InitialCatalogService`) browses/searches the shared seed catalog by category, supports selecting
  all/category/individual items with duplicate-by-barcode preview and plan `max_products` limit.
  Import creates inactive `price=0` tenant products with a unique `SEM-{barcode}` SKU, mapped/created
  tenant categories, optional default tax, brand/presentation/unit and the shared seed image link;
  existing tenant barcodes are skipped without touching price/stock and plan limits are enforced
  before creating anything. `/app/products/catalog/price-capture` is the quick table to capture
  `price > 0` plus optional cost/tax/initial stock and activates products; it only updates products
  with `price <= 0` (never overwrites priced products or stock that already has movements), and
  initial stock only goes through `StockManager::recordInitial`. SKU/SAT key remains pending/for
  later. Seed image/thumbnail files are shared storage; tenant isolation applies to product rows,
  prices, own uploads and image routes.
- Supplier documents (`SupplierDocument`, `SupplierDocumentLine`, `SupplierProductMapping`) are
  tenant-owned and orchestrated by `App\Services\Purchasing\SupplierDocumentManager` (private disk,
  `ProcessSupplierDocument` job under `TenantContext`, review status, confirm). Extractors implement
  `InvoiceExtractor` and are enabled in `config/purchasing.php`: `CfdiXmlExtractor` and
  `TesseractOcrExtractor` are active by default; `TesseractOcrExtractor` is toggled from `.env` with
  `PURCHASING_TESSERACT_ENABLED=false` (alongside `PURCHASING_QR_ENABLED` for local QR) so a machine
  without Tesseract/poppler/zbarimg rejects PDF/photos/QR clearly and still accepts XML CFDI.
  `CloudOcrExtractor` (Google Vision, `PURCHASING_CLOUD_OCR_*`) and `AiVisionExtractor`
  (OpenAI-compatible chat completions, `PURCHASING_AI_VISION_*`) are implemented but disabled by
  default; they parse text with `OcrInvoiceTextParser` and are tested with `Http::fake`.
  Local OCR runs `pdftotext`/`pdftoppm`/`tesseract` through
  `Extraction\Ocr\ProcessRunner` with array arguments (never a shell string), stores raw text in
  `supplier_documents.raw_text`, and tests swap in `Tests\Support\FakeOcrProcessRunner`. The
  Dockerfile installs poppler + Tesseract (`spa+eng`) + `zbar-tools`, and the compose queue timeout is
  180. Before Tesseract, `TesseractOcrExtractor` calls `Extraction\Ocr\ImagePreprocessor` on images
  and rendered PDF pages (crop bright paper region, remove blue pen ink + dark outline, grayscale,
  upscale; controlled by `PURCHASING_OCR_PREPROCESS`, default true; invalid test images are left
  untouched). For `NO. CLAVE CANT PRECIO IMPORTE` tickets it retries with `--psm 4` and prepends
  that text when it detects more priced code rows than the default `--psm 6` pass.
  `SupplierTicketTextParser` (called before the generic `OcrInvoiceTextParser` flow) parses
  non-fiscal supplier tickets: code-row layouts (LALA-like: wrapped description + row no./code/qty/
  price/amount, infers missing quantity from amount/price under tolerance and ignores pen noise),
  `$precio, CANT: n, TOTAL: $x` layouts (DIZORY-like), `Cant. Precio Desc. SubTot` order tickets
  (Pedigree-like), and `Cant Descripcion Tot` distributor tickets (LEGIL-like, unit cost =
  line total / qty). It handles dd/mm/yyyy and Spanish long dates, optional folio/document numbers,
  normalized MXN default, promo suffix cleanup, `IVA`/`IEPS`/discount extraction, tax-included
  detection from line sum vs subtotal/total, effective tax rate fallback, and rounding/OCR
  corrections (e.g. printed total misread as 017.50). Ticket metadata (`meta.document_type=ticket`,
  `meta.ticket_layout`, `meta.lines_detected`) drives a 0.05 tolerance in the review totals warning.
  `ProductMatcher::matchSupplier` matches by RFC first and then by normalized supplier name
  (tickets have no RFC); unmatched suppliers remain manual. QR photos are decoded by `QrCodeDecoder` (`zbarimg`) and parsed by `QrInvoicePayloadParser`;
  their `qr_payload` is stored on the next upload and fills supplier RFC/document number/currency/
  total when the extractor misses them. Confirming creates the purchase through `PurchaseManager`
  and optionally calls the same receive path; never mutate stock in the importer. A confirmed
  document cannot be confirmed twice.
- Supplier documents/tickets are exposed at `/app/supplier-documents` with pages under
  `resources/js/pages/tenant/supplier-documents`; UI labels speak of tickets/facturas (foto/PDF/
  XML CFDI, max 10 MB) and the optional QR card is collapsed in `<details>`. The review page can
  create a tenant product from a line via
  `SupplierDocumentManager::createProductForLine` (validates tenant refs/SKU/barcode, sets the line
  match manual, creates no stock/movements; no `StockManager` call). The original file is
  downloadable by tenant members only; inline preview (`/app/supplier-documents/{id}/preview`) is
  restricted to PDF/images with safe Content-Type and `nosniff`.
- Sync metadata: `Branch`, `Warehouse`, `Category`, `Tax`, `Product`, `Stock` and `StockMovement`
  use `App\Models\Concerns\Syncable`, which fills a UUID v4 on create and records a `SyncTombstone`
  on delete (`sync_tombstones`: resource, entity_uuid, deleted_at). Each table has a unique
  `(tenant_id, uuid)` index and a `(tenant_id, updated_at)` cursor index. Use UUIDs (never numeric
  internal IDs) in sync/API payloads; new syncable entities need the trait/columns/backfill and the
  contract in `docs/sync-contract.md` updated.
- POS terminal auth lives in `routes/api.php` under `/api/pos` (loaded via `bootstrap/app.php`) and
  requires `tenant.required` plus `pos.device` (`AuthenticatePosDevice`). Terminals (`PosDevice`,
  tenant-owned, tied to branch + warehouse) are managed at `/app/pos-devices`; a one-time 8-char
  pairing code (TTL `POS_PAIRING_CODE_TTL_MINUTES`, default 15) is shown once and exchanged at
  `POST /api/pos/pair` for a Bearer token. Codes/tokens are stored as HMAC-SHA256 using `app.key`
  (`PosDeviceManager::hashSecret`), never plaintext; regenerate/revoke invalidates the token.
  `AuthenticatePosDevice` scopes the token to the resolved tenant, updates `last_seen_at`, exposes
  the device via `PosDeviceContext` and the `pos_device` request attribute, and returns 401 on
  invalid/revoked/foreign tokens. Pairing route is throttled `10,1`. Delete tombstones are
  created via Eloquent model events; don't mass-delete syncable models bypassing Eloquent.
- Incremental POS pull is `GET /api/pos/sync/pull` (`tenant.required` + `pos.device`) handled by
  `PosSyncService`: optional `cursor` (opaque base64url with per-resource `(updated_at, id)` and
  tombstone `(deleted_at, id)` states) and `resources` (`products,categories,taxes,branches,warehouses,stocks`);
  response has `changes`, `deleted`, `has_more`, `cursor`, `server_time`; page size is
  `POS_SYNC_PAGE_SIZE` (200 default). Payloads use UUIDs/related `*_uuid`, decimals as strings and
  ISO 8601 UTC dates; invalid cursor/resource -> 422, invalid token -> 401. Keep
  `PosSyncService`, `docs/sync-contract.md` and tests aligned when adding syncable resources.
- Sales push is `POST /api/pos/sync/push` (`tenant.required` + `pos.device`) orchestrated by
  `SaleSyncService`: batches up to 200 sales, idempotent by client `uuid` (returns `duplicate` with
  no side effects), requires `series`/`number` inside a range of the authenticated device, resolves
  products by UUID of the tenant, stores snapshots in `sales`/`sale_items`/`sale_payments`, and
  recomputes totals/payments from line snapshots (server totals authoritative; `totals`/payments
  mismatches become `needs_review`). `rejected` saves nothing (unknown product, duplicate/outside
  folio, invalid data); structural errors are 422. Stock is deducted only by
  `StockManager::recordSale` (type `sale`, negative quantity, reference `Sale`), skipping
  `track_stock=false`; oversell policy is allowed, can go negative and marks `needs_review` with
  `review_reasons` (`insufficient_stock`, `totals_mismatch`, `payments_mismatch`). Sales may carry
  `cash_session_uuid`; it must reference an open `CashSession` of the same device, and the sale
  links by `cash_session_id` (cash payments then count toward the session expected amount).
- Cash sessions are `POST /api/pos/sync/cash-sessions` handled by `CashSessionManager`: idempotent
  `opened`/`closed` events per client `uuid`, one open session per device (enforced under
  `lockForUpdate`), and close computes `expected_amount = opening_amount + cash payments of linked
  sales - cash refunds of linked credit notes + net manual cash movements`, storing
  `counted_amount`, `difference = counted - expected`, `closed_at` and notes. Sessions belong to
  the device's branch/warehouse and are `tenant_id`-scoped; closed sessions reject new linked
  sales/returns/movements. `/api/pos/pair` and `/api/pos/me` expose `cash_session` (open session
  or null). Backoffice is `/app/cash-sessions` (`CashSessionController`, read-only summaries that
  now list movements and movement net; it never mutates stock/sales).
- Manual cash movements are `POST /api/pos/sync/cash-movements` handled by
  `CashSessionManager::pushMovements`: batch up to 200, idempotent by movement `uuid` (duplicate
  returns existing movement + current session without double effect), requires an open session of
  the authenticated device, `type` in `withdrawal`/`deposit`/`adjustment`, `reason` required,
  `cashier_uuid` validated via `PosCashierResolver`, optional `occurred_at` normalized to UTC.
  Withdrawals/deposits require amount > 0 and are stored positive with signed effect (-/+);
  adjustments use the signed amount (non-zero). Persist in `cash_movements` with tenant, session,
  type, amount, reason, cashier FK/UUID/name snapshots, `occurred_at`, `synced_at`. Effect must
  always be included in `CashSessionManager::expectedAmount` (`movementsNet`) and never bypass it.
  POS stores them in Dexie `cash_movements` with `pending`/`accepted`/`rejected`; `flushOutbox`
  orders them with sales/cash/returns by `seq`, retries by UUID and marks rejects with error.
  `CashMovementTest` covers expected math, idempotency, validation, device/tenant isolation,
  closed-session rejection, backoffice detail and reports.
- Numbering ranges are managed by `PosNumberingService`: `POST /api/pos/sync/numbering/claim`
  allocates consecutive, disjoint ranges per tenant/series/device using `pos_number_sequences` and
  `pos_number_ranges` (`lockForUpdate`), config `POS_NUMBERING_SERIES` (POS),
  `POS_NUMBERING_RANGE_SIZE` (100), `POS_NUMBERING_MAX_RANGE_SIZE` (1000). `/api/pos/pair` and
  `/api/pos/me` include `numbering` defaults/endpoint/latest ranges for the device; `sales` has
  unique `(tenant_id, uuid)` and `(tenant_id, series, number)` constraints.
- Every new tenant-owned feature needs a two-tenant isolation test under `tests/Feature/Tenancy/`
  (or its feature folder).
- Registration uses `App\Http\Requests\Auth\RegisterRequest`; the controller transaction creates the
  user, the tenant and the `owner` membership, then calls `SubscriptionManager::startTrial()`. Slugs
  are normalized in the request and validated against `config('tenancy.reserved_slugs')`.
- Billing lives in `App\Services\Billing\SubscriptionManager` (`startTrial`, `extendTrial`,
  `activate`, `suspend`, `attachProviderDetails`, `activateFromProvider`, `renewFromProvider`,
  `markPastDue`, `markCancelAtPeriodEnd`, `markCanceled`, `processScheduledBilling`). Use it
  instead of mutating tenant/subscription status ad hoc.
- Packages (`plans` table, labeled paquetes in `/admin/plans`) carry monthly price with **IVA
  incluido**, `stripe_price_id`, numeric limits (`max_employees`, `max_pos_devices`, `max_warehouses`,
  `max_branches`, `max_products`, `max_suppliers`; null unlimited, 0 not allowed) and `features`
  JSON (`supplier_documents`, `advanced_reports`, `scheduled_reports`, `support_chat`, plus
  `multi_store` = «Panel central multi-tienda» and `locations` = «Sucursales y almacenes»). A
  legacy `features = null` enables only `Plan::LEGACY_FEATURES` (the original four), never
  `multi_store`/`locations`; `[]` = none. Downgrades never delete data; only new creations are
  blocked.
- Seeded package matrices: `basico` (Paquete 1) = 1 employee, 1 POS terminal, 1 warehouse, 1 branch,
  5,000 products, suppliers unlimited, features `supplier_documents` + `support_chat` only;
  `paquete-2` = 4 employees, 3 terminals, 2 warehouses, 2 branches, products/suppliers unlimited,
  all features (price 0 placeholder, editable in `/admin/plans`). Migration
  `2026_12_26_000005_apply_package_one_matrix_to_basico_plan` updates the existing `basico` plan
  without touching active subscriptions.
- Per-store limit overrides live in `tenants.limit_overrides` (JSON keyed by limit name with
  `value` int|null, `reason`, `updated_by_id`, `updated_by_name`, `updated_at`). `PlanAccess`
  resolves override > plan limit everywhere (`limit`, `ensureWithinLimit`, `usageSummary`); a null
  value means unlimited, removing the key returns to the plan value, and lowering an override never
  deletes data. `/admin/tenants/{id}/edit` has the «Límites personalizados» section (per limit:
  toggle, value, required reason, audit line, toggle off resets to the plan).
- Enforce limits centrally via `PlanAccess::ensureWithinLimit` (TeamManager, PosDeviceManager,
  location/product/supplier controllers, CatalogImportService new rows, SupplierDocumentManager
  product creation). Feature-gated routes use `tenant.feature:<feature>` (platform admin bypasses):
  supplier documents, advanced exports, scheduled reports, support chat, and
  `/app/locations` + branches/warehouses routes (`locations`). Frontend uses shared
  `tenantFeatures`/`useTenantFeatures()` and report `advancedEnabled`; Paquete 1 hides locations and
  branch/warehouse selectors/cards when `locations` is false.
- `/dashboard` (central multi-store panel) is allowed only for platform admins or users who are
  `owner` of at least one tenant whose subscription plan has `multi_store`; otherwise owners,
  invited admins/cashiers and members are redirected to their store `/app` (or
  `/app/suscripcion` when suspended). Users with no store keep the empty `/dashboard` to avoid
  loops. Login, registration, email verification, password confirmation, settings-save from central
  and post-auth flows land in the store `/app`; when the session cookie cannot span hosts (local
  host-only cookies or a custom tenant domain), a short-lived signed GET `/auth/handoff/{user}`
  (relative signature, `/app` allowlist, throttle) starts the tenant session and redirects to the
  target path. `SESSION_DOMAIN` falls back to `.central_domain` except localhost/127.0.0.1, where it
  stays host-only; `ResolveTenant` clears the context per request and only resolves a suspended
  tenant for `/app/suscripcion` (so a suspended owner can still see/cancel/reactivate state, while
  other `/app` paths stay 404).
- `/admin/tenants` row actions remain the manual activation surface (extend trial, activate with a
  plan, suspend); covered by Livewire tests.
- `tenants.status` is operational (suspension blocks tenant resolution); `subscriptions.status` is
  billing (`trialing`, `active`, `past_due`, `suspended`, `canceled`). `trial_days`,
  `BILLING_GATEWAY=manual|stripe|mercadopago`, `BILLING_GRACE_DAYS=5` and provider credentials live
  in `config/billing.php`/`.env` (`STRIPE_*`, `MERCADOPAGO_*`).
- Automatic billing: `BillingManager` chooses `StripeGateway` or `MercadoPagoGateway`
  (`BillingGateway`). Public signed webhooks live at `/webhooks/billing/{provider}` (CSRF exempt),
  store idempotently in `billing_webhook_events` unique `(provider, event_id)` and run through
  `ProcessBillingWebhook`. Stripe API 2026 period fields are read from `items.data[]` and invoices
  resolve the subscription from `parent.subscription_details.subscription` (legacy shapes also
  supported); an optional `BILLING_CA_BUNDLE` config points Guzzle to a local CA file on Windows.
  MercadoPago requires an HTTPS `back_url` (optional `MERCADOPAGO_BACK_URL`, local tunnel in dev) and
  may return only `init_point` (the `sandbox_init_point` preference falls back to it); real MP
  subscription tests need two test accounts (test seller app with production credentials + test
  buyer) and the webhook configured in that test-seller app.
- Contractual billing storefront lives at `/app/suscripcion` (`SubscriptionController`, page
  `pages/tenant/subscription.tsx`), owner-only via `TenantPolicy::manageBilling` (platform admin
  allowed; admin/cashier/warehouse 403). It shows current plan, included functions, usage vs limits
  (employees/terminals/products; branch+warehouse hidden when `locations` is false), billing state
  and period, checkout/portal buttons only when a gateway is configured, and manual cancel at
  period end. `/dashboard` remains the central panel for multi-store owners. Checkout/portal/cancel
  routes are `BillingController` (`/billing/{tenant}/*`); `BILLING_GATEWAY=manual` supports
  owner-initiated cancel-at-period-end (sets `cancel_at_period_end=true`, scheduler suspends at
  period end; `/admin` activate reactivates). Stripe `success_url`/`cancel_url`/`return_url` and
  MercadoPago fallback `back_url` return to tenant `/app/suscripcion` for Paquete 1 (dashboard for
  `multi_store` plans); `MERCADOPAGO_BACK_URL` in `.env.example` points to `/app/suscripcion`.
  Expired trials/failed payments enter `past_due` for 5 days then suspend; cancel-at-period-end
  cancels at period end. `billing:process-subscriptions` runs every 10 minutes via the scheduler.
  Prices are displayed with IVA incluido; CFDI is deferred.
- Emails are queued through `App\Services\Billing\BillingNotifier` and the mailables in `app/Mail`
  (welcome, trial extended/ending, activated, payment received, payment failed/grace, cancelled,
  suspended). Keep the queue worker running (`composer dev` includes it); trial reminders run via
  the scheduler or `php artisan tenants:send-trial-reminders`, scheduled reports every minute via
  `php artisan reports:send-scheduled`, and billing lifecycle via `php artisan
  billing:process-subscriptions`.
- Store settings use `App\Http\Requests\Settings\UpdateTenantSettingsRequest` and `TenantPolicy`
  (owner/admin only; platform admin allowed). The receipt footer lives in `tenant_settings` key
  `receipt.footer`; don't write tenant settings ad hoc.
- `Membership.role` is a plain string constrained to `App\Enums\MembershipRole`: `owner`, `admin`,
  `cashier`, `warehouse`. spatie/laravel-permission is **not** installed. `TenantAccess` centralizes
  role/permission checks (platform admin = all permissions). Role permission maps live in
  `MembershipRole::permissions()`; keep route middleware, controller checks and frontend visibility
  aligned when adding a module. Every `/app` module route must declare `tenant.can:<permission>`;
  `HandleInertiaRequests` shares `tenantRole` and `tenantPermissions`, and
  `resources/js/lib/tenant-permissions.ts` exposes `useTenantPermissions()` for sidebar/actions.
- Team management (`/app/team`) is `TeamController` + `App\Services\Tenancy\TeamManager`
  (`StoreTeamMemberRequest`, `UpdateTeamMemberRoleRequest`). Adding by email attaches an existing user
  or creates a new one (password required only for new users). Guards: nobody can change/remove
  their own membership, only an owner (or platform admin) can assign/modify/remove owners, and the
  tenant must always keep at least one owner. Membership changes are scoped to the active tenant;
  never delete the `User`, only the `Membership`. `TenantPolicy` allows settings to owner/admin.
- POS cashier PINs are set via `PUT /app/team/{membership}/pos-pin` (`TeamManager::setPosPin`,
  4 digits) only for roles where `MembershipRole::canOperatePos()` is true (`owner`/`admin`/
  `cashier`). Stored as `pos_pin_salt` (random) + `pos_pin_hash = hash('sha256', salt.':'.pin)` and
  hidden from serialization; never store or transmit plaintext PIN. `Membership` uses `Syncable`
  with `syncResource() = 'cashiers'` (UUID/backfill/tombstone), so deleting a membership tombstones
  the cashier for POS. The PIN is an offline local shift lock, not API authentication: `/api/pos`
  still trusts only the device Bearer token, and push endpoints validate `cashier_uuid` via
  `PosCashierResolver` (same tenant, role can operate POS) storing membership FK + UUID/name
  snapshots on `sales` and `cash_sessions` (`opened_by_*`/`closed_by_*`).
- Returns/credit notes are immutable documents orchestrated by
  `App\Services\Sales\CreditNoteManager` (`credit_notes` + `credit_note_items`, `POS_RETURN_SERIES`
  default `NC`, sequential per tenant using `pos_number_sequences`). Backoffice routes:
  `POST /app/sales/{sale}/returns` (`returns.manage`), `/app/credit-notes` index/show
  (`returns.view`). POS endpoint: `POST /api/pos/sync/returns` (idempotent by client `uuid`).
  Server recalculates refunds from `sale_items` snapshots, rejects over-returning across all notes,
  validates `cashier_uuid` with `PosCashierResolver`, and requires `refund_method` to exist in the
  original sale payments unless the actor/POS cashier has override (`returns.refund_override` for
  backoffice; `owner`/`admin` role for POS). Stock is restored **only** via
  `StockManager::recordReturn` (`type: return`, positive quantity, reference `CreditNote`, original
  sale warehouse); never increment stock ad hoc. Cash refunds linked to a `cash_session_id`
  subtract from `CashSessionManager::expectedAmount`. Do not edit/delete credit notes; use audit
  snapshots (`cashier_*`, `created_by_*`, notes).
- Line discounts and tips are processed by `SaleSyncService` with `PosDiscountPolicy`: per line
  `discount_type` (`percent`/`amount`) + `discount_value` + `discount_reason`; discount applies to
  `quantity * unit_price` before taxes, line totals use the net base, and `sales.discount_total`
  sums discounts. Discounts require a valid `cashier_uuid`; role `cashier` is capped by
  `POS_CASHIER_DISCOUNT_LIMIT_PERCENT` (config `pos.cashier_discount_limit_percent`, default 10)
  using the effective discount percent of each line; `owner`/`admin` are unlimited. `tip_amount` is
  stored separately from `sales.total`; payments are validated against `total + tip_amount`
  (`payments_mismatch.server` uses the payable total). Tips are excluded from credit note refunds
  and included in cash sale payments for cash-session expected amounts. Keep the PHP formula and
  `resources/js/pos/pricing.ts` (`calculateLine`) exactly aligned, and expose the cashier limit in
  `pair`/`me` (`discounts.cashier_limit_percent`) stored in Dexie `meta.discounts`.
- Account adjustment is `sales.adjustment_amount` (signed decimal after taxes) + optional
  `sales.adjustment_reason` (max 120 chars, `PushSalesRequest` must whitelist both fields). Server
  `SaleSyncService` computes `total = lines_total + adjustment_amount`, rejects negative totals,
  rejects non-numeric adjustments, requires identified cashier and enforces `PosDiscountPolicy::
  accountAdjustmentError` (negative adjustment <= cashier limit percent of pre-adjustment total;
  owner/admin unlimited; positive allowed) and ignores reason when adjustment is 0; missing field
  = 0 for legacy queued sales. `totals.total` includes adjustment; payments validate against
  `total + tip_amount`. Client math lives in `pricing.ts` (`calculateCart(lines, adjustmentAmount)`
  and safe `evaluateArithmeticExpression`/`evaluateAdjustmentExpression` for the calculator keypad,
  no eval/Function). `PosReceipt` carries `adjustment_amount`/`adjustment_reason`; detail in
  `/app/sales/{sale}` shows them. Returns prorate the sale adjustment proportionally to returned
  line base total (remainder on the final return so full returns equal `sales.total`);
  `credit_notes.adjustment_amount` stores the share and `total`/`refund_amount` include it; local
  POS `returns.ts`/`ReturnModal` mirrors the same formula. Reports include `adjustment_total`,
  `returns_adjustment_total`, `net_adjustment` (gross profit includes net adjustment) and cashier
  adjustment column; CSV/Excel summary reflects them. Cash expected uses actual payments/refunds
  (already adjusted) and credit note refund_amount including prorated adjustment.
- `Tenant` carries `currency` and `timezone`; use those for tenant-facing money/dates, not global config.

## Frontend / Inertia

- Pages live in `resources/js/pages/**/*.tsx` and must default-export; `resources/js/app.tsx` resolves
  them by path.
- Central account pages use `AppLayout`; tenant workspace pages use `TenantLayout` +
  `TenantSidebar`. Tenant routes are under `/app`; `/dashboard` is gated to platform admins or
  owners of a `multi_store` plan. Auth/onboarding/settings land in `/app`, and `/app/suscripcion`
  is the owner subscription page (`pages/tenant/subscription.tsx`).
- Tenant catalog pages live under `resources/js/pages/tenant/` (`products`, `categories`, `taxes`);
  the shared product form is `components/tenant/product-form.tsx`. Stock is read-only on product
  edit.
- Inventory pages are `pages/tenant/inventory/index.tsx` and `movements.tsx`; stock changes only via
  the adjustment/transfer forms, which call `StockManager`.
- Branch/warehouse management is `pages/tenant/locations/index.tsx`; it creates/edits locations
  only, no deletes.
- Suppliers/purchases pages are under `pages/tenant/suppliers` and `pages/tenant/purchases`;
  purchases share `components/tenant/purchase-form.tsx`, are created/edited as drafts and received
  from the show page. The purchase detail (`show.tsx`) shows paid/balance and payment history for
  received purchases and hosts the payment form when the user has `purchasing.manage`.
- Sales backoffice pages are `pages/tenant/sales/index.tsx` and `show.tsx`; they read `sales`/
  `sale_items`/`sale_payments` (shared labels in `lib/sales.ts`) and review `needs_review` sales via
  `SaleController@review` (`reviewed_at`/`reviewed_by`), never touching stock.
- Cash session backoffice pages are `pages/tenant/cash-sessions/index.tsx` and `show.tsx`; they
  are read-only summaries (opening, cash sales, expected, counted, difference, notes, linked
  sales). Do not add stock or sale mutations there.
- Reports live at `/app/reports` (`ReportController` + `App\Services\Reports\ReportService`,
  page `pages/tenant/reports/index.tsx`) behind `tenant.can:reports.view` (owner/admin; cashier and
  warehouse are forbidden). Filters are `from`/`to` (tenant timezone, converted to UTC for queries)
  and `branch_id` validated against the tenant; default is the current month. The service is
  read-only and aggregates: sales including `needs_review` (with count), credit notes by
  `returned_at`, net sales = gross sales - returns total, tips separately; profit uses
  `sale_items.unit_cost` snapshot (set by `SaleSyncService` from `products.cost`) and returns cost
  from returned quantity × original `sale_items.unit_cost`; `gross_profit = (sales subtotal -
  returns subtotal) - (sales cost - returns cost)`. Top products group by `product_uuid` with
  name/SKU snapshots; cashiers group by `cashier_uuid` snapshot (null => "Sin cajero"); cash
  sessions include open sessions with live expected amount; payment methods combine
  `sale_payments.method` and `credit_notes.refund_method`. Keep money/quantity fields formatted as
  decimal strings and preserve tenant isolation/filters. Historical `sale_items` before migration
  `2026_12_21_000005_add_unit_cost_to_sale_items_table` have `unit_cost = 0`.
  Advanced sections: `inventory` values current stock (filtered by branch via warehouses) as
  `quantity × products.cost`, counts low-stock warehouse rows (`min_quantity > 0 && quantity <=
  min_quantity`), and estimates `rotation = net cogs in period / current inventory value` (no
  historical inventory snapshots, so this is an approximation). `purchases` filters by
  `purchased_at` date range and warehouse branch; amounts sum received purchases separately from
  drafts/canceled, groups by supplier with paid/balance, and computes `accounts_payable_total =
  received_total - received_paid_total` from `purchase_payments`; `payments` lists payments dated
  within the range by `paid_at` and `purchases.rows` expose paid/balance/payment status. Workflows
  must not assume received purchases are unpaid. `ReportCsvExporter` produces UTF-8 BOM CSV
  sections (`summary`, `daily_sales`, `payment_methods`, `products`, `cashiers`, `cash_sessions`,
  `inventory`, `purchases`, `suppliers`, `purchase_payments`); `ReportSpreadsheetExporter` renders
  the same rows as SpreadsheetML 2003 `.xls` (Excel-compatible XML) via `GET
  /app/reports/export/{section}/{format?}` (`csv` default or `xls`) with the same filters and
  `reports.view`; text cells starting with formula characters are prefixed with `'`.
  `ReportSchedule`/`ReportScheduleRun` are tenant-owned; `/app/reports/schedule` (same
  `reports.view`, page `pages/tenant/reports/schedule.tsx`, linked from `/app/reports`) manages
  multiple schedules per tenant through `ReportScheduleManager` and `ReportScheduleService`.
  Each schedule has frequency `daily`/`weekly`/`monthly`, tenant-timezone send time, optional
  branch, owner inclusion + custom recipients (enabled schedules need at least one recipient),
  content `all`/`custom` sections and formats `csv`/`xls`. Automatic periods are previous day,
  previous Monday–Sunday week, or previous month. `ReportScheduleService` reuses `ReportService` and
  both exporters (multi-sheet SpreadsheetML for Excel, one CSV attachment per section) and queues
  `ScheduledReportMail` per recipient; owner emails resolve dynamically. Runs unique by
  `(tenant_id, report_schedule_id, period_key)` ensure idempotent scheduled sends (test runs use
  null period key) and record queued/failed history. `reports:send-scheduled` runs every minute with
  `withoutOverlapping` and skips inactive tenants. Adding a section requires updating
  `ReportScheduleService::SECTION_LABELS` as well as the exporters, reports page links and tests.
- Support chat lives at `/app/support` (`SupportController`, pages
  `pages/tenant/support/{index,show}.tsx`) behind `tenant.can:support.view` (available to all
  roles) and the platform inbox in Filament at `/admin/soporte`
  (`App\Filament\Pages\SupportInbox`, platform admins only). Models
  `SupportConversation`, `SupportMessage`, `SupportAttachment` and `SupportConversationRead` are
  tenant-owned; `SupportManager` is the only mutation path (create conversation, tenant/platform
  messages, attachments, read markers, assignment, status changes, AI processing) and
  `SupportConversationStatus` is `ai`/`open`/`pending`/`closed`. Messages are immutable with
  sender snapshots; attachments accept JPG/PNG/WebP/PDF up to 10 MB (max 3) on private local disk
  under `support/{tenant}/{conversation}` and downloads/previews go through
  `SupportAttachmentController` (owner tenant member or platform admin). Conversations are shared
  by the tenant; unread counts use per-user `last_read_message_id` markers; assignment and
  auto-assignment pick the least-loaded platform admin. `SupportAiResponder` calls an
  OpenAI-compatible Chat Completions endpoint configured by `SUPPORT_AI_*` (disabled without
  `SUPPORT_AI_ENABLED=true` + API key) with the guide in `resources/support/ai-guide.md`; the queued
  `GenerateSupportAiReply` job restores `TenantContext`, replies as `Asistente TiendaLEVA` when
  allowed, and escalates to a human (status `open`, `ai_enabled=false`, handoff AI message,
  auto-assign) on `needs_human`, explicit human keywords, invalid response, HTTP error or missing
  key. Human replies set `pending` and disable AI until an agent reactivates it. Real-time events
  `SupportMessageSent` (presence `support.conversation.{id}`) and `SupportConversationUpdated`
  (private `support.tenant.{tenantId}` + `support.platform`) are authorized in
  `routes/channels.php`; `app.blade.php` has the CSRF meta needed by Echo, and
  `config/filament.php` enables Filament Echo/Reverb + Livewire echo listeners for the inbox.
  There are no email notifications for support chat yet. Keep Echo/Realtime changes aligned with
  `SupportChatTest`, `SupportInboxTest` and the channel auth tests.
- Returns/credit notes pages are `pages/tenant/credit-notes/index.tsx` and `show.tsx`; the sale
  detail page (`pages/tenant/sales/show.tsx`) hosts the return form (quantities per returnable
  sale item, refund method, notes), lists existing credit notes, and shows per-line discounts,
  discount total, tip and total charged. Actions are gated by `returns.manage`; override methods by
  `canOverrideRefund`/`returns.refund_override`.
- Team page is `pages/tenant/team/index.tsx` (`/app/team`): list members, add by email/role/password,
  change role and remove with confirmation. It relies on shared `tenantPermissions`/`tenantRole`;
  owner rows are locked for admins and self rows are locked for everyone. Sidebar, dashboard quick
  links, catalog actions and sale review button are filtered with `useTenantPermissions()` — keep
  those checks in sync with route permissions and never rely on UI hiding for security.
- The POS PWA shell lives in `resources/js/pos/` (own Vite entry `resources/js/pos/main.tsx`, Blade
  `resources/views/pos.blade.php`, `App\Http\Controllers\Pos\PosShellController` at `/pos` behind
  `tenant.required`, no Inertia/Ziggy). `PosTerminal.tsx` is the shell holding the cart and
  adjustment expression/reason state across views, with right-hand icon rail `PosRail.tsx`
  (accessible labels/testids `pos-nav-dashboard/sell/products/sales`, plus queue/movement/returns/
  close-cash/lock/sync/fullscreen/unpair) and views `PosDashboardView.tsx` (today metrics from
  Dexie offline: sales, tickets, average, payment methods, expected cash, cash/cashier/sync/queue
  status, low stock, top products, recent sales; no costs/profit), `PosCartView.tsx` (Vender is the
  initial view after cashier unlock: wide cart cards with initials placeholder, stepper, delete,
  line discounts, held sales; right panel search/F2 dropdown, Tipo select preselecting
  PaymentModal initial method while keeping tips/mixed payments/keypad, summary with Subtotal/
  Impuestos/Ajuste/Total, calculator keypad for adjustment expression and optional reason, Cobrar/
  F4), `PosProductsView.tsx` (local read-only catalog search/category filter, stock/low-stock
  badges, click adds to cart and navigates to Vender, `pos-product-${sku}`) and `PosSalesView.tsx`
  (30-day local history merging receipts + outbox, folio/date/status/method/cashier filters,
  detail modal, reprint via `ReceiptModal`, return via `ReturnModal` optional `initialReceipt`,
  queued/rejected errors visible without duplicating `QueueModal`). `reporting.ts` builds local
  dashboard/history data. `PosSaleScreen.tsx` was removed in favor of these components. Local
  data is Dexie in `resources/js/pos/db.ts` keyed by
  UUID (catalog, stocks, `cashiers`, `outbox`, `receipts`, `meta`, `cash_events`, `credit_notes`,
  `return_outbox`, `cash_movements`, `product_images`), incremental pull in `resources/js/pos/sync.ts` (cursor
  advances only when `has_more=false`; applies `cashiers` bulkPut and `cashiers` tombstones),
  tax/cart math in `pricing.ts` (must match `SaleSyncService` and `CreditNoteManager`), sale flow
  in `sales.ts` (`ensureNumberingRange` preclaims a folio range on sync, `reserveNextFolio`,
  `queueSale`, `flushOutbox` with a single active flush merging sales/cash/movements/returns by
  `seq`, local stock update, `getPendingQueueSummary`), cash session logic in `cash.ts` (local
  expected subtracts pending/accepted cash refunds and adds local cash movement effects;
  `createLocalCashMovement`, `markCashMovementAccepted`/`Rejected`, `calculateCashMovementsTotal`,
  `cashMovementEffect` matches PHP `CashMovement::effectAmount`), cashier/PIN logic in
  `cashier.ts` (Web Crypto SHA-256 `${pin_salt}:${pin}`, `getPosCashiers`, active cashier in
  `meta` key `active_cashier`), returns logic in `returns.ts` (`getReturnedQuantities`,
  `createLocalReturn`, local stock restore on sync), and local maintenance in `maintenance.ts`
  (receipt retention 30 days, rejected receipt purge/discard,
  `requestPersistentStorage`/`getStorageStatus`).
  Components: `PosTerminal`, `PosRail`, `PosDashboardView`, `PosCartView`, `PosProductsView`,
  `PosSalesView`, `PaymentModal`, `ReceiptModal`, `NumericKeypad`, `PairingScreen`,
  `OpenCashSessionModal`, `CloseCashSessionModal`, `CashClosedSummaryModal`, `CashierUnlockModal`,
  `CashMovementModal`, `ReturnModal`, `QueueModal` (old `PosSaleScreen.tsx` removed).
  `PosCartView` and `PaymentModal` keep `initialMethod` from Vender's Tipo selector while preserving
  tip, cash received/change and multiple payment rows; `ReceiptModal` prints the adjustment line
  and reason; `ReturnModal` accepts optional `initialReceipt` (from Ventas detail) and shows the
  proportional adjustment share; held sales persist cart + adjustment expression/reason in
  `meta.held_sales`. Keep existing data-testids (`pos-product-${sku}`, `pos-pay-open`,
  `pos-payment-submit`, `pos-received-input`, `pos-change`, `pos-receipt`, `pos-queue-open`,
  `pos-cash-*`, `pos-cashier-*`, `pos-return-*`, etc.) and add new ones with `pos-` prefix. Product
  thumbnails from the sync payload (`image_thumb_url`/`image_version`) are fetched by
  `resources/js/pos/images.ts` with the device Bearer token, cached lazily in Dexie
  `product_images` (IntersectionObserver; LRU cap 300 entries / 20 MB; reconciled after sync and
  cleared on unpair/unauthorized) and rendered by `PosProductImage` in cart/products/search
  (initials placeholder if missing/failing; works offline after first view). E2E
  `pos-terminal.spec.ts` pairs with `terminalPairingCode`/`terminalDeviceName` (second POS device
  created/reset by `tests/e2e/prepare.php`), writes screenshots to `test-results/pos-*.png` and
  covers dashboard empty/full, navigation without losing cart, products add, adjustment keypad,
  offline queued adjusted sale, sales detail/reprint/return and expected cash; `pos-sale.spec.ts`
  adds products via the Vender search results (`pos-search-result-${sku}`).
  Held sales live in `meta` key `held_sales`; the active/closed cash session lives in `meta` key
  `cash_session` with `cash_events` queued in Dexie. The POS requires a selected cashier unlocked
  with PIN (re-locks on reload; header lets lock/change cashier) before opening cash or charging,
  and requires an open cash session before charging; sale payloads carry `cash_session_uuid` and
  `cashier_uuid`, cash events carry `cashier_uuid`, and receipts store the cashier name. Local
  expected cash = opening amount + cash payments of receipts/outbox entries - pending/accepted
  cash refunds + effects of non-rejected local `cash_movements` for that session. On load/pair it
  adopts the server's open `cash_session` when local state has none. Closed session summary blocks
  selling until a new session is opened; do not add a path that sells without an unlocked cashier
  and an open session. `CashMovementModal` creates movements offline, shows the session movement
  history and previews expected-after; `CloseCashSessionModal` shows the movements net separately
  from net cash sales. `QueueModal` lists pending/rejected cash movements; rejected movements stay
  local with their error. Cart lines support per-line discounts (`%`/`$` + reason)
  validated client-side against `meta.discounts`/cashier role and again server-side; payment modal
  manages optional tip (`PaymentSubmission.tipAmount`), validates payments against total+tip, and
  receipts store discount/tip snapshots. POS returns (`ReturnModal`) only accept synced local
  receipts, compute refunds with `calculateLine` using the line's proportional `discount_amount`
  (excluding tip), queue in `return_outbox`, and restore local stock after server acceptance; local
  returned quantities come from non-rejected `credit_notes` and refunds in cash reduce local
  expected cash. `flushOutbox` merges sales, cash events, cash movements and returns by `seq` so
  the server receives opened -> movements/sales/returns -> closed; cash events, movements and
  returns are idempotent by UUID. If `flushOutbox`
  fails after a sale/return was queued, the UI still shows the queued receipt/return (never keeps
  the cart/return form reusable), and rejected sales are stored as local `rejected` receipts with
  `rejection_errors` visible in `QueueModal`. App-level sync retries failures in the background
  with exponential backoff (5 s to 60 s), retries pending queues even after a failed action flush,
  and resets on success; keep `syncingRef`/the flush mutex so automatic and manual syncs do not
  overlap. The POS preclaims a numbering range while online so offline sales do not call
  `claimNumberRange`; unpairing clears `numbering_state`.
  Static PWA files live in `resources/pos/` (`manifest.webmanifest`, `sw.js`, `icon.svg`) and are
  served by `PosShellController` routes (`/pos/manifest.webmanifest`, `/pos/sw.js` with
  `Service-Worker-Allowed: /pos/`, `/pos/icon.svg`); never create a `public/pos` directory because
  it shadows the `/pos` route. SW scope is `/pos/`; it precaches the shell and Vite `/build/` assets
  found in the shell HTML and does not auto-activate updates. `main.tsx` dispatches
  `pos-update-available` for waiting workers and applies on `pos-apply-update`; do not reload on
  the first SW install. Server state is read through relative `/api/pos/*` calls with the device
  Bearer token. POS keyboard shortcuts: F2 search, F4 charge. The header exposes the queue modal and
  a fullscreen/kiosk-base toggle when supported.
- E2E specs live in `tests/e2e/specs/` (`playwright.config.ts`, `npm run test:e2e`); run
  `tests/e2e/prepare.php` first to write `tests/e2e/.state.json` (gitignored) and expect a running
  app (`E2E_BASE_URL`, default `http://127.0.0.1:8000`; main workflow is `composer dev`, Docker
  variant documented in README). Helpers live in `tests/e2e/support/`; `tests/e2e/auth.setup.ts`
  logs in once per role (`owner`, `admin`, `cashier`, `warehouse`, `platformAdmin`) plus `settings`,
  `locations`, `catalog`, `products`, `import`, `inventory`, `suppliers`, `purchases`,
  `documents`, `posDevices`, `support`, `team`, `teamAdmin`, `sales`, `salesCashier`, `returns`,
  `returnsCashier`, `cashSessions`, `cashSessionsCashier`, `reports`, `reportSchedules` and
  `initialCatalog`, and
  stores `storageState` in `tests/e2e/.auth/` (gitignored). `prepare.php` sets up the `pos-e2e`
  tenant, users/PINs (owner/cashier PIN `1234`), base branch/warehouses, catalog, a low-stock
  product, POS device code, a one-use password reset token, a separate `e2e-settings` tenant +
  owner for account/settings specs, an `e2e-locations` tenant + owner (baseline branch/warehouse
  default reset each run) for location CRUD specs, an `e2e-catalog` tenant + owner with
  categories/taxes cleared each run for catalog base specs, an `e2e-products` tenant + owner
  (products cleared each run, baseline category/tax/warehouse) for product specs, an `e2e-import`
  tenant + owner (products cleared each run, baseline category/tax/warehouse) for CSV import
  specs, an `e2e-inventory` tenant + owner (two warehouses and three baseline products/stocks
  recreated each run) for inventory/movement specs, an `e2e-suppliers` tenant + owner (baseline
  supplier with a fixture purchase plus product/warehouse) for supplier specs, an
  `e2e-purchases` tenant + owner (purchases/payments cleared, supplier fixtures, two products with
  reset baseline stock and 16% tax, warehouse) for purchase specs, an `e2e-documents` tenant +
  owner (documents/purchases/products cleared each run; supplier, category, 16% tax, warehouse and
  two baseline products with SKUs `FAC-001`/`FAC-002`) for supplier invoice specs, an
  `e2e-pos-devices` tenant + owner (POS number ranges cleared before devices, two branches with
  one warehouse each) for POS terminal management specs, an `e2e-support` tenant + owner
  (support conversations/attachment files cleared each run) for support chat specs, and an
  `e2e-team` tenant + owner/admin baseline members plus an existing non-member user (extra
  memberships deleted and baseline roles/PINs reset each run) for team specs, and an `e2e-sales`
  tenant + owner/cashier with two POS devices, two baseline products/stocks and two fixture sales
  pushed through `SaleSyncService` (one accepted with discount/tip/payments and one
  `needs_review` with totals/payment mismatches; sales, credit notes, ranges, devices and
  products are cleared and recreated each run) for sales specs, and an `e2e-returns` tenant +
  owner/cashier with a POS device, product/stock and three fixture sales pushed through
  `SaleSyncService` (card-only, cash-only and card-only for validation; credit notes, sales,
  ranges, devices and products cleared and recreated each run) for returns specs, and an
  `e2e-cash-sessions` tenant + owner/cashier with a product and two devices (closed session with
  one cash sale, four manual movements and a -5 difference; open session with one cash sale and
  one deposit; sessions, movements, sales, ranges, devices and products cleared and recreated each
  run) for cash-session specs, and an `e2e-reports` tenant + owner/cashier with two branches,
  two products/stocks (one low stock), two devices, a closed/open cash session, three fixture
  sales with discount/tip/mixed payments, a cash return, received/draft/canceled purchases from
  two suppliers and a purchase payment (all cleared and recreated each run; publishes fixture
  date range/branch ids) for reports specs, and an `e2e-report-schedules` tenant + owner with two
  branches and no schedules/runs at start (schedules/runs cleared each run) for scheduled-report
  specs, and an `e2e-initial-catalog` tenant + owner/PIN/device (products/categories/taxes
  cleared each run; two real seed items with stored images ensured) for the initial-catalog spec.
  `initial-catalog.spec.ts` loads two seed products from `/app/products/catalog`, captures prices,
  activates them, pairs the POS device and verifies stored images in Productos and cart (desktop +
  tablet screenshots) and again offline from the Dexie cache.
  Workspace/locations/catalog/
  products/import/inventory/suppliers/purchases/supplier-documents/pos-devices/support/team/sales/returns/cash-sessions/reports/report-schedules/initial-catalog/POS
  specs
  send
  `X-Tenant` as a
  local/testing
  shortcut and block service workers; auth/central/account/central-settings specs do not send
  `X-Tenant`. The supplier invoice spec (`specs/supplier-documents.spec.ts`) uploads CFDI XML
  (needs the queue worker running), verifies review totals/matching, edits/ignores/manual mapping,
  creates a product from a line without stock, saves drafts vs confirms+receives stock, handles
  duplicate documents, invalid XML failure and download/preview, unsupported file validation, and
  cashier/warehouse permissions; PDF/OCR/QR flows are not covered because local Tesseract/poppler/
  zbarimg binaries are unavailable. The pos-devices spec (`specs/pos-devices.spec.ts`) covers
  terminal creation with branch-filtered warehouse selector, one-time pairing code display,
  code regeneration/revocation with confirmation dialogs, duplicate/required validation, pairing
  an invalidated vs regenerated code in `/pos`, status updates to paired, and cashier/warehouse/
  admin permissions. The support spec (`specs/support.spec.ts`) covers tenant validation, a
  consultation with attached image and reply with PDF (authenticated download/preview), the
  Filament `/admin/soporte` inbox (search/status/assignment filters, unread counts, assignment and
  reply with attachment), tenant unread/sidebar badge + mark-read, closed/reopened conversation,
  cross-tenant conversation/attachment isolation, all tenant roles accessing support, and
  platform-admin-only inbox access (AI disabled by default locally). The team spec
  (`specs/team.spec.ts`) covers member form validation (native email validity + server messages),
  adding new and existing users, duplicate member rejection, role changes, POS PIN setup/disabled
  state by role, delete confirmation, owner self/last-owner UI locks, adding/managing another
  owner, admin restrictions (no owner option, owners untouchable, non-owner CRUD), and
  cashier/warehouse 403/sidebar hiding. The sales spec (`specs/sales.spec.ts`) covers the history
  table and review banner, filters by status/device/date, accepted-sale detail (discount, tip,
  mixed payments, notes, return form with override methods), cashier access with original payment
  methods and no review override, warehouse 403, and a `needs_review` detail/review flow
  (fixed known issue #3: React receives `review_reasons` objects and `reviewReasonLabel` now
  supports structured objects). The returns spec
  (`specs/returns.spec.ts`) covers browser max-quantity validation without creating a credit
  note, the empty credit-notes list, original-method restriction for cashiers vs owner override
  methods, warehouse 403/sidebar hiding, and a full owner partial-return flow (fixed known issue
  #4: credit-note index/show no longer eager-load the invalid `cashier:id,name` membership
  relation). The cash-sessions spec
  (`specs/cash-sessions.spec.ts`) covers the session history with open/closed rows, expected/
  counted/difference amounts and opened/closed-by names, filters by status/device/date, closed
  session detail (audit cards, notes, four movement types and their signed effects, linked sale),
  open session detail (live expected amount, no closing data), cashier read access and warehouse
  403/sidebar hiding. The reports spec (`specs/reports.spec.ts`) covers KPI cards, sales summary,
  payment methods, daily sales, top products, cashier and cash-session reports, valued inventory/
  low stock/rotation, purchases/payables, supplier totals and supplier payments; branch and date
  range filters plus reset and empty-period messages; CSV/XLS export links with BOM, content
  headers, filenames and filtered data (plus 404 for unknown section/format); cashier/warehouse
  403 and sidebar hiding. The report-schedules spec (`specs/report-schedules.spec.ts`) covers
  empty state, frequency-dependent fields, recipient chip validation/removal, required name and
  recipient rules, creating monthly custom schedules with branch/sections/formats, editing
  frequency/recipients/branch/content/formats, test-send confirmation/queue run history,
  delete confirmation, and cashier/warehouse 403; the custom-sections validation test now
  passes (fixed known issue #5: `SaveReportScheduleRequest` provides the `sections.required`
  message and `lang/es/validation.php` exists). The POS spec
  (`specs/pos-sale.spec.ts`) selects the cashier, unlocks with PIN, opens
  a cash session (fondo 500), sells, registers a partial return from the receipt folio, then goes
  offline to queue another sale and verifies automatic sync when reconnecting (Playwright blocks
  the service worker, so this tests the loaded SPA/IndexedDB path, not offline reload). If an E2E
  test finds a bug, leave it failing and document it in `docs/e2e-known-issues.md` instead of
  fixing it in the same tanda. Playwright is not part of CI yet.
- Supplier invoice pages live in `pages/tenant/supplier-documents/` (`index`, `create`, `show`);
  the create page has optional QR scan (uses `ocrEnabled`/`qrEnabled` props) and the review page
  shows an inline PDF/image preview, a create-product dialog per line, and uses `useForm`
  `transform()` to submit `receive` correctly.
- POS terminal management lives in `pages/tenant/pos-devices/index.tsx` (linked from the sidebar);
  it creates devices, shows the one-time pairing code, and exposes regenerate-code/revoke actions.
- Tenant flash messages are rendered by `components/flash-messages.tsx` inside `TenantLayout`.
- `@/` maps to `resources/js` (tsconfig `paths`). Ziggy's `route()` is global via `@routes`.
- Vite config is `vite.config.js` (there is no `.ts` config). Entries are `resources/js/app.tsx`
  (Inertia) and `resources/js/pos/main.tsx` (POS shell).
- UI primitives are shadcn-style components under `resources/js/components/ui`; Tailwind 4 is wired
  through `@tailwindcss/vite`.
- Dark mode is the default fallback (`use-appearance.tsx` returns `dark`, not `system`).
- Echo is configured once in `app.tsx` with `@laravel/echo-react` + Reverb on port 8080.
- Inertia `useForm<T>` requires a `FormDataType`-compatible shape; auth forms use an index signature.
  Keep it when editing those forms.
- SSR is scaffolded (`ssr.jsx`, `build:ssr`) but **not wired**; do not assume server rendering.
- Use `composer dev` for development. Running only `php artisan serve` skips Vite and Reverb.

## Platform admin (Filament)

- Panel is `/admin`, built with Filament **4.17.1 pinned** (fixes security advisories; do not downgrade).
- Access is gated by `User::canAccessPanel()` → `is_platform_admin`; regular users must get 403.
- Resources/pages/widgets are auto-discovered under `app/Filament/`.
- Filament UI is Livewire/Blade, **not** React/Inertia; don't try to style it from `resources/js`.
- Published Filament assets (`public/css|fonts|js/filament`) are gitignored. `composer install` runs
  `filament:upgrade`; deploys should run `php artisan filament:assets`.

## Environment & data

- Local DB is MariaDB in Docker at `127.0.0.1:3306` (user/password `root`, database `tiendaleva`), per
  `.env.example`. Tests use SQLite `:memory:` (`phpunit.xml`), so they do not need MariaDB.
- Local cache/queue/sessions use the database; **do not assume Redis is running**. Mail uses local
  SMTP at `127.0.0.1:1025` (tests use the `array` driver). Queued mail needs the queue worker.
- Seeded accounts (password `password`): `admin@tiendaleva.test` (platform admin) and
  `dueno@tiendaleva.test` (owner of the `demo` tenant). The seeder is idempotent and creates the
  `basico` plan plus the demo trial subscription.
- Dev URLs: `http://localhost:8000`, demo store `http://demo.localhost:8000`, admin `/admin`.
- New user-facing copy should be Spanish. The register screen and dashboard are Spanish; login,
  password-reset and settings screens are still English from the starter kit.

## Testing facts

- PHPUnit 11 classes only; no Pest helpers.
- Feature tests use `RefreshDatabase`.
- Tests always run on SQLite in memory: `tests/bootstrap.php` forces the env before Laravel loads
  `.env`, and `.env.testing` mirrors the config. Do not switch tests to MySQL or remove the bootstrap.
- `PlatformAdminAccessTest` renders Filament pages and is the slowest test (~20s locally); keep it.
- Filament table actions are exercised with Livewire in `tests/Feature/Platform/TenantActionsTest.php`.
- Mail templates are rendered in `BillingMailTest`; keep that test when editing Blade mail views.
- Tenant workspace access, provisioning and branch isolation are covered in
  `TenantWorkspaceTest`, `TenantProvisionerTest` and `BranchIsolationTest`.
- Package 1 single-store experience is covered in `PackageExperienceTest`: seeder matrix and legacy
  features, `limit_overrides` above/below/unlimited/reset with tenant isolation, Filament
  «Límites personalizados» audit + reset, `/dashboard` gating (owner/cashier/multi-store/platform
  admin/no-store/suspended), login/verification handoff to tenant `/app` and suspended
  subscription landing, server-side blocking of `/app/locations` and advanced/scheduled reports,
  owner-only `/app/suscripcion` usage, manual cancel at period end + scheduler suspension, Stripe
  portal callback to `/app/suscripcion`, and the 2,000-item initial catalog import under the 5,000
  product limit. New auth/settings tests follow the signed handoff via `TestCase::assertTenantHandoff`.
- Catalog behavior (initial stock, tenant scoping, SKU/barcode uniqueness, search, CRUD) is covered
  in `TenantCatalogTest`. CSV catalog import (preview create/update/errors, confirm creating and
  updating products, initial stock via `StockManager`, warehouse requirement, malformed files,
  cross-tenant isolation) is covered in `TenantCatalogImportTest`.
- Seed catalog/images and initial tenant catalog are covered by `SeedCatalogTest` (idempotent CSV
  import with text barcodes, shared catalog browse/selection, duplicate skip without touching
  price/stock, plan limit, price capture/activation + initial stock via `StockManager`, cross-tenant
  isolation, `Http::fake` image success/failure/disallowed host/retry, POS sync image URL, tenant
  image upload/replace/remove and zero-price activation rejection) and `SeedCatalogAdminTest`
  (Filament stats widget + retry-failed action). The POS image cache/`PosProductImage` has no unit
  harness; keep `tsc` + build green and update `tests/e2e/specs/initial-catalog.spec.ts` (catalog
  load → price capture → active products → POS images cart/products online and offline, screenshots
  in `test-results/catalogo-*.png` and `captura-precios-*.png`). Local seed commands:
  `php artisan seed-catalog:import`, `seed-catalog:download-images`, `seed-catalog:stats`.
- Product import lives at `/app/products/import` (`ProductImportController` +
  `App\Services\Catalog\CatalogImportService`): uploads go to the private local disk under
  `imports/{tenant_id}/{uuid}.csv`, preview/confirm validate tenant refs and only valid rows are
  imported; existing SKUs update product fields without touching stock; new products get initial
  stock only through `StockManager::recordInitial`. Categories/taxes match by exact name within the
  tenant; max 1000 rows / 2 MB; the upload file is deleted after confirm or malformed preview.
- Inventory behavior (adjustments, transfers, insufficient stock, low-stock filter, movements,
  tenant scoping) is covered in `TenantInventoryTest`.
- Branch/warehouse management is covered in `TenantLocationsTest`.
- Purchases (totals, editing drafts, document dedup, date filters, receiving into stock, double
  receive, cancel, cross-tenant refs, supplier deletion) are covered in `TenantPurchaseTest`.
- Supplier payments (partial/full payments and balance on the purchase detail, positive amount,
  method/date validation, no overpayment, only received purchases, purchasing permission and
  cross-tenant isolation) are covered in `PurchasePaymentTest`.
- Supplier invoice/ticket XML extraction, OCR for image/PDF with text/scanned PDF fallback, QR prefill/
  fallback, Tesseract config toggle, product creation from review, matching/mappings, review
  confirmation (draft and receive), duplicate document handling, failures, preview and tenant
  isolation are covered in `TenantSupplierDocumentTest`; cloud/AI drivers are covered with
  `Http::fake` in `TenantSupplierDocumentCloudOcrTest`. Ticket-specific parsing/preprocessor/PSM
  retry/supplier-by-name/confirm-receive are covered in `SupplierTicketOcrTest` using transcribed
  text fixtures; real photos stay in ignored `storage/app/private/samples`. OCR/QR tests use
  `FakeOcrProcessRunner` so CI does not need Tesseract/poppler/zbarimg binaries or API keys.
- Sync UUID/tombstone/cursor behavior is covered in `SyncMetadataTest`; POS pairing UI/API, bearer
  auth, expiry, revoke/regenerate and tenant isolation are covered in `PosDevicePairingTest`;
  incremental pull, tombstones, resource filtering, pagination/has_more, cursor validation and
  tenant isolation are covered in `PosSyncPullTest`; numbering ranges, sale push/idempotency,
  server totals, oversell/`needs_review` policy, rejections and tenant isolation are covered in
  `PosSaleSyncTest`; cash session open/duplicate/second-open rejection, sale linkage, expected/
  counted/difference close math, closed-session sale rejection, `/api/pos/me` cash session,
  backoffice listing/filters and tenant isolation are covered in `PosCashSessionTest`. Manual cash
  movements (deposit/withdrawal/adjustment expected math, idempotency, validation, open/closed
  session rules, device/tenant isolation, backoffice movement detail and open-session report
  expected) are covered in `CashMovementTest`. The POS offline cash flow (`resources/js/pos/cash.ts`,
  `flushOutbox` ordering, modals) has no unit test harness; keep `npx tsc --noEmit` + build green
  and update the manual E2E when changing it.
- Roles/permissions/team are covered in `TenantTeamManagementTest`: team page + adding new/existing
  users, validation/duplicates, admin vs owner restrictions, self/last-owner guards, module route
  permissions for cashier/warehouse/admin/platform admin, shared `tenantRole`/`tenantPermissions`,
  and cross-tenant membership isolation. Update the permission matrix tests when adding routes or
  roles.
- POS cashier/PIN/attribution is covered in `PosCashierTest`: PIN hashing/validation and role
  restriction, `cashiers` pull payloads + deletion tombstones, sale push attribution and invalid
  cashier rejection, cash session opener/closer snapshots and backoffice display. The POS offline
  PIN modal/verification (`resources/js/pos/cashier.ts`, `CashierUnlockModal`) has no unit harness;
  keep `tsc` + build green and update the manual E2E when changing it.
- Returns/credit notes are covered in `CreditNoteTest`: partial returns and over-return rejection,
  server-side tax/total recompute, `StockManager::recordReturn` movements, backoffice list/show,
  refund method override permissions, POS idempotent return push, cashier attribution, cash session
  expected subtraction for cash refunds, closed-session rejection and tenant isolation. The POS
  offline `ReturnModal`/`returns.ts` flow has no unit harness; keep `tsc` + build green and update
  the manual E2E when changing it.
- Line discounts and tips are covered in `DiscountTipTest`: server re-computation of percent
  discounts and tip, payment mismatch against total+tip, cashier limit vs owner override, rejected
  discount without cashier/invalid values, handshake `discounts.cashier_limit_percent`, and credit
  note refunds using proportional discounted line totals while excluding tip. Account adjustment
  is covered in `SaleAdjustmentTest`: positive/negative/idempotent/legacy-zero push, non-numeric
  and negative-total rejection, cashier limit vs owner unlimited, prorated returns with
  `adjustment_amount` reconciling to sale total, cash expected with adjusted payments/refunds,
  backoffice sale/credit-note display and report summary adjustment totals. The POS discount
  editor/PaymentModal tip/receipt math and the new terminal views have no unit harness; keep
  `tsc` + build green and update `pos-sale.spec.ts` / `pos-terminal.spec.ts` when changing them.
- Offline hardening (4C: retries/backoff, queue modal, persistent storage, SW update banner,
  preclaimed numbering ranges) has no Vitest harness; keep `tsc` + build green and update the
  manual Playwright POS spec when changing it. `PosShellTest` still covers shell/manifest/SW route
  headers.
- Basic reports (5A) are covered in `TenantReportsTest`: sales/returns/tips aggregation, profit
  using `unit_cost` snapshots, top products with returns, cashier grouping, payment methods, open
  vs closed cash sessions, date/branch filters and cross-tenant isolation. `PosSaleSyncTest`
  asserts the `unit_cost` snapshot on push and `TenantTeamManagementTest` checks report and export
  route permissions (owner/admin allowed, cashier/warehouse forbidden). Advanced reports/exports
  are covered in `TenantAdvancedReportsTest`: inventory valuation/low stock/estimated rotation,
  purchases/suppliers with real payments/AP and payment listing, date and branch filters,
  cross-tenant isolation, UTF-8 CSV downloads for several sections, `.xls` SpreadsheetML download,
  and unknown section/format 404. Scheduled reports are covered in `ReportScheduleTest`: multiple
  schedule CRUD/validation, report permission checks and cross-tenant isolation, test sends with
  dynamic owner/custom recipients and CSV/Excel attachments, daily/weekly/monthly automatic periods
  in tenant timezone, owner email opt-out, and idempotent command sends. Real-time support chat is
  covered in `SupportChatTest`: conversation creation with attachments, validation, unread/read
  markers, tenant isolation and attachment authorization, AI first-line replies with
  `Http::fake`, keyword/model/failure escalation, auto-assignment and channel authorization
  (tenant vs other tenant vs platform admin). `SupportInboxTest` covers the Filament
  `/admin/soporte` page: platform-admin-only access, listing conversations across tenants,
  reading, replying with attachments, assignment, status changes, filters and AI reactivation.
  Frontend quality gate is `tsc` + `npm run build` only; ESLint/Prettier are not enforced by CI.

## Architecture guardrails

- The planned POS is a **standalone PWA at `/pos`** with its own service worker and IndexedDB, not an
  Inertia page. Don't entangle the backoffice with offline storage. Read `docs/sync-contract.md`
  before adding sales UI/PWA sync logic or changing sync payloads; pull is in `PosSyncService`,
  push/numbering in `SaleSyncService`/`PosNumberingService`, and sync payloads use UUIDs, not
  numeric IDs.
- POS terminals authenticate with per-device Bearer tokens issued by one-time pairing codes; never
  trust tenant/device IDs from request bodies and never return token/code values in API responses
  except the `pair` response. Keep HMAC hashing via `PosDeviceManager::hashSecret`.
- Stock movements are append-only; initial stock, adjustments, transfers, purchases and sales
  (`StockManager::recordSale`, type `sale`, negative quantity, reference `Sale`) are created by
  `StockManager`. Never mutate stock directly. Sale push is idempotent by client `uuid`; retries
  return `duplicate` without creating another sale or movement, and oversold sales are recorded
  with negative stock plus `needs_review` per the documented offline policy.
- Purchase receiving is idempotent only by status check (`draft` -> `received`); do not add a second
  path that increments stock for a received purchase. Supplier payments go through
  `PurchasePaymentManager` with row locking and remaining-balance validation; never write
  `purchase_payments` ad hoc from controllers or mutate paid totals without payments.
- Supplier ticket/invoice OCR/QR must stay behind `InvoiceExtractor`/`ProcessRunner`; never interpolate user
  input into shell commands and do not make tests depend on real Tesseract/poppler/zbarimg binaries
  or external credentials. Ticket photos are private tenant files; preprocessing (crop, blue-ink
  removal, grayscale/upscale) runs in `ImagePreprocessor` and must fall back safely on invalid
  images. Cloud/AI drivers stay disabled by default unless env toggles and keys are
  set; QR never downloads arbitrary URLs. Creating a product from a review line must not create stock
  or movements.
- Support chat mutations must go through `SupportManager`: tenant/platform messages, attachments,
  read markers, status changes, assignment and AI processing. Messages are immutable append-only
  audit rows with sender snapshots; attachments stay on private disk and are never exposed through
  public URLs. AI is first-line only: never let it mutate business data or auto-answer after a human
  takes over (`ai_enabled=false`) unless a platform admin explicitly reactivates it. If AI is
  unavailable/fails or asks for human help, always escalate to `open` with an AI handoff message and
  auto-assigned admin. Broadcast authorization in `routes/channels.php` must keep tenant isolation:
  private tenant channels require membership + `support.view`, platform channels require
  `is_platform_admin`, and conversation presence channels allow only members of that conversation's
  tenant or platform admins. API keys stay server-side in `SUPPORT_AI_*` config and tests use
  `Http::fake` (no real provider calls).
- Product delete is a hard delete, but it is blocked when the product has stock movements (the
  inventory history is append-only); deactivate it instead. Without stock history it cascades its
  stock row; purchase items keep snapshots. Consider soft deletes once sales exist.
- Tenant routes are protected by `tenant.required` + `tenant.member` + per-route
  `tenant.can:<permission>`. Don't add `/app` module routes without a permission, and use
  `TenantAccess`/`MembershipRole` instead of hardcoding role strings in controllers. Team changes
  must go through `TeamManager` (owner/self/last-owner guards); never create ad hoc memberships in
  controllers. Platform admins bypass membership and permission checks.
- Cashier attribution comes from the device-authenticated payload (`cashier_uuid`), never from a
  listener/session user: resolve and validate it with `PosCashierResolver` (same tenant, role can
  operate POS), snapshot the name on the sale/session so history survives membership deletion, and
  keep `Membership::syncResource()` as `cashiers`. Never expose or log plaintext PINs; the pulled
  `pin_hash` is only for local POS shift lock/unlock.
- Returns must go through `CreditNoteManager`; never create credit notes or restock returned items
  ad hoc. Stock restoration only uses `StockManager::recordReturn` and movements stay append-only.
  Always compute refunds from original sale snapshots, enforce cumulative returned quantity per
  sale item, and enforce the original-method/override rule. Credit notes are immutable audit
  documents; never delete them or mutate their totals. Cash refunds linked to a cash session must
  continue subtracting from `CashSessionManager::expectedAmount` and the POS local expected cash.
- Keep tenant isolation tests and Filament access tests passing when adding modules.
