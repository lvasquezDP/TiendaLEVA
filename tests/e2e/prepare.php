<?php

/**
 * Prepara datos deterministas para las pruebas Playwright y publica un JSON
 * en stdout con el estado que consumen los tests (`tests/e2e/.state.json`).
 *
 * Uso local (composer dev):
 *   php tests/e2e/prepare.php > tests/e2e/.state.json
 *
 * Uso con Docker:
 *   docker compose exec -T app php tests/e2e/prepare.php > tests/e2e/.state.json
 */

use App\Models\CashSession;
use App\Models\Plan;
use App\Models\SeedCatalogItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\Inventory\StockManager;
use App\Services\Pos\CashSessionManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Pos\PosNumberingService;
use App\Services\Pos\SaleSyncService;
use App\Services\Purchasing\PurchaseManager;
use App\Services\Purchasing\PurchasePaymentManager;
use App\Services\Sales\CreditNoteManager;
use App\Services\Tenancy\TenantProvisioner;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$runId = strtolower(Str::random(8));
$password = 'password';

$plan = Plan::query()->updateOrCreate(
    ['slug' => 'basico'],
    [
        'name' => 'Plan Básico',
        'price' => 0,
        'currency' => 'MXN',
        'interval' => 'monthly',
        'description' => 'Plan inicial. Edita el precio y las condiciones desde /admin.',
        'is_active' => true,
    ],
);

$platformAdmin = User::query()->updateOrCreate(
    ['email' => 'admin@tiendaleva.test'],
    [
        'name' => 'Platform Admin',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => true,
    ],
);

$slug = 'pos-e2e';

$tenant = Tenant::query()->updateOrCreate(
    ['slug' => $slug],
    [
        'name' => 'Tienda E2E',
        'domain' => 'pos-e2e.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

$ensureMember = function (string $email, string $name, string $role, ?string $pin = null) use ($tenant, $password): User {
    $user = User::query()->updateOrCreate(
        ['email' => $email],
        [
            'name' => $name,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
            'is_platform_admin' => false,
        ],
    );

    $membership = $tenant->memberships()->updateOrCreate(
        ['user_id' => $user->id],
        ['role' => $role],
    );

    if ($pin !== null) {
        $pinSalt = Str::random(32);

        $membership->update([
            'uuid' => $membership->uuid ?: (string) Str::uuid(),
            'pos_pin_salt' => $pinSalt,
            'pos_pin_hash' => hash('sha256', $pinSalt.':'.$pin),
            'pos_pin_set_at' => now(),
        ]);
    } else {
        $membership->update([
            'uuid' => $membership->uuid ?: (string) Str::uuid(),
            'pos_pin_salt' => null,
            'pos_pin_hash' => null,
            'pos_pin_set_at' => null,
        ]);
    }

    return $user;
};

$owner = $ensureMember('e2e-owner@tiendaleva.test', 'Dueño E2E', 'owner', '1234');
$tenantAdmin = $ensureMember('e2e-admin@tiendaleva.test', 'Administrador E2E', 'admin');
$cashier = $ensureMember('e2e-cashier@tiendaleva.test', 'Cajera E2E', 'cashier', '1234');
$warehouseUser = $ensureMember('e2e-warehouse@tiendaleva.test', 'Almacén E2E', 'warehouse');

$resetUser = User::query()->updateOrCreate(
    ['email' => 'e2e-reset@tiendaleva.test'],
    [
        'name' => 'Usuario Reset E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$resetToken = Password::broker()->createToken($resetUser);

$settingsUser = User::query()->updateOrCreate(
    ['email' => 'e2e-settings@tiendaleva.test'],
    [
        'name' => 'Usuario Ajustes E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$settingsTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-settings'],
    [
        'name' => 'Tienda Ajustes E2E',
        'domain' => 'e2e-settings.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($settingsTenant);
app(SubscriptionManager::class)->startTrial($settingsTenant, $plan);

$settingsTenant->memberships()->updateOrCreate(
    ['user_id' => $settingsUser->id],
    ['role' => 'owner'],
);

$settingsTenant->settings()->updateOrCreate(
    ['key' => 'receipt.footer'],
    ['value' => ['text' => 'Gracias por su compra E2E']],
);

$locationsUser = User::query()->updateOrCreate(
    ['email' => 'e2e-locations@tiendaleva.test'],
    [
        'name' => 'Usuario Ubicaciones E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$locationsTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-locations'],
    [
        'name' => 'Tienda Ubicaciones E2E',
        'domain' => 'e2e-locations.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($locationsTenant);
app(SubscriptionManager::class)->startTrial($locationsTenant, $plan);

$locationsTenant->memberships()->updateOrCreate(
    ['user_id' => $locationsUser->id],
    ['role' => 'owner'],
);

$locationsBranch = $locationsTenant->branches()->updateOrCreate(
    ['name' => 'Sucursal principal'],
    ['address' => null, 'phone' => null, 'is_active' => true],
);

$locationsTenant->warehouses()->get()->each(function ($warehouse): void {
    if ($warehouse->is_default) {
        $warehouse->update(['is_default' => false]);
    }
});

$locationsTenant->warehouses()->updateOrCreate(
    ['branch_id' => $locationsBranch->id, 'name' => 'Almacén principal'],
    ['code' => null, 'is_default' => true],
);

$catalogUser = User::query()->updateOrCreate(
    ['email' => 'e2e-catalog@tiendaleva.test'],
    [
        'name' => 'Usuario Catálogo E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$catalogTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-catalog'],
    [
        'name' => 'Tienda Catálogo E2E',
        'domain' => 'e2e-catalog.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($catalogTenant);
app(SubscriptionManager::class)->startTrial($catalogTenant, $plan);

$catalogTenant->memberships()->updateOrCreate(
    ['user_id' => $catalogUser->id],
    ['role' => 'owner'],
);

$catalogTenant->categories()->get()->each->delete();
$catalogTenant->taxes()->get()->each->delete();

// Catálogo semilla + tienda dedicada al flujo de carga inicial y captura de precios.
$seedImageBytes = function (string $label): string {
    $image = imagecreatetruecolor(160, 160);
    $background = imagecolorallocate($image, 240, 244, 248);
    $accent = imagecolorallocate($image, 22, 163, 74);
    imagefill($image, 0, 0, $background);
    imagefilledrectangle($image, 0, 0, 160, 36, $accent);
    $textColor = imagecolorallocate($image, 20, 20, 20);
    imagestring($image, 2, 12, 70, $label, $textColor);
    ob_start();
    imagejpeg($image, null, 82);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
};

$initialCatalogSeed = [
    [
        'barcode' => '7503000438543',
        'name' => 'jugo uva',
        'brand' => '19 hermanos',
        'presentation' => '1 litro',
        'category' => 'Bebidas',
        'unit' => 'pieza',
        'image_url' => 'https://images.openfoodfacts.org/images/products/750/300/043/8543/front_es.7.400.jpg',
        'source' => 'open_food_facts',
        'source_url' => 'https://mx.openfoodfacts.org/producto/7503000438543',
        'completeness' => 0.79,
        'scans' => 1,
        'label' => 'JUGO UVA',
    ],
    [
        'barcode' => '7503008669055',
        'name' => 'Alimento Líquido de Coco',
        'brand' => 'A de Coco',
        'presentation' => '1 l',
        'category' => 'Bebidas',
        'unit' => 'pieza',
        'image_url' => 'https://images.openfoodfacts.org/images/products/750/300/866/9055/front_en.24.400.jpg',
        'source' => 'open_food_facts',
        'source_url' => 'https://world-en.openfoodfacts.org/product/7503008669055',
        'completeness' => 1.00,
        'scans' => 6,
        'label' => 'COCO 1L',
    ],
];

foreach ($initialCatalogSeed as $seedDefinition) {
    $item = SeedCatalogItem::query()->where('barcode', $seedDefinition['barcode'])->first();

    $metadata = [
        'name' => $seedDefinition['name'],
        'brand' => $seedDefinition['brand'],
        'presentation' => $seedDefinition['presentation'],
        'category' => $seedDefinition['category'],
        'unit' => $seedDefinition['unit'],
        'image_url' => $seedDefinition['image_url'],
        'source' => $seedDefinition['source'],
        'source_url' => $seedDefinition['source_url'],
        'completeness' => $seedDefinition['completeness'],
        'scans' => $seedDefinition['scans'],
    ];

    if (! $item instanceof SeedCatalogItem) {
        $item = SeedCatalogItem::query()->create($metadata + [
            'barcode' => $seedDefinition['barcode'],
            'image_status' => SeedCatalogItem::IMAGE_PENDING,
        ]);
    } elseif (! $item->source) {
        $item->fill($metadata)->save();
    }

    $disk = Storage::disk('local');
    $hasDownloadedImage = $item->image_status === SeedCatalogItem::IMAGE_DOWNLOADED
        && is_string($item->image_path)
        && $disk->exists($item->image_path)
        && is_string($item->image_thumb_path)
        && $disk->exists($item->image_thumb_path);

    if (! $hasDownloadedImage) {
        $imagePath = "seed-catalog/images/{$seedDefinition['barcode']}.jpg";
        $thumbPath = "seed-catalog/thumbs/{$seedDefinition['barcode']}.jpg";
        $imageBytes = $seedImageBytes($seedDefinition['label']);
        $thumbBytes = $seedImageBytes($seedDefinition['label']);
        $disk->put($imagePath, $imageBytes);
        $disk->put($thumbPath, $thumbBytes);
        $item->update([
            'image_path' => $imagePath,
            'image_thumb_path' => $thumbPath,
            'image_checksum' => hash('sha256', $imageBytes),
            'image_status' => SeedCatalogItem::IMAGE_DOWNLOADED,
            'image_error' => null,
            'image_size_bytes' => strlen($imageBytes) + strlen($thumbBytes),
            'image_fetched_at' => now(),
        ]);
    }
}

$initialCatalogUser = User::query()->updateOrCreate(
    ['email' => 'e2e-initial-catalog@tiendaleva.test'],
    [
        'name' => 'Dueño Catálogo Semilla E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$initialCatalogTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-initial-catalog'],
    [
        'name' => 'Tienda Catálogo Semilla E2E',
        'domain' => 'e2e-initial-catalog.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($initialCatalogTenant);
app(SubscriptionManager::class)->startTrial($initialCatalogTenant, $plan);
$initialCatalogMembership = $initialCatalogTenant->memberships()->updateOrCreate(
    ['user_id' => $initialCatalogUser->id],
    ['role' => 'owner'],
);
$initialCatalogPinSalt = Str::random(32);
$initialCatalogMembership->update([
    'uuid' => $initialCatalogMembership->uuid ?: (string) Str::uuid(),
    'pos_pin_salt' => $initialCatalogPinSalt,
    'pos_pin_hash' => hash('sha256', $initialCatalogPinSalt.':1234'),
    'pos_pin_set_at' => now(),
]);

$initialCatalogTenant->products()->get()->each->delete();
$initialCatalogTenant->categories()->get()->each->delete();
$initialCatalogTenant->taxes()->get()->each->delete();

$initialCatalogTax = $initialCatalogTenant->taxes()->create([
    'name' => 'IVA 16% Catálogo E2E',
    'rate' => 16,
    'is_included' => false,
    'is_active' => true,
]);

$initialCatalogBranch = $initialCatalogTenant->branches()->orderBy('id')->firstOrFail();
$initialCatalogWarehouse = $initialCatalogTenant->warehouses()->orderBy('id')->firstOrFail();
$initialCatalogDeviceName = 'Caja Catálogo Semilla E2E';
$initialCatalogDeviceManager = app(PosDeviceManager::class);
$existingInitialCatalogDevice = $initialCatalogTenant->posDevices()->where('name', $initialCatalogDeviceName)->first();
$initialCatalogDevicePairing = $existingInitialCatalogDevice !== null
    ? ['device' => $existingInitialCatalogDevice, 'code' => $initialCatalogDeviceManager->refreshPairingCode($existingInitialCatalogDevice)]
    : $initialCatalogDeviceManager->create($initialCatalogTenant, $initialCatalogBranch, $initialCatalogWarehouse, $initialCatalogDeviceName);
$initialCatalogDevice = $initialCatalogDevicePairing['device'];
$initialCatalogPairingCode = $initialCatalogDevicePairing['code'];

$initialCatalogCashSessionManager = app(CashSessionManager::class);
CashSession::query()
    ->where('tenant_id', $initialCatalogTenant->id)
    ->where('pos_device_id', $initialCatalogDevice->id)
    ->where('status', 'open')
    ->get()
    ->each(function (CashSession $session) use ($initialCatalogCashSessionManager, $initialCatalogDevice): void {
        $initialCatalogCashSessionManager->push($initialCatalogDevice, [[
            'uuid' => $session->uuid,
            'type' => 'closed',
            'counted_amount' => 0,
            'notes' => 'Cierre automático E2E',
            'closed_at' => now()->toIso8601String(),
        ]]);
    });

$productsUser = User::query()->updateOrCreate(
    ['email' => 'e2e-products@tiendaleva.test'],
    [
        'name' => 'Usuario Productos E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$productsTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-products'],
    [
        'name' => 'Tienda Productos E2E',
        'domain' => 'e2e-products.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($productsTenant);
app(SubscriptionManager::class)->startTrial($productsTenant, $plan);

$productsTenant->memberships()->updateOrCreate(
    ['user_id' => $productsUser->id],
    ['role' => 'owner'],
);

$productsTenant->products()->get()->each->delete();

$productsCategory = $productsTenant->categories()->updateOrCreate(
    ['name' => 'Bebidas Productos E2E'],
    ['is_active' => true],
);

$productsTax = $productsTenant->taxes()->updateOrCreate(
    ['name' => 'IVA Productos E2E'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$productsWarehouse = $productsTenant->warehouses()->where('is_default', true)->first()
    ?? $productsTenant->warehouses()->orderBy('id')->firstOrFail();

$importUser = User::query()->updateOrCreate(
    ['email' => 'e2e-import@tiendaleva.test'],
    [
        'name' => 'Usuario Importación E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$importTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-import'],
    [
        'name' => 'Tienda Importación E2E',
        'domain' => 'e2e-import.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($importTenant);
app(SubscriptionManager::class)->startTrial($importTenant, $plan);

$importTenant->memberships()->updateOrCreate(
    ['user_id' => $importUser->id],
    ['role' => 'owner'],
);

$importTenant->products()->get()->each->delete();

$importCategory = $importTenant->categories()->updateOrCreate(
    ['name' => 'Bebidas Import E2E'],
    ['is_active' => true],
);

$importTax = $importTenant->taxes()->updateOrCreate(
    ['name' => 'IVA Import E2E'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$importWarehouse = $importTenant->warehouses()->where('is_default', true)->first()
    ?? $importTenant->warehouses()->orderBy('id')->firstOrFail();

$inventoryUser = User::query()->updateOrCreate(
    ['email' => 'e2e-inventory@tiendaleva.test'],
    [
        'name' => 'Usuario Inventario E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$inventoryTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-inventory'],
    [
        'name' => 'Tienda Inventario E2E',
        'domain' => 'e2e-inventory.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($inventoryTenant);
app(SubscriptionManager::class)->startTrial($inventoryTenant, $plan);

$inventoryTenant->memberships()->updateOrCreate(
    ['user_id' => $inventoryUser->id],
    ['role' => 'owner'],
);

$inventoryTenant->products()->get()->each->delete();

$inventoryBranch = $inventoryTenant->branches()->orderBy('id')->firstOrFail();
$inventoryWarehouse = $inventoryTenant->warehouses()
    ->where('branch_id', $inventoryBranch->id)
    ->where('is_default', true)
    ->firstOrFail();

$inventorySecondBranch = $inventoryTenant->branches()->updateOrCreate(
    ['name' => 'Sucursal Inventario 2'],
    ['is_active' => true],
);

$inventorySecondWarehouse = $inventoryTenant->warehouses()->updateOrCreate(
    ['branch_id' => $inventorySecondBranch->id, 'name' => 'Almacén Inventario 2'],
    ['code' => 'INV-2', 'is_default' => false],
);

$inventoryStockManager = app(StockManager::class);

$inventoryTransferProduct = $inventoryTenant->products()->create([
    'name' => 'Producto Transferencia E2E',
    'sku' => 'INV-TRANSFER',
    'unit' => 'unit',
    'price' => 100,
    'cost' => 60,
    'track_stock' => true,
    'is_active' => true,
]);
$inventoryStockManager->recordInitial($inventoryTransferProduct, $inventoryWarehouse, 50, 60, $inventoryUser, 5);

$inventoryLowProduct = $inventoryTenant->products()->create([
    'name' => 'Producto Stock Bajo Inventario E2E',
    'sku' => 'INV-LOW',
    'unit' => 'unit',
    'price' => 50,
    'cost' => 30,
    'track_stock' => true,
    'is_active' => true,
]);
$inventoryStockManager->recordInitial($inventoryLowProduct, $inventoryWarehouse, 2, 30, $inventoryUser, 5);

$inventoryAdjustProduct = $inventoryTenant->products()->create([
    'name' => 'Producto Ajuste E2E',
    'sku' => 'INV-ADJ',
    'unit' => 'unit',
    'price' => 80,
    'cost' => 40,
    'track_stock' => true,
    'is_active' => true,
]);
$inventoryStockManager->recordInitial($inventoryAdjustProduct, $inventoryWarehouse, 10, 40, $inventoryUser, 2);

$suppliersUser = User::query()->updateOrCreate(
    ['email' => 'e2e-suppliers@tiendaleva.test'],
    [
        'name' => 'Usuario Proveedores E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$suppliersTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-suppliers'],
    [
        'name' => 'Tienda Proveedores E2E',
        'domain' => 'e2e-suppliers.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($suppliersTenant);
app(SubscriptionManager::class)->startTrial($suppliersTenant, $plan);

$suppliersTenant->memberships()->updateOrCreate(
    ['user_id' => $suppliersUser->id],
    ['role' => 'owner'],
);

$supplierProduct = $suppliersTenant->products()->updateOrCreate(
    ['sku' => 'SUP-BASE-1'],
    [
        'name' => 'Producto Proveedores E2E',
        'unit' => 'unit',
        'price' => 150,
        'cost' => 100,
        'track_stock' => false,
        'is_active' => true,
    ],
);

$suppliersWarehouse = $suppliersTenant->warehouses()->where('is_default', true)->first()
    ?? $suppliersTenant->warehouses()->orderBy('id')->firstOrFail();

$suppliersWithPurchases = $suppliersTenant->suppliers()->updateOrCreate(
    ['document' => 'RFC-SUP-E2E'],
    [
        'name' => 'Proveedor Con Compras E2E',
        'contact_name' => 'Contacto Base',
        'email' => 'proveedor-base@tiendaleva.test',
        'phone' => '555-0000',
        'address' => 'Calle Base 1',
        'notes' => 'Proveedor con compra de ejemplo',
        'is_active' => true,
    ],
);

if ($suppliersWithPurchases->purchases()->doesntExist()) {
    app(PurchaseManager::class)->create(
        $suppliersTenant,
        $suppliersWithPurchases,
        $suppliersWarehouse,
        $suppliersUser,
        [
            'document_number' => 'OC-SUP-BASE',
            'purchased_at' => now()->toDateString(),
        ],
        [
            ['product_id' => $supplierProduct->id, 'quantity' => 1, 'unit_cost' => 100],
        ],
    );
}

$purchasesUser = User::query()->updateOrCreate(
    ['email' => 'e2e-purchases@tiendaleva.test'],
    [
        'name' => 'Usuario Compras E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$purchasesTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-purchases'],
    [
        'name' => 'Tienda Compras E2E',
        'domain' => 'e2e-purchases.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($purchasesTenant);
app(SubscriptionManager::class)->startTrial($purchasesTenant, $plan);

$purchasesTenant->memberships()->updateOrCreate(
    ['user_id' => $purchasesUser->id],
    ['role' => 'owner'],
);

$purchasesTenant->purchases()->get()->each(function ($purchase): void {
    $purchase->payments()->delete();
    $purchase->items()->delete();
    $purchase->delete();
});

$purchasesWarehouse = $purchasesTenant->warehouses()->where('is_default', true)->first()
    ?? $purchasesTenant->warehouses()->orderBy('id')->firstOrFail();

$purchasesSupplierA = $purchasesTenant->suppliers()->updateOrCreate(
    ['document' => 'RFC-PUR-A'],
    [
        'name' => 'Proveedor Compras A E2E',
        'contact_name' => 'Contacto A',
        'email' => 'proveedor-a@tiendaleva.test',
        'phone' => '555-1001',
        'address' => 'Calle A 1',
        'notes' => 'Proveedor A de compras',
        'is_active' => true,
    ],
);

$purchasesSupplierB = $purchasesTenant->suppliers()->updateOrCreate(
    ['document' => 'RFC-PUR-B'],
    [
        'name' => 'Proveedor Compras B E2E',
        'contact_name' => 'Contacto B',
        'email' => 'proveedor-b@tiendaleva.test',
        'phone' => '555-1002',
        'address' => 'Calle B 2',
        'notes' => 'Proveedor B de compras',
        'is_active' => true,
    ],
);

$purchasesTax = $purchasesTenant->taxes()->updateOrCreate(
    ['name' => 'IVA Compras E2E'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$purchasesStockManager = app(StockManager::class);

$purchasesProduct1 = $purchasesTenant->products()->updateOrCreate(
    ['sku' => 'COMP-P1'],
    [
        'name' => 'Producto Compra 1 E2E',
        'tax_id' => $purchasesTax->id,
        'unit' => 'unit',
        'price' => 150,
        'cost' => 100,
        'track_stock' => true,
        'is_active' => true,
    ],
);

$purchasesProduct1Stock = $purchasesProduct1->stocks()->where('warehouse_id', $purchasesWarehouse->id)->first();

if ($purchasesProduct1Stock === null) {
    $purchasesStockManager->recordInitial($purchasesProduct1, $purchasesWarehouse, 10, 100, $purchasesUser, 2);
} else {
    $purchasesStockManager->adjust($purchasesProduct1, $purchasesWarehouse, 10, $purchasesUser, 'Reseteo stock compras E2E');
}
$purchasesProduct1->stocks()->where('warehouse_id', $purchasesWarehouse->id)->update(['min_quantity' => 2]);

$purchasesProduct2 = $purchasesTenant->products()->updateOrCreate(
    ['sku' => 'COMP-P2'],
    [
        'name' => 'Producto Compra 2 E2E',
        'tax_id' => $purchasesTax->id,
        'unit' => 'unit',
        'price' => 80,
        'cost' => 50,
        'track_stock' => true,
        'is_active' => true,
    ],
);

$purchasesProduct2Stock = $purchasesProduct2->stocks()->where('warehouse_id', $purchasesWarehouse->id)->first();

if ($purchasesProduct2Stock === null) {
    $purchasesStockManager->recordInitial($purchasesProduct2, $purchasesWarehouse, 5, 50, $purchasesUser, 2);
} else {
    $purchasesStockManager->adjust($purchasesProduct2, $purchasesWarehouse, 5, $purchasesUser, 'Reseteo stock compras E2E');
}
$purchasesProduct2->stocks()->where('warehouse_id', $purchasesWarehouse->id)->update(['min_quantity' => 2]);

$documentsUser = User::query()->updateOrCreate(
    ['email' => 'e2e-documents@tiendaleva.test'],
    [
        'name' => 'Usuario Facturas E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$documentsTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-documents'],
    [
        'name' => 'Tienda Facturas E2E',
        'domain' => 'e2e-documents.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($documentsTenant);
app(SubscriptionManager::class)->startTrial($documentsTenant, $plan);

$documentsTenant->memberships()->updateOrCreate(
    ['user_id' => $documentsUser->id],
    ['role' => 'owner'],
);

$documentsTenant->supplierDocuments()->get()->each(function ($document): void {
    $document->lines()->delete();
    $document->delete();
});

$documentsTenant->purchases()->get()->each(function ($purchase): void {
    $purchase->payments()->delete();
    $purchase->items()->delete();
    $purchase->delete();
});

$documentsTenant->products()->get()->each->delete();

$documentsWarehouse = $documentsTenant->warehouses()->where('is_default', true)->first()
    ?? $documentsTenant->warehouses()->orderBy('id')->firstOrFail();

$documentsSupplier = $documentsTenant->suppliers()->updateOrCreate(
    ['document' => 'AAA010101AAA'],
    [
        'name' => 'Proveedor Facturas E2E SA',
        'contact_name' => 'Contacto Facturas',
        'email' => 'facturas@tiendaleva.test',
        'phone' => '555-2001',
        'address' => 'Calle Facturas 1',
        'notes' => 'Proveedor de facturas E2E',
        'is_active' => true,
    ],
);

$documentsCategory = $documentsTenant->categories()->updateOrCreate(
    ['name' => 'Bebidas Facturas E2E'],
    ['is_active' => true],
);

$documentsTax = $documentsTenant->taxes()->updateOrCreate(
    ['name' => 'IVA Facturas E2E'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$documentsProduct1 = $documentsTenant->products()->create([
    'name' => 'Café Facturas E2E',
    'sku' => 'FAC-001',
    'category_id' => $documentsCategory->id,
    'tax_id' => $documentsTax->id,
    'unit' => 'unit',
    'price' => 150,
    'cost' => 100,
    'track_stock' => true,
    'is_active' => true,
]);

$documentsProduct2 = $documentsTenant->products()->create([
    'name' => 'Té Facturas E2E',
    'sku' => 'FAC-002',
    'category_id' => $documentsCategory->id,
    'tax_id' => $documentsTax->id,
    'unit' => 'unit',
    'price' => 80,
    'cost' => 50,
    'track_stock' => true,
    'is_active' => true,
]);

$posDevicesUser = User::query()->updateOrCreate(
    ['email' => 'e2e-pos-devices@tiendaleva.test'],
    [
        'name' => 'Usuario Terminales E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$posDevicesTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-pos-devices'],
    [
        'name' => 'Tienda Terminales E2E',
        'domain' => 'e2e-pos-devices.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($posDevicesTenant);
app(SubscriptionManager::class)->startTrial($posDevicesTenant, $plan);

$posDevicesTenant->memberships()->updateOrCreate(
    ['user_id' => $posDevicesUser->id],
    ['role' => 'owner'],
);

DB::table('pos_number_ranges')->where('tenant_id', $posDevicesTenant->id)->delete();
$posDevicesTenant->posDevices()->get()->each->delete();

$posDevicesWarehouse1 = $posDevicesTenant->warehouses()
    ->where('is_default', true)
    ->first()
    ?? $posDevicesTenant->warehouses()->orderBy('id')->firstOrFail();
$posDevicesBranch1 = $posDevicesTenant->branches()->findOrFail($posDevicesWarehouse1->branch_id);

$posDevicesBranch2 = $posDevicesTenant->branches()->updateOrCreate(
    ['name' => 'Sucursal Terminales 2'],
    ['is_active' => true],
);

$posDevicesWarehouse2 = $posDevicesTenant->warehouses()->updateOrCreate(
    ['branch_id' => $posDevicesBranch2->id, 'name' => 'Almacén Terminales 2'],
    ['code' => 'TERM-2', 'is_default' => false],
);

$supportUser = User::query()->updateOrCreate(
    ['email' => 'e2e-support@tiendaleva.test'],
    [
        'name' => 'Usuario Soporte E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$supportTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-support'],
    [
        'name' => 'Tienda Soporte E2E',
        'domain' => 'e2e-support.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($supportTenant);
app(SubscriptionManager::class)->startTrial($supportTenant, $plan);

$supportTenant->memberships()->updateOrCreate(
    ['user_id' => $supportUser->id],
    ['role' => 'owner'],
);

$supportTenant->supportConversations()->get()->each->delete();
Storage::disk((string) config('support.disk', 'local'))->deleteDirectory('support/'.$supportTenant->id);

$teamOwner = User::query()->updateOrCreate(
    ['email' => 'e2e-team@tiendaleva.test'],
    [
        'name' => 'Dueño Equipo E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$teamAdmin = User::query()->updateOrCreate(
    ['email' => 'e2e-team-admin@tiendaleva.test'],
    [
        'name' => 'Admin Equipo E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$teamExistingUser = User::query()->updateOrCreate(
    ['email' => 'e2e-team-existing@tiendaleva.test'],
    [
        'name' => 'Usuario Existente E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$teamTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-team'],
    [
        'name' => 'Tienda Equipo E2E',
        'domain' => 'e2e-team.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($teamTenant);
app(SubscriptionManager::class)->startTrial($teamTenant, $plan);

$teamTenant->memberships()
    ->whereNotIn('user_id', [$teamOwner->id, $teamAdmin->id])
    ->delete();

$teamTenant->memberships()->updateOrCreate(
    ['user_id' => $teamOwner->id],
    ['role' => 'owner'],
);
$teamTenant->memberships()->updateOrCreate(
    ['user_id' => $teamAdmin->id],
    ['role' => 'admin'],
);
$teamTenant->memberships()->update([
    'pos_pin_salt' => null,
    'pos_pin_hash' => null,
    'pos_pin_set_at' => null,
]);

$salesUser = User::query()->updateOrCreate(
    ['email' => 'e2e-sales@tiendaleva.test'],
    [
        'name' => 'Dueño Ventas E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$salesCashierUser = User::query()->updateOrCreate(
    ['email' => 'e2e-sales-cashier@tiendaleva.test'],
    [
        'name' => 'Cajera Ventas E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$salesTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-sales'],
    [
        'name' => 'Tienda Ventas E2E',
        'domain' => 'e2e-sales.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($salesTenant);
app(SubscriptionManager::class)->startTrial($salesTenant, $plan);

$salesTenant->memberships()->updateOrCreate(
    ['user_id' => $salesUser->id],
    ['role' => 'owner'],
);
$salesCashierMembership = $salesTenant->memberships()->updateOrCreate(
    ['user_id' => $salesCashierUser->id],
    ['role' => 'cashier'],
);

$salesTenantContext = app(TenantContext::class);
$salesPreviousTenant = $salesTenantContext->get();
$salesTenantContext->set($salesTenant);

DB::table('credit_note_items')->where('tenant_id', $salesTenant->id)->delete();
DB::table('credit_notes')->where('tenant_id', $salesTenant->id)->delete();
DB::table('cash_movements')->where('tenant_id', $salesTenant->id)->delete();
DB::table('sales')->where('tenant_id', $salesTenant->id)->delete();
$salesTenant->cashSessions()->delete();
DB::table('pos_number_ranges')->where('tenant_id', $salesTenant->id)->delete();
DB::table('pos_number_sequences')->where('tenant_id', $salesTenant->id)->delete();
$salesTenant->posDevices()->get()->each->delete();
$salesTenant->products()->get()->each->delete();

$salesWarehouse = $salesTenant->warehouses()->where('is_default', true)->first()
    ?? $salesTenant->warehouses()->orderBy('id')->firstOrFail();
$salesBranch = $salesTenant->branches()->findOrFail($salesWarehouse->branch_id);

$salesCategory = $salesTenant->categories()->updateOrCreate(
    ['name' => 'Ventas E2E'],
    ['is_active' => true],
);
$salesTax = $salesTenant->taxes()->updateOrCreate(
    ['name' => 'IVA Ventas E2E'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$salesProduct1 = $salesTenant->products()->create([
    'name' => 'Producto Venta 1 E2E',
    'sku' => 'VEN-001',
    'category_id' => $salesCategory->id,
    'tax_id' => $salesTax->id,
    'unit' => 'unit',
    'price' => 100,
    'cost' => 60,
    'track_stock' => true,
    'is_active' => true,
]);

$salesProduct2 = $salesTenant->products()->create([
    'name' => 'Producto Venta 2 E2E',
    'sku' => 'VEN-002',
    'category_id' => $salesCategory->id,
    'tax_id' => $salesTax->id,
    'unit' => 'unit',
    'price' => 50,
    'cost' => 30,
    'track_stock' => true,
    'is_active' => true,
]);

$salesStockManager = app(StockManager::class);
$salesStockManager->recordInitial($salesProduct1, $salesWarehouse, 100, 60, $salesUser, 1);
$salesStockManager->recordInitial($salesProduct2, $salesWarehouse, 50, 30, $salesUser, 2);

$salesDeviceManager = app(PosDeviceManager::class);
$salesDevice = $salesDeviceManager->create(
    $salesTenant,
    $salesBranch,
    $salesWarehouse,
    'Caja Ventas E2E',
)['device'];
$salesSecondDevice = $salesDeviceManager->create(
    $salesTenant,
    $salesBranch,
    $salesWarehouse,
    'Caja Ventas 2 E2E',
)['device'];

$salesRange = app(PosNumberingService::class)->claimRange($salesDevice, 'POS', 5);
$salesSync = app(SaleSyncService::class);

$salesRecentAt = now()->subDay()->setTime(12, 0);
$salesOldAt = now()->subDays(8)->setTime(12, 0);

$salesAcceptedResult = $salesSync->push($salesDevice, [[
    'uuid' => (string) Str::uuid(),
    'series' => 'POS',
    'number' => $salesRange['start'],
    'sold_at' => $salesRecentAt->toIso8601String(),
    'notes' => 'Venta de mostrador con propina',
    'cashier_uuid' => $salesCashierMembership->uuid,
    'items' => [
        [
            'product_uuid' => $salesProduct1->uuid,
            'quantity' => '2',
            'unit_price' => '100.00',
            'tax_rate' => '16.00',
            'tax_included' => false,
            'discount_type' => 'percent',
            'discount_value' => '5',
            'discount_reason' => 'Promoción mostrador',
        ],
        [
            'product_uuid' => $salesProduct2->uuid,
            'quantity' => '1',
            'unit_price' => '50.00',
            'tax_rate' => '16.00',
            'tax_included' => false,
        ],
    ],
    'tip_amount' => '15.00',
    'payments' => [
        ['method' => 'cash', 'amount' => '200.00'],
        ['method' => 'card', 'amount' => '93.40', 'reference' => 'AUTH-VENTA-1'],
    ],
    'totals' => [
        'subtotal' => '240.00',
        'tax_total' => '38.40',
        'total' => '278.40',
    ],
]]);

if (($salesAcceptedResult['results'][0]['status'] ?? null) !== 'accepted') {
    throw new RuntimeException('No se pudo preparar la venta aceptada: '.json_encode($salesAcceptedResult['results'][0] ?? $salesAcceptedResult, JSON_UNESCAPED_UNICODE));
}

$salesNeedsReviewResult = $salesSync->push($salesDevice, [[
    'uuid' => (string) Str::uuid(),
    'series' => 'POS',
    'number' => $salesRange['start'] + 1,
    'sold_at' => $salesOldAt->toIso8601String(),
    'notes' => 'Venta con diferencias por revisar',
    'cashier_uuid' => $salesCashierMembership->uuid,
    'items' => [[
        'product_uuid' => $salesProduct1->uuid,
        'quantity' => '3',
        'unit_price' => '100.00',
        'tax_rate' => '16.00',
        'tax_included' => false,
    ]],
    'payments' => [
        ['method' => 'card', 'amount' => '100.00', 'reference' => 'AUTH-REVISAR'],
    ],
    'totals' => [
        'subtotal' => '300.00',
        'tax_total' => '50.00',
        'total' => '400.00',
    ],
]]);

if (($salesNeedsReviewResult['results'][0]['status'] ?? null) !== 'needs_review') {
    throw new RuntimeException('No se pudo preparar la venta por revisar: '.json_encode($salesNeedsReviewResult['results'][0] ?? $salesNeedsReviewResult, JSON_UNESCAPED_UNICODE));
}

$salesAccepted = $salesTenant->sales()->where('series', 'POS')->where('number', $salesRange['start'])->firstOrFail();
$salesNeedsReview = $salesTenant->sales()->where('series', 'POS')->where('number', $salesRange['start'] + 1)->firstOrFail();

if ($salesPreviousTenant !== null) {
    $salesTenantContext->set($salesPreviousTenant);
} else {
    $salesTenantContext->forget();
}

$returnsUser = User::query()->updateOrCreate(
    ['email' => 'e2e-returns@tiendaleva.test'],
    [
        'name' => 'Dueño Devoluciones E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$returnsCashierUser = User::query()->updateOrCreate(
    ['email' => 'e2e-returns-cashier@tiendaleva.test'],
    [
        'name' => 'Cajera Devoluciones E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$returnsTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-returns'],
    [
        'name' => 'Tienda Devoluciones E2E',
        'domain' => 'e2e-returns.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($returnsTenant);
app(SubscriptionManager::class)->startTrial($returnsTenant, $plan);

$returnsTenant->memberships()->updateOrCreate(
    ['user_id' => $returnsUser->id],
    ['role' => 'owner'],
);
$returnsCashierMembership = $returnsTenant->memberships()->updateOrCreate(
    ['user_id' => $returnsCashierUser->id],
    ['role' => 'cashier'],
);

$returnsTenantContext = app(TenantContext::class);
$returnsPreviousTenant = $returnsTenantContext->get();
$returnsTenantContext->set($returnsTenant);

DB::table('credit_note_items')->where('tenant_id', $returnsTenant->id)->delete();
DB::table('credit_notes')->where('tenant_id', $returnsTenant->id)->delete();
DB::table('cash_movements')->where('tenant_id', $returnsTenant->id)->delete();
DB::table('sales')->where('tenant_id', $returnsTenant->id)->delete();
$returnsTenant->cashSessions()->delete();
DB::table('pos_number_ranges')->where('tenant_id', $returnsTenant->id)->delete();
DB::table('pos_number_sequences')->where('tenant_id', $returnsTenant->id)->delete();
$returnsTenant->posDevices()->get()->each->delete();
$returnsTenant->products()->get()->each->delete();

$returnsWarehouse = $returnsTenant->warehouses()->where('is_default', true)->first()
    ?? $returnsTenant->warehouses()->orderBy('id')->firstOrFail();
$returnsBranch = $returnsTenant->branches()->findOrFail($returnsWarehouse->branch_id);

$returnsCategory = $returnsTenant->categories()->updateOrCreate(
    ['name' => 'Devoluciones E2E'],
    ['is_active' => true],
);
$returnsTax = $returnsTenant->taxes()->updateOrCreate(
    ['name' => 'IVA Devoluciones E2E'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$returnsProduct = $returnsTenant->products()->create([
    'name' => 'Producto Devolución E2E',
    'sku' => 'DEV-001',
    'category_id' => $returnsCategory->id,
    'tax_id' => $returnsTax->id,
    'unit' => 'unit',
    'price' => 100,
    'cost' => 60,
    'track_stock' => true,
    'is_active' => true,
]);

app(StockManager::class)->recordInitial($returnsProduct, $returnsWarehouse, 30, 60, $returnsUser, 1);

$returnsDevice = app(PosDeviceManager::class)->create(
    $returnsTenant,
    $returnsBranch,
    $returnsWarehouse,
    'Caja Devoluciones E2E',
)['device'];

$returnsRange = app(PosNumberingService::class)->claimRange($returnsDevice, 'POS', 10);
$returnsSync = app(SaleSyncService::class);
$returnsDate = now()->subDays(2)->setTime(12, 0)->toIso8601String();

$returnsSalePayloads = [
    [
        'series' => 'POS',
        'number' => $returnsRange['start'],
        'items' => [[
            'product_uuid' => $returnsProduct->uuid,
            'quantity' => '3',
            'unit_price' => '100.00',
            'tax_rate' => '16.00',
            'tax_included' => false,
        ]],
        'payments' => [
            ['method' => 'card', 'amount' => '348.00', 'reference' => 'AUTH-DEV-A'],
        ],
        'totals' => ['subtotal' => '300.00', 'tax_total' => '48.00', 'total' => '348.00'],
    ],
    [
        'series' => 'POS',
        'number' => $returnsRange['start'] + 1,
        'items' => [[
            'product_uuid' => $returnsProduct->uuid,
            'quantity' => '2',
            'unit_price' => '100.00',
            'tax_rate' => '16.00',
            'tax_included' => false,
        ]],
        'payments' => [
            ['method' => 'cash', 'amount' => '232.00'],
        ],
        'totals' => ['subtotal' => '200.00', 'tax_total' => '32.00', 'total' => '232.00'],
    ],
    [
        'series' => 'POS',
        'number' => $returnsRange['start'] + 2,
        'items' => [[
            'product_uuid' => $returnsProduct->uuid,
            'quantity' => '1',
            'unit_price' => '100.00',
            'tax_rate' => '16.00',
            'tax_included' => false,
        ]],
        'payments' => [
            ['method' => 'card', 'amount' => '116.00', 'reference' => 'AUTH-DEV-C'],
        ],
        'totals' => ['subtotal' => '100.00', 'tax_total' => '16.00', 'total' => '116.00'],
    ],
];

$returnsSales = [];

foreach ($returnsSalePayloads as $returnsPayload) {
    $returnsResult = $returnsSync->push($returnsDevice, [[
        'uuid' => (string) Str::uuid(),
        'sold_at' => $returnsDate,
        'cashier_uuid' => $returnsCashierMembership->uuid,
        ...$returnsPayload,
    ]]);

    if (($returnsResult['results'][0]['status'] ?? null) !== 'accepted') {
        throw new RuntimeException('No se pudo preparar una venta para devoluciones: '.json_encode($returnsResult['results'][0] ?? $returnsResult, JSON_UNESCAPED_UNICODE));
    }

    $returnsSales[] = $returnsTenant->sales()
        ->where('series', 'POS')
        ->where('number', $returnsPayload['number'])
        ->firstOrFail();
}

if ($returnsPreviousTenant !== null) {
    $returnsTenantContext->set($returnsPreviousTenant);
} else {
    $returnsTenantContext->forget();
}

$cashSessionsUser = User::query()->updateOrCreate(
    ['email' => 'e2e-cash-sessions@tiendaleva.test'],
    [
        'name' => 'Dueño Cajas E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$cashSessionsCashierUser = User::query()->updateOrCreate(
    ['email' => 'e2e-cash-sessions-cashier@tiendaleva.test'],
    [
        'name' => 'Cajera Cajas E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$cashSessionsTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-cash-sessions'],
    [
        'name' => 'Tienda Cajas E2E',
        'domain' => 'e2e-cash-sessions.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($cashSessionsTenant);
app(SubscriptionManager::class)->startTrial($cashSessionsTenant, $plan);

$cashSessionsOwnerMembership = $cashSessionsTenant->memberships()->updateOrCreate(
    ['user_id' => $cashSessionsUser->id],
    ['role' => 'owner'],
);
$cashSessionsCashierMembership = $cashSessionsTenant->memberships()->updateOrCreate(
    ['user_id' => $cashSessionsCashierUser->id],
    ['role' => 'cashier'],
);

$cashSessionsContext = app(TenantContext::class);
$cashSessionsPreviousTenant = $cashSessionsContext->get();
$cashSessionsContext->set($cashSessionsTenant);

DB::table('cash_movements')->where('tenant_id', $cashSessionsTenant->id)->delete();
DB::table('credit_note_items')->where('tenant_id', $cashSessionsTenant->id)->delete();
DB::table('credit_notes')->where('tenant_id', $cashSessionsTenant->id)->delete();
DB::table('sales')->where('tenant_id', $cashSessionsTenant->id)->delete();
$cashSessionsTenant->cashSessions()->delete();
DB::table('pos_number_ranges')->where('tenant_id', $cashSessionsTenant->id)->delete();
DB::table('pos_number_sequences')->where('tenant_id', $cashSessionsTenant->id)->delete();
$cashSessionsTenant->posDevices()->get()->each->delete();
$cashSessionsTenant->products()->get()->each->delete();

$cashSessionsWarehouse = $cashSessionsTenant->warehouses()->where('is_default', true)->first()
    ?? $cashSessionsTenant->warehouses()->orderBy('id')->firstOrFail();
$cashSessionsBranch = $cashSessionsTenant->branches()->findOrFail($cashSessionsWarehouse->branch_id);

$cashSessionsProduct = $cashSessionsTenant->products()->create([
    'name' => 'Producto Caja E2E',
    'sku' => 'CAJA-001',
    'unit' => 'unit',
    'price' => 100,
    'cost' => 50,
    'track_stock' => true,
    'is_active' => true,
]);

app(StockManager::class)->recordInitial($cashSessionsProduct, $cashSessionsWarehouse, 20, 50, $cashSessionsUser, 1);

$cashSessionsDeviceManager = app(PosDeviceManager::class);
$cashSessionsClosedDevice = $cashSessionsDeviceManager->create(
    $cashSessionsTenant,
    $cashSessionsBranch,
    $cashSessionsWarehouse,
    'Caja Matutina E2E',
)['device'];
$cashSessionsOpenDevice = $cashSessionsDeviceManager->create(
    $cashSessionsTenant,
    $cashSessionsBranch,
    $cashSessionsWarehouse,
    'Caja Abierta E2E',
)['device'];

$cashSessionsNumbering = app(PosNumberingService::class);
$cashSessionsClosedRange = $cashSessionsNumbering->claimRange($cashSessionsClosedDevice, 'POS', 5);
$cashSessionsOpenRange = $cashSessionsNumbering->claimRange($cashSessionsOpenDevice, 'POS', 5);
$cashSessionsManager = app(CashSessionManager::class);
$cashSessionsSync = app(SaleSyncService::class);

$cashSessionsOldStart = now()->subDays(6)->setTime(9, 0);
$cashSessionsOldEnd = now()->subDays(6)->setTime(18, 0);
$cashSessionsClosedUuid = (string) Str::uuid();

$cashSessionsManager->push($cashSessionsClosedDevice, [[
    'uuid' => $cashSessionsClosedUuid,
    'type' => 'opened',
    'opened_at' => $cashSessionsOldStart->toIso8601String(),
    'opening_amount' => '500.00',
    'cashier_uuid' => $cashSessionsCashierMembership->uuid,
]]);

$cashSessionsManager->pushMovements($cashSessionsClosedDevice, [
    [
        'uuid' => (string) Str::uuid(),
        'cash_session_uuid' => $cashSessionsClosedUuid,
        'type' => 'deposit',
        'amount' => '100.00',
        'reason' => 'Cambio adicional',
        'cashier_uuid' => $cashSessionsCashierMembership->uuid,
        'occurred_at' => $cashSessionsOldStart->copy()->addHour()->toIso8601String(),
    ],
    [
        'uuid' => (string) Str::uuid(),
        'cash_session_uuid' => $cashSessionsClosedUuid,
        'type' => 'withdrawal',
        'amount' => '40.00',
        'reason' => 'Retiro a bóveda',
        'cashier_uuid' => $cashSessionsCashierMembership->uuid,
        'occurred_at' => $cashSessionsOldStart->copy()->addHours(2)->toIso8601String(),
    ],
    [
        'uuid' => (string) Str::uuid(),
        'cash_session_uuid' => $cashSessionsClosedUuid,
        'type' => 'adjustment',
        'amount' => '-10.00',
        'reason' => 'Faltante de conteo',
        'cashier_uuid' => $cashSessionsCashierMembership->uuid,
        'occurred_at' => $cashSessionsOldStart->copy()->addHours(3)->toIso8601String(),
    ],
    [
        'uuid' => (string) Str::uuid(),
        'cash_session_uuid' => $cashSessionsClosedUuid,
        'type' => 'adjustment',
        'amount' => '5.00',
        'reason' => 'Sobrante de conteo',
        'cashier_uuid' => $cashSessionsCashierMembership->uuid,
        'occurred_at' => $cashSessionsOldStart->copy()->addHours(4)->toIso8601String(),
    ],
]);

$cashSessionsClosedSaleResult = $cashSessionsSync->push($cashSessionsClosedDevice, [[
    'uuid' => (string) Str::uuid(),
    'series' => 'POS',
    'number' => $cashSessionsClosedRange['start'],
    'sold_at' => $cashSessionsOldStart->copy()->addHours(5)->toIso8601String(),
    'cash_session_uuid' => $cashSessionsClosedUuid,
    'cashier_uuid' => $cashSessionsCashierMembership->uuid,
    'items' => [[
        'product_uuid' => $cashSessionsProduct->uuid,
        'quantity' => '1',
        'unit_price' => '100.00',
        'tax_rate' => '0',
        'tax_included' => false,
    ]],
    'payments' => [
        ['method' => 'cash', 'amount' => '100.00'],
    ],
    'totals' => ['subtotal' => '100.00', 'tax_total' => '0.00', 'total' => '100.00'],
]]);

if (($cashSessionsClosedSaleResult['results'][0]['status'] ?? null) !== 'accepted') {
    throw new RuntimeException('No se pudo preparar la venta de la caja cerrada: '.json_encode($cashSessionsClosedSaleResult['results'][0] ?? $cashSessionsClosedSaleResult, JSON_UNESCAPED_UNICODE));
}

$cashSessionsManager->push($cashSessionsClosedDevice, [[
    'uuid' => $cashSessionsClosedUuid,
    'type' => 'closed',
    'closed_at' => $cashSessionsOldEnd->toIso8601String(),
    'counted_amount' => '650.00',
    'notes' => 'Faltó cambio de $5',
    'cashier_uuid' => $cashSessionsOwnerMembership->uuid,
]]);

$cashSessionsOpenStart = now()->subDay()->setTime(8, 30);
$cashSessionsOpenUuid = (string) Str::uuid();

$cashSessionsManager->push($cashSessionsOpenDevice, [[
    'uuid' => $cashSessionsOpenUuid,
    'type' => 'opened',
    'opened_at' => $cashSessionsOpenStart->toIso8601String(),
    'opening_amount' => '300.00',
    'cashier_uuid' => $cashSessionsCashierMembership->uuid,
]]);

$cashSessionsManager->pushMovements($cashSessionsOpenDevice, [[
    'uuid' => (string) Str::uuid(),
    'cash_session_uuid' => $cashSessionsOpenUuid,
    'type' => 'deposit',
    'amount' => '50.00',
    'reason' => 'Cambio extra',
    'cashier_uuid' => $cashSessionsCashierMembership->uuid,
    'occurred_at' => $cashSessionsOpenStart->copy()->addHour()->toIso8601String(),
]]);

$cashSessionsOpenSaleResult = $cashSessionsSync->push($cashSessionsOpenDevice, [[
    'uuid' => (string) Str::uuid(),
    'series' => 'POS',
    'number' => $cashSessionsOpenRange['start'],
    'sold_at' => $cashSessionsOpenStart->copy()->addHours(2)->toIso8601String(),
    'cash_session_uuid' => $cashSessionsOpenUuid,
    'cashier_uuid' => $cashSessionsCashierMembership->uuid,
    'items' => [[
        'product_uuid' => $cashSessionsProduct->uuid,
        'quantity' => '1',
        'unit_price' => '100.00',
        'tax_rate' => '0',
        'tax_included' => false,
    ]],
    'payments' => [
        ['method' => 'cash', 'amount' => '100.00'],
    ],
    'totals' => ['subtotal' => '100.00', 'tax_total' => '0.00', 'total' => '100.00'],
]]);

if (($cashSessionsOpenSaleResult['results'][0]['status'] ?? null) !== 'accepted') {
    throw new RuntimeException('No se pudo preparar la venta de la caja abierta: '.json_encode($cashSessionsOpenSaleResult['results'][0] ?? $cashSessionsOpenSaleResult, JSON_UNESCAPED_UNICODE));
}

$cashSessionsClosed = $cashSessionsTenant->cashSessions()->where('uuid', $cashSessionsClosedUuid)->firstOrFail();
$cashSessionsOpen = $cashSessionsTenant->cashSessions()->where('uuid', $cashSessionsOpenUuid)->firstOrFail();
$cashSessionsClosedSale = $cashSessionsTenant->sales()->where('series', 'POS')->where('number', $cashSessionsClosedRange['start'])->firstOrFail();
$cashSessionsOpenSale = $cashSessionsTenant->sales()->where('series', 'POS')->where('number', $cashSessionsOpenRange['start'])->firstOrFail();

if ($cashSessionsPreviousTenant !== null) {
    $cashSessionsContext->set($cashSessionsPreviousTenant);
} else {
    $cashSessionsContext->forget();
}

$reportsUser = User::query()->updateOrCreate(
    ['email' => 'e2e-reports@tiendaleva.test'],
    [
        'name' => 'Dueño Reportes E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$reportsCashierUser = User::query()->updateOrCreate(
    ['email' => 'e2e-reports-cashier@tiendaleva.test'],
    [
        'name' => 'Cajera Reportes E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$reportsTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-reports'],
    [
        'name' => 'Tienda Reportes E2E',
        'domain' => 'e2e-reports.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($reportsTenant);
app(SubscriptionManager::class)->startTrial($reportsTenant, $plan);

$reportsOwnerMembership = $reportsTenant->memberships()->updateOrCreate(
    ['user_id' => $reportsUser->id],
    ['role' => 'owner'],
);
$reportsCashierMembership = $reportsTenant->memberships()->updateOrCreate(
    ['user_id' => $reportsCashierUser->id],
    ['role' => 'cashier'],
);

$reportsContext = app(TenantContext::class);
$reportsPreviousTenant = $reportsContext->get();
$reportsContext->set($reportsTenant);

DB::table('credit_note_items')->where('tenant_id', $reportsTenant->id)->delete();
DB::table('credit_notes')->where('tenant_id', $reportsTenant->id)->delete();
DB::table('cash_movements')->where('tenant_id', $reportsTenant->id)->delete();
DB::table('sales')->where('tenant_id', $reportsTenant->id)->delete();
$reportsTenant->cashSessions()->delete();
DB::table('purchase_payments')->where('tenant_id', $reportsTenant->id)->delete();
DB::table('purchase_items')->whereIn('purchase_id', function ($query) use ($reportsTenant): void {
    $query->select('id')->from('purchases')->where('tenant_id', $reportsTenant->id);
})->delete();
DB::table('purchases')->where('tenant_id', $reportsTenant->id)->delete();
DB::table('pos_number_ranges')->where('tenant_id', $reportsTenant->id)->delete();
DB::table('pos_number_sequences')->where('tenant_id', $reportsTenant->id)->delete();
$reportsTenant->posDevices()->get()->each->delete();
$reportsTenant->products()->get()->each->delete();

$reportsBranch1 = $reportsTenant->branches()->orderBy('id')->firstOrFail();
$reportsWarehouse1 = $reportsTenant->warehouses()->where('is_default', true)->first()
    ?? $reportsTenant->warehouses()->orderBy('id')->firstOrFail();

$reportsBranch2 = $reportsTenant->branches()->updateOrCreate(
    ['name' => 'Sucursal Reportes 2'],
    ['is_active' => true],
);
$reportsWarehouse2 = $reportsTenant->warehouses()->updateOrCreate(
    ['branch_id' => $reportsBranch2->id, 'name' => 'Almacén Reportes 2'],
    ['code' => 'REP-2', 'is_default' => false],
);

$reportsCategory = $reportsTenant->categories()->updateOrCreate(
    ['name' => 'Reportes E2E'],
    ['is_active' => true],
);
$reportsTax = $reportsTenant->taxes()->updateOrCreate(
    ['name' => 'IVA Reportes E2E'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$reportsProductA = $reportsTenant->products()->create([
    'name' => 'Café Reportes E2E',
    'sku' => 'REP-001',
    'category_id' => $reportsCategory->id,
    'tax_id' => $reportsTax->id,
    'unit' => 'unit',
    'price' => 100,
    'cost' => 60,
    'track_stock' => true,
    'is_active' => true,
]);

$reportsProductB = $reportsTenant->products()->create([
    'name' => 'Té Reportes E2E',
    'sku' => 'REP-002',
    'category_id' => $reportsCategory->id,
    'tax_id' => $reportsTax->id,
    'unit' => 'unit',
    'price' => 50,
    'cost' => 20,
    'track_stock' => true,
    'is_active' => true,
]);

$reportsStockManager = app(StockManager::class);
$reportsStockManager->recordInitial($reportsProductA, $reportsWarehouse1, 20, 60, $reportsUser, 2);
$reportsStockManager->recordInitial($reportsProductA, $reportsWarehouse2, 5, 60, $reportsUser, 2);
$reportsStockManager->recordInitial($reportsProductB, $reportsWarehouse1, 3, 20, $reportsUser, 5);
$reportsStockManager->recordInitial($reportsProductB, $reportsWarehouse2, 8, 20, $reportsUser, 2);

$reportsDeviceManager = app(PosDeviceManager::class);
$reportsDevice1 = $reportsDeviceManager->create(
    $reportsTenant,
    $reportsBranch1,
    $reportsWarehouse1,
    'Caja Reportes 1 E2E',
)['device'];
$reportsDevice2 = $reportsDeviceManager->create(
    $reportsTenant,
    $reportsBranch2,
    $reportsWarehouse2,
    'Caja Reportes 2 E2E',
)['device'];

$reportsNumbering = app(PosNumberingService::class);
$reportsRange1 = $reportsNumbering->claimRange($reportsDevice1, 'POS', 5);
$reportsRange2 = $reportsNumbering->claimRange($reportsDevice2, 'POS', 5);
$reportsCashManager = app(CashSessionManager::class);
$reportsSaleSync = app(SaleSyncService::class);

$reportsSaleDateCarbon = now()->subDays(2)->setTime(12, 0);
$reportsPurchaseDate = now()->subDays(3)->toDateString();
$reportsPaymentDate = now()->subDay()->toDateString();
$reportsFromDate = now()->subDays(10)->toDateString();
$reportsToDate = now()->toDateString();

$reportsClosedSessionUuid = (string) Str::uuid();
$reportsOpenSessionUuid = (string) Str::uuid();

$reportsCashManager->push($reportsDevice1, [[
    'uuid' => $reportsClosedSessionUuid,
    'type' => 'opened',
    'opened_at' => $reportsSaleDateCarbon->copy()->setTime(8, 0)->toIso8601String(),
    'opening_amount' => '500.00',
    'cashier_uuid' => $reportsCashierMembership->uuid,
]]);

$reportsCashManager->pushMovements($reportsDevice1, [[
    'uuid' => (string) Str::uuid(),
    'cash_session_uuid' => $reportsClosedSessionUuid,
    'type' => 'deposit',
    'amount' => '50.00',
    'reason' => 'Cambio reportes',
    'cashier_uuid' => $reportsCashierMembership->uuid,
    'occurred_at' => $reportsSaleDateCarbon->copy()->setTime(9, 0)->toIso8601String(),
]]);

$reportsSaleA1Result = $reportsSaleSync->push($reportsDevice1, [[
    'uuid' => (string) Str::uuid(),
    'series' => 'POS',
    'number' => $reportsRange1['start'],
    'sold_at' => $reportsSaleDateCarbon->copy()->setTime(10, 0)->toIso8601String(),
    'cash_session_uuid' => $reportsClosedSessionUuid,
    'cashier_uuid' => $reportsCashierMembership->uuid,
    'items' => [[
        'product_uuid' => $reportsProductA->uuid,
        'quantity' => '2',
        'unit_price' => '100.00',
        'tax_rate' => '16.00',
        'tax_included' => false,
    ]],
    'payments' => [
        ['method' => 'cash', 'amount' => '232.00'],
    ],
    'totals' => ['subtotal' => '200.00', 'tax_total' => '32.00', 'total' => '232.00'],
]]);

$reportsSaleA2Result = $reportsSaleSync->push($reportsDevice1, [[
    'uuid' => (string) Str::uuid(),
    'series' => 'POS',
    'number' => $reportsRange1['start'] + 1,
    'sold_at' => $reportsSaleDateCarbon->copy()->setTime(11, 0)->toIso8601String(),
    'cash_session_uuid' => $reportsClosedSessionUuid,
    'cashier_uuid' => $reportsCashierMembership->uuid,
    'items' => [[
        'product_uuid' => $reportsProductA->uuid,
        'quantity' => '1',
        'unit_price' => '100.00',
        'tax_rate' => '16.00',
        'tax_included' => false,
        'discount_type' => 'percent',
        'discount_value' => '10',
        'discount_reason' => 'Promo reportes',
    ]],
    'tip_amount' => '20.00',
    'payments' => [
        ['method' => 'cash', 'amount' => '100.00'],
        ['method' => 'card', 'amount' => '24.40', 'reference' => 'REP-CARD'],
    ],
    'totals' => ['subtotal' => '90.00', 'tax_total' => '14.40', 'total' => '104.40'],
]]);

$reportsCashManager->push($reportsDevice2, [[
    'uuid' => $reportsOpenSessionUuid,
    'type' => 'opened',
    'opened_at' => $reportsSaleDateCarbon->copy()->setTime(9, 0)->toIso8601String(),
    'opening_amount' => '200.00',
    'cashier_uuid' => $reportsCashierMembership->uuid,
]]);

$reportsSaleB1Result = $reportsSaleSync->push($reportsDevice2, [[
    'uuid' => (string) Str::uuid(),
    'series' => 'POS',
    'number' => $reportsRange2['start'],
    'sold_at' => $reportsSaleDateCarbon->copy()->setTime(12, 0)->toIso8601String(),
    'cash_session_uuid' => $reportsOpenSessionUuid,
    'cashier_uuid' => $reportsCashierMembership->uuid,
    'items' => [[
        'product_uuid' => $reportsProductA->uuid,
        'quantity' => '1',
        'unit_price' => '100.00',
        'tax_rate' => '16.00',
        'tax_included' => false,
    ]],
    'payments' => [
        ['method' => 'card', 'amount' => '116.00', 'reference' => 'REP-B2'],
    ],
    'totals' => ['subtotal' => '100.00', 'tax_total' => '16.00', 'total' => '116.00'],
]]);

foreach ([$reportsSaleA1Result, $reportsSaleA2Result, $reportsSaleB1Result] as $reportsSaleResult) {
    if (($reportsSaleResult['results'][0]['status'] ?? null) !== 'accepted') {
        throw new RuntimeException('No se pudo preparar una venta para reportes: '.json_encode($reportsSaleResult['results'][0] ?? $reportsSaleResult, JSON_UNESCAPED_UNICODE));
    }
}

$reportsCashManager->push($reportsDevice1, [[
    'uuid' => $reportsClosedSessionUuid,
    'type' => 'closed',
    'closed_at' => $reportsSaleDateCarbon->copy()->setTime(18, 0)->toIso8601String(),
    'counted_amount' => '872.00',
    'notes' => 'Faltó cambio de $10',
    'cashier_uuid' => $reportsOwnerMembership->uuid,
]]);

$reportsSaleA1 = $reportsTenant->sales()->where('series', 'POS')->where('number', $reportsRange1['start'])->firstOrFail();
$reportsSaleA2 = $reportsTenant->sales()->where('series', 'POS')->where('number', $reportsRange1['start'] + 1)->firstOrFail();
$reportsSaleB1 = $reportsTenant->sales()->where('series', 'POS')->where('number', $reportsRange2['start'])->firstOrFail();

$reportsReturn = app(CreditNoteManager::class)->createFromBackoffice(
    $reportsSaleA1,
    $reportsCashierUser,
    [
        'refund_method' => 'cash',
        'notes' => 'Devolución reportes',
        'items' => [
            ['sale_item_id' => $reportsSaleA1->items()->firstOrFail()->id, 'quantity' => '1'],
        ],
    ],
);
$reportsReturnDate = $reportsReturn->returned_at
    ->copy()
    ->setTimezone((string) $reportsTenant->timezone)
    ->toDateString();

$reportsSupplier1 = $reportsTenant->suppliers()->updateOrCreate(
    ['name' => 'Proveedor Reportes Uno'],
    ['is_active' => true],
);
$reportsSupplier2 = $reportsTenant->suppliers()->updateOrCreate(
    ['name' => 'Proveedor Reportes Dos'],
    ['is_active' => true],
);

$reportsPurchaseManager = app(PurchaseManager::class);
$reportsPurchase1 = $reportsPurchaseManager->create(
    $reportsTenant,
    $reportsSupplier1,
    $reportsWarehouse1,
    $reportsUser,
    ['document_number' => 'FAC-REP-1', 'purchased_at' => $reportsPurchaseDate, 'notes' => 'Compra reportes'],
    [['product_id' => $reportsProductA->id, 'quantity' => 5, 'unit_cost' => 60]],
);
$reportsPurchaseManager->receive($reportsPurchase1, $reportsStockManager, $reportsUser);

$reportsPurchase2 = $reportsPurchaseManager->create(
    $reportsTenant,
    $reportsSupplier1,
    $reportsWarehouse1,
    $reportsUser,
    ['document_number' => 'FAC-REP-2', 'purchased_at' => now()->subDay()->toDateString(), 'notes' => 'Borrador reportes'],
    [['product_id' => $reportsProductB->id, 'quantity' => 2, 'unit_cost' => 20]],
);

$reportsPurchase3 = $reportsPurchaseManager->create(
    $reportsTenant,
    $reportsSupplier2,
    $reportsWarehouse2,
    $reportsUser,
    ['document_number' => 'FAC-REP-3', 'purchased_at' => now()->subDay()->toDateString(), 'notes' => 'Cancelada reportes'],
    [['product_id' => $reportsProductA->id, 'quantity' => 1, 'unit_cost' => 60]],
);
$reportsPurchaseManager->cancel($reportsPurchase3);

app(PurchasePaymentManager::class)->register($reportsPurchase1, $reportsUser, [
    'amount' => 200,
    'method' => 'transfer',
    'reference' => 'TRF-REP',
    'notes' => 'Anticipo reportes',
    'paid_at' => $reportsPaymentDate,
]);

$reportsClosedSession = $reportsTenant->cashSessions()->where('uuid', $reportsClosedSessionUuid)->firstOrFail();
$reportsOpenSession = $reportsTenant->cashSessions()->where('uuid', $reportsOpenSessionUuid)->firstOrFail();

if ($reportsPreviousTenant !== null) {
    $reportsContext->set($reportsPreviousTenant);
} else {
    $reportsContext->forget();
}

$reportSchedulesUser = User::query()->updateOrCreate(
    ['email' => 'e2e-report-schedules@tiendaleva.test'],
    [
        'name' => 'Dueño Programados E2E',
        'password' => Hash::make($password),
        'email_verified_at' => now(),
        'is_platform_admin' => false,
    ],
);

$reportSchedulesTenant = Tenant::query()->updateOrCreate(
    ['slug' => 'e2e-report-schedules'],
    [
        'name' => 'Tienda Programados E2E',
        'domain' => 'e2e-report-schedules.localhost',
        'status' => 'active',
        'timezone' => 'America/Mexico_City',
        'currency' => 'MXN',
        'trial_ends_at' => now()->addDays(14),
    ],
);

app(TenantProvisioner::class)->provision($reportSchedulesTenant);
app(SubscriptionManager::class)->startTrial($reportSchedulesTenant, $plan);

$reportSchedulesTenant->memberships()->updateOrCreate(
    ['user_id' => $reportSchedulesUser->id],
    ['role' => 'owner'],
);

$reportSchedulesBranch1 = $reportSchedulesTenant->branches()->orderBy('id')->firstOrFail();
$reportSchedulesBranch2 = $reportSchedulesTenant->branches()->updateOrCreate(
    ['name' => 'Sucursal Programados 2'],
    ['is_active' => true],
);

DB::table('report_schedule_runs')->where('tenant_id', $reportSchedulesTenant->id)->delete();
DB::table('report_schedules')->where('tenant_id', $reportSchedulesTenant->id)->delete();

app(TenantProvisioner::class)->provision($tenant);
$tenant->refresh();
app(SubscriptionManager::class)->startTrial($tenant, $plan);

$branch = $tenant->branches()->orderBy('id')->firstOrFail();
$warehouse = $tenant->warehouses()
    ->where('branch_id', $branch->id)
    ->orderBy('id')
    ->firstOrFail();

$secondBranch = $tenant->branches()->updateOrCreate(
    ['name' => 'Sucursal E2E 2'],
    ['is_active' => true],
);

$secondWarehouse = $tenant->warehouses()->updateOrCreate(
    ['branch_id' => $secondBranch->id, 'name' => 'Almacén E2E 2'],
    ['code' => 'E2E-2', 'is_default' => false],
);

$tax = $tenant->taxes()->updateOrCreate(
    ['name' => 'IVA 16%'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$category = $tenant->categories()->updateOrCreate(
    ['name' => 'Bebidas E2E'],
    ['is_active' => true],
);

$product = $tenant->products()->updateOrCreate(
    ['sku' => 'E2E-1'],
    [
        'name' => 'Producto E2E',
        'barcode' => '7501234567890',
        'category_id' => $category->id,
        'tax_id' => $tax->id,
        'unit' => 'unit',
        'price' => 100,
        'cost' => 60,
        'track_stock' => true,
        'is_active' => true,
    ],
);

$lowStockProduct = $tenant->products()->updateOrCreate(
    ['sku' => 'E2E-LOW'],
    [
        'name' => 'Producto Stock Bajo E2E',
        'barcode' => null,
        'category_id' => $category->id,
        'tax_id' => $tax->id,
        'unit' => 'unit',
        'price' => 50,
        'cost' => 30,
        'track_stock' => true,
        'is_active' => true,
    ],
);

$stockManager = app(StockManager::class);
$stock = $product->stocks()->where('warehouse_id', $warehouse->id)->first();

if ($stock === null) {
    $stockManager->recordInitial($product, $warehouse, 50, 60, $owner, 5);
} else {
    $stockManager->adjust($product, $warehouse, 50, $owner, 'Stock base E2E');
}

$product->stocks()
    ->where('warehouse_id', $warehouse->id)
    ->update(['min_quantity' => 5]);

$lowStock = $lowStockProduct->stocks()->where('warehouse_id', $warehouse->id)->first();

if ($lowStock === null) {
    $stockManager->recordInitial($lowStockProduct, $warehouse, 2, 30, $owner, 5);
} else {
    $stockManager->adjust($lowStockProduct, $warehouse, 2, $owner, 'Stock bajo base E2E');
}

$lowStockProduct->stocks()
    ->where('warehouse_id', $warehouse->id)
    ->update(['min_quantity' => 5]);

$deviceName = 'Caja E2E';
$deviceManager = app(PosDeviceManager::class);
$existing = $tenant->posDevices()->where('name', $deviceName)->first();
$pairing = $existing !== null
    ? ['device' => $existing, 'code' => $deviceManager->refreshPairingCode($existing)]
    : $deviceManager->create($tenant, $branch, $warehouse, $deviceName);
$device = $pairing['device'];
$pairingCode = $pairing['code'];

$terminalDeviceName = 'Caja Terminal E2E';
$existingTerminalDevice = $tenant->posDevices()->where('name', $terminalDeviceName)->first();
$terminalPairing = $existingTerminalDevice !== null
    ? ['device' => $existingTerminalDevice, 'code' => $deviceManager->refreshPairingCode($existingTerminalDevice)]
    : $deviceManager->create($tenant, $branch, $warehouse, $terminalDeviceName);
$terminalDevice = $terminalPairing['device'];
$terminalPairingCode = $terminalPairing['code'];

$cashSessionManager = app(CashSessionManager::class);

CashSession::query()
    ->where('tenant_id', $tenant->id)
    ->whereIn('pos_device_id', [$device->id, $terminalDevice->id])
    ->where('status', 'open')
    ->get()
    ->each(function (CashSession $session) use ($cashSessionManager, $device, $terminalDevice): void {
        $sessionDevice = (int) $session->pos_device_id === (int) $terminalDevice->id ? $terminalDevice : $device;
        $cashSessionManager->push($sessionDevice, [[
            'uuid' => $session->uuid,
            'type' => 'closed',
            'counted_amount' => 0,
            'notes' => 'Cierre automático E2E',
            'closed_at' => now()->toIso8601String(),
        ]]);
    });

echo json_encode([
    'runId' => $runId,
    'tenantId' => $tenant->id,
    'tenantSlug' => $tenant->slug,
    'tenantName' => $tenant->name,
    'centralDomain' => (string) config('tenancy.central_domain'),
    'password' => $password,
    'branchId' => $branch->id,
    'warehouseId' => $warehouse->id,
    'secondBranchId' => $secondBranch->id,
    'secondWarehouseId' => $secondWarehouse->id,
    'categoryName' => $category->name,
    'taxName' => $tax->name,
    'productId' => $product->id,
    'productSku' => $product->sku,
    'productName' => $product->name,
    'lowStockProductId' => $lowStockProduct->id,
    'lowStockProductSku' => $lowStockProduct->sku,
    'lowStockProductName' => $lowStockProduct->name,
    'deviceId' => $device->id,
    'deviceName' => $deviceName,
    'pairingCode' => $pairingCode,
    'terminalDeviceId' => $terminalDevice->id,
    'terminalDeviceName' => $terminalDeviceName,
    'terminalPairingCode' => $terminalPairingCode,
    'cashierName' => $owner->name,
    'cashierPin' => '1234',
    'users' => [
        'owner' => ['email' => $owner->email, 'name' => $owner->name, 'pin' => '1234'],
        'admin' => ['email' => $tenantAdmin->email, 'name' => $tenantAdmin->name, 'pin' => null],
        'cashier' => ['email' => $cashier->email, 'name' => $cashier->name, 'pin' => '1234'],
        'warehouse' => ['email' => $warehouseUser->email, 'name' => $warehouseUser->name, 'pin' => null],
        'platformAdmin' => ['email' => $platformAdmin->email, 'name' => $platformAdmin->name, 'pin' => null],
    ],
    'passwordReset' => [
        'email' => $resetUser->email,
        'token' => $resetToken,
        'currentPassword' => $password,
        'newPassword' => 'password-reset-e2e',
    ],
    'settingsUser' => [
        'email' => $settingsUser->email,
        'name' => $settingsUser->name,
        'password' => $password,
    ],
    'settingsTenantId' => $settingsTenant->id,
    'settingsTenantSlug' => $settingsTenant->slug,
    'settingsTenantName' => $settingsTenant->name,
    'locationsUser' => [
        'email' => $locationsUser->email,
        'name' => $locationsUser->name,
        'password' => $password,
    ],
    'locationsTenantId' => $locationsTenant->id,
    'locationsTenantSlug' => $locationsTenant->slug,
    'locationsTenantName' => $locationsTenant->name,
    'locationsBranchName' => $locationsBranch->name,
    'locationsWarehouseName' => 'Almacén principal',
    'catalogUser' => [
        'email' => $catalogUser->email,
        'name' => $catalogUser->name,
        'password' => $password,
    ],
    'catalogTenantId' => $catalogTenant->id,
    'catalogTenantSlug' => $catalogTenant->slug,
    'catalogTenantName' => $catalogTenant->name,
    'productsUser' => [
        'email' => $productsUser->email,
        'name' => $productsUser->name,
        'password' => $password,
    ],
    'productsTenantId' => $productsTenant->id,
    'productsTenantSlug' => $productsTenant->slug,
    'productsTenantName' => $productsTenant->name,
    'productsCategoryId' => $productsCategory->id,
    'productsCategoryName' => $productsCategory->name,
    'productsTaxId' => $productsTax->id,
    'productsTaxName' => $productsTax->name,
    'productsWarehouseId' => $productsWarehouse->id,
    'productsWarehouseName' => $productsWarehouse->name,
    'importUser' => [
        'email' => $importUser->email,
        'name' => $importUser->name,
        'password' => $password,
    ],
    'importTenantId' => $importTenant->id,
    'importTenantSlug' => $importTenant->slug,
    'importTenantName' => $importTenant->name,
    'importCategoryId' => $importCategory->id,
    'importCategoryName' => $importCategory->name,
    'importTaxId' => $importTax->id,
    'importTaxName' => $importTax->name,
    'importWarehouseId' => $importWarehouse->id,
    'importWarehouseName' => $importWarehouse->name,
    'inventoryUser' => [
        'email' => $inventoryUser->email,
        'name' => $inventoryUser->name,
        'password' => $password,
    ],
    'inventoryTenantId' => $inventoryTenant->id,
    'inventoryTenantSlug' => $inventoryTenant->slug,
    'inventoryTenantName' => $inventoryTenant->name,
    'inventoryWarehouseId' => $inventoryWarehouse->id,
    'inventoryWarehouseName' => $inventoryWarehouse->name,
    'inventorySecondWarehouseId' => $inventorySecondWarehouse->id,
    'inventorySecondWarehouseName' => $inventorySecondWarehouse->name,
    'inventoryTransferProductId' => $inventoryTransferProduct->id,
    'inventoryTransferProductName' => $inventoryTransferProduct->name,
    'inventoryTransferProductSku' => $inventoryTransferProduct->sku,
    'inventoryLowProductId' => $inventoryLowProduct->id,
    'inventoryLowProductName' => $inventoryLowProduct->name,
    'inventoryLowProductSku' => $inventoryLowProduct->sku,
    'inventoryAdjustProductId' => $inventoryAdjustProduct->id,
    'inventoryAdjustProductName' => $inventoryAdjustProduct->name,
    'inventoryAdjustProductSku' => $inventoryAdjustProduct->sku,
    'suppliersUser' => [
        'email' => $suppliersUser->email,
        'name' => $suppliersUser->name,
        'password' => $password,
    ],
    'suppliersTenantId' => $suppliersTenant->id,
    'suppliersTenantSlug' => $suppliersTenant->slug,
    'suppliersTenantName' => $suppliersTenant->name,
    'suppliersWithPurchasesId' => $suppliersWithPurchases->id,
    'suppliersWithPurchasesName' => $suppliersWithPurchases->name,
    'suppliersWithPurchasesDocument' => $suppliersWithPurchases->document,
    'purchasesUser' => [
        'email' => $purchasesUser->email,
        'name' => $purchasesUser->name,
        'password' => $password,
    ],
    'purchasesTenantId' => $purchasesTenant->id,
    'purchasesTenantSlug' => $purchasesTenant->slug,
    'purchasesTenantName' => $purchasesTenant->name,
    'purchasesWarehouseId' => $purchasesWarehouse->id,
    'purchasesWarehouseName' => $purchasesWarehouse->name,
    'purchasesSupplierAId' => $purchasesSupplierA->id,
    'purchasesSupplierAName' => $purchasesSupplierA->name,
    'purchasesSupplierBId' => $purchasesSupplierB->id,
    'purchasesSupplierBName' => $purchasesSupplierB->name,
    'purchasesTaxName' => $purchasesTax->name,
    'purchasesProduct1Id' => $purchasesProduct1->id,
    'purchasesProduct1Name' => $purchasesProduct1->name,
    'purchasesProduct1Sku' => $purchasesProduct1->sku,
    'purchasesProduct1Cost' => $purchasesProduct1->cost,
    'purchasesProduct2Id' => $purchasesProduct2->id,
    'purchasesProduct2Name' => $purchasesProduct2->name,
    'purchasesProduct2Sku' => $purchasesProduct2->sku,
    'purchasesProduct2Cost' => $purchasesProduct2->cost,
    'documentsUser' => [
        'email' => $documentsUser->email,
        'name' => $documentsUser->name,
        'password' => $password,
    ],
    'documentsTenantId' => $documentsTenant->id,
    'documentsTenantSlug' => $documentsTenant->slug,
    'documentsTenantName' => $documentsTenant->name,
    'documentsWarehouseId' => $documentsWarehouse->id,
    'documentsWarehouseName' => $documentsWarehouse->name,
    'documentsSupplierId' => $documentsSupplier->id,
    'documentsSupplierName' => $documentsSupplier->name,
    'documentsSupplierDocument' => $documentsSupplier->document,
    'documentsCategoryId' => $documentsCategory->id,
    'documentsCategoryName' => $documentsCategory->name,
    'documentsTaxId' => $documentsTax->id,
    'documentsTaxName' => $documentsTax->name,
    'documentsProduct1Id' => $documentsProduct1->id,
    'documentsProduct1Name' => $documentsProduct1->name,
    'documentsProduct1Sku' => $documentsProduct1->sku,
    'documentsProduct2Id' => $documentsProduct2->id,
    'documentsProduct2Name' => $documentsProduct2->name,
    'documentsProduct2Sku' => $documentsProduct2->sku,
    'posDevicesUser' => [
        'email' => $posDevicesUser->email,
        'name' => $posDevicesUser->name,
        'password' => $password,
    ],
    'posDevicesTenantId' => $posDevicesTenant->id,
    'posDevicesTenantSlug' => $posDevicesTenant->slug,
    'posDevicesTenantName' => $posDevicesTenant->name,
    'posDevicesBranch1Id' => $posDevicesBranch1->id,
    'posDevicesBranch1Name' => $posDevicesBranch1->name,
    'posDevicesWarehouse1Id' => $posDevicesWarehouse1->id,
    'posDevicesWarehouse1Name' => $posDevicesWarehouse1->name,
    'posDevicesBranch2Id' => $posDevicesBranch2->id,
    'posDevicesBranch2Name' => $posDevicesBranch2->name,
    'posDevicesWarehouse2Id' => $posDevicesWarehouse2->id,
    'posDevicesWarehouse2Name' => $posDevicesWarehouse2->name,
    'supportUser' => [
        'email' => $supportUser->email,
        'name' => $supportUser->name,
        'password' => $password,
    ],
    'supportTenantId' => $supportTenant->id,
    'supportTenantSlug' => $supportTenant->slug,
    'supportTenantName' => $supportTenant->name,
    'teamUser' => [
        'email' => $teamOwner->email,
        'name' => $teamOwner->name,
        'password' => $password,
    ],
    'teamAdminUser' => [
        'email' => $teamAdmin->email,
        'name' => $teamAdmin->name,
        'password' => $password,
    ],
    'teamExistingUser' => [
        'email' => $teamExistingUser->email,
        'name' => $teamExistingUser->name,
        'password' => $password,
    ],
    'teamTenantId' => $teamTenant->id,
    'teamTenantSlug' => $teamTenant->slug,
    'teamTenantName' => $teamTenant->name,
    'salesUser' => [
        'email' => $salesUser->email,
        'name' => $salesUser->name,
        'password' => $password,
    ],
    'salesCashierUser' => [
        'email' => $salesCashierUser->email,
        'name' => $salesCashierUser->name,
        'password' => $password,
    ],
    'salesTenantId' => $salesTenant->id,
    'salesTenantSlug' => $salesTenant->slug,
    'salesTenantName' => $salesTenant->name,
    'salesBranchId' => $salesBranch->id,
    'salesBranchName' => $salesBranch->name,
    'salesWarehouseId' => $salesWarehouse->id,
    'salesWarehouseName' => $salesWarehouse->name,
    'salesDeviceId' => $salesDevice->id,
    'salesDeviceName' => $salesDevice->name,
    'salesSecondDeviceId' => $salesSecondDevice->id,
    'salesSecondDeviceName' => $salesSecondDevice->name,
    'salesProduct1Name' => $salesProduct1->name,
    'salesProduct1Sku' => $salesProduct1->sku,
    'salesProduct2Name' => $salesProduct2->name,
    'salesProduct2Sku' => $salesProduct2->sku,
    'salesAcceptedId' => $salesAccepted->id,
    'salesAcceptedFolio' => $salesAccepted->folio(),
    'salesNeedsReviewId' => $salesNeedsReview->id,
    'salesNeedsReviewFolio' => $salesNeedsReview->folio(),
    'salesOldDate' => $salesOldAt->toDateString(),
    'salesRecentDate' => $salesRecentAt->toDateString(),
    'salesCashierName' => $salesCashierUser->name,
    'returnsUser' => [
        'email' => $returnsUser->email,
        'name' => $returnsUser->name,
        'password' => $password,
    ],
    'returnsCashierUser' => [
        'email' => $returnsCashierUser->email,
        'name' => $returnsCashierUser->name,
        'password' => $password,
    ],
    'returnsTenantId' => $returnsTenant->id,
    'returnsTenantSlug' => $returnsTenant->slug,
    'returnsTenantName' => $returnsTenant->name,
    'returnsBranchId' => $returnsBranch->id,
    'returnsBranchName' => $returnsBranch->name,
    'returnsWarehouseId' => $returnsWarehouse->id,
    'returnsWarehouseName' => $returnsWarehouse->name,
    'returnsProductName' => $returnsProduct->name,
    'returnsProductSku' => $returnsProduct->sku,
    'returnsDeviceId' => $returnsDevice->id,
    'returnsDeviceName' => $returnsDevice->name,
    'returnsOwnerSaleId' => $returnsSales[0]->id,
    'returnsOwnerSaleFolio' => $returnsSales[0]->folio(),
    'returnsCashierSaleId' => $returnsSales[1]->id,
    'returnsCashierSaleFolio' => $returnsSales[1]->folio(),
    'returnsValidationSaleId' => $returnsSales[2]->id,
    'returnsValidationSaleFolio' => $returnsSales[2]->folio(),
    'returnsOwnerName' => $returnsUser->name,
    'returnsCashierName' => $returnsCashierUser->name,
    'cashSessionsUser' => [
        'email' => $cashSessionsUser->email,
        'name' => $cashSessionsUser->name,
        'password' => $password,
    ],
    'cashSessionsCashierUser' => [
        'email' => $cashSessionsCashierUser->email,
        'name' => $cashSessionsCashierUser->name,
        'password' => $password,
    ],
    'cashSessionsTenantId' => $cashSessionsTenant->id,
    'cashSessionsTenantSlug' => $cashSessionsTenant->slug,
    'cashSessionsTenantName' => $cashSessionsTenant->name,
    'cashSessionsBranchName' => $cashSessionsBranch->name,
    'cashSessionsWarehouseName' => $cashSessionsWarehouse->name,
    'cashSessionsProductName' => $cashSessionsProduct->name,
    'cashSessionsProductSku' => $cashSessionsProduct->sku,
    'cashSessionsClosedDeviceId' => $cashSessionsClosedDevice->id,
    'cashSessionsClosedDeviceName' => $cashSessionsClosedDevice->name,
    'cashSessionsOpenDeviceId' => $cashSessionsOpenDevice->id,
    'cashSessionsOpenDeviceName' => $cashSessionsOpenDevice->name,
    'cashSessionsClosedId' => $cashSessionsClosed->id,
    'cashSessionsOpenId' => $cashSessionsOpen->id,
    'cashSessionsClosedSaleId' => $cashSessionsClosedSale->id,
    'cashSessionsClosedSaleFolio' => $cashSessionsClosedSale->folio(),
    'cashSessionsOpenSaleId' => $cashSessionsOpenSale->id,
    'cashSessionsOpenSaleFolio' => $cashSessionsOpenSale->folio(),
    'cashSessionsOldDate' => $cashSessionsOldStart->toDateString(),
    'cashSessionsRecentDate' => $cashSessionsOpenStart->toDateString(),
    'cashSessionsOwnerName' => $cashSessionsUser->name,
    'cashSessionsCashierName' => $cashSessionsCashierUser->name,
    'reportsUser' => [
        'email' => $reportsUser->email,
        'name' => $reportsUser->name,
        'password' => $password,
    ],
    'reportsTenantId' => $reportsTenant->id,
    'reportsTenantSlug' => $reportsTenant->slug,
    'reportsTenantName' => $reportsTenant->name,
    'reportsBranch1Id' => $reportsBranch1->id,
    'reportsBranch1Name' => $reportsBranch1->name,
    'reportsWarehouse1Id' => $reportsWarehouse1->id,
    'reportsWarehouse1Name' => $reportsWarehouse1->name,
    'reportsBranch2Id' => $reportsBranch2->id,
    'reportsBranch2Name' => $reportsBranch2->name,
    'reportsWarehouse2Id' => $reportsWarehouse2->id,
    'reportsWarehouse2Name' => $reportsWarehouse2->name,
    'reportsProductAName' => $reportsProductA->name,
    'reportsProductASku' => $reportsProductA->sku,
    'reportsProductBName' => $reportsProductB->name,
    'reportsProductBSku' => $reportsProductB->sku,
    'reportsSupplier1Name' => $reportsSupplier1->name,
    'reportsSupplier2Name' => $reportsSupplier2->name,
    'reportsPurchase1Id' => $reportsPurchase1->id,
    'reportsPurchase1Document' => $reportsPurchase1->document_number,
    'reportsPurchase2Document' => $reportsPurchase2->document_number,
    'reportsPurchase3Document' => $reportsPurchase3->document_number,
    'reportsClosedSessionId' => $reportsClosedSession->id,
    'reportsOpenSessionId' => $reportsOpenSession->id,
    'reportsSaleDate' => $reportsSaleDateCarbon->toDateString(),
    'reportsReturnDate' => $reportsReturnDate,
    'reportsPurchaseDate' => $reportsPurchaseDate,
    'reportsPaymentDate' => $reportsPaymentDate,
    'reportsFromDate' => $reportsFromDate,
    'reportsToDate' => $reportsToDate,
    'reportsOwnerName' => $reportsUser->name,
    'reportsCashierName' => $reportsCashierUser->name,
    'reportSchedulesUser' => [
        'email' => $reportSchedulesUser->email,
        'name' => $reportSchedulesUser->name,
        'password' => $password,
    ],
    'reportSchedulesTenantId' => $reportSchedulesTenant->id,
    'reportSchedulesTenantSlug' => $reportSchedulesTenant->slug,
    'reportSchedulesTenantName' => $reportSchedulesTenant->name,
    'reportSchedulesBranch1Id' => $reportSchedulesBranch1->id,
    'reportSchedulesBranch1Name' => $reportSchedulesBranch1->name,
    'reportSchedulesBranch2Id' => $reportSchedulesBranch2->id,
    'reportSchedulesBranch2Name' => $reportSchedulesBranch2->name,
    'reportSchedulesOwnerEmail' => $reportSchedulesUser->email,
    'initialCatalogUser' => [
        'email' => $initialCatalogUser->email,
        'name' => $initialCatalogUser->name,
        'password' => $password,
    ],
    'initialCatalogTenantId' => $initialCatalogTenant->id,
    'initialCatalogTenantSlug' => $initialCatalogTenant->slug,
    'initialCatalogTenantName' => $initialCatalogTenant->name,
    'initialCatalogTaxId' => $initialCatalogTax->id,
    'initialCatalogTaxName' => $initialCatalogTax->name,
    'initialCatalogProduct1Barcode' => '7503000438543',
    'initialCatalogProduct1Name' => 'jugo uva',
    'initialCatalogProduct1Sku' => 'SEM-7503000438543',
    'initialCatalogProduct2Barcode' => '7503008669055',
    'initialCatalogProduct2Name' => 'Alimento Líquido de Coco',
    'initialCatalogProduct2Sku' => 'SEM-7503008669055',
    'initialCatalogDeviceId' => $initialCatalogDevice->id,
    'initialCatalogDeviceName' => $initialCatalogDeviceName,
    'initialCatalogPairingCode' => $initialCatalogPairingCode,
    'initialCatalogOwnerName' => $initialCatalogUser->name,
    'initialCatalogOwnerPin' => '1234',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
