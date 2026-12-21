<?php

/**
 * Prepara datos deterministas para la prueba Playwright del POS y publica un
 * JSON en stdout con el código de emparejamiento y el producto de prueba.
 *
 * Uso:
 *   php tests/e2e/prepare.php > tests/e2e/.state.json
 *   docker compose exec -T app php tests/e2e/prepare.php > tests/e2e/.state.json
 */

use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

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

$owner = User::query()->updateOrCreate(
    ['email' => 'e2e-owner@tiendaleva.test'],
    [
        'name' => 'Dueño E2E',
        'password' => Hash::make('password'),
        'email_verified_at' => now(),
    ],
);

$membership = $tenant->memberships()->updateOrCreate(
    ['user_id' => $owner->id],
    ['role' => 'owner'],
);

$cashierPin = '1234';
$pinSalt = Str::random(32);

$membership->update([
    'uuid' => $membership->uuid ?: (string) Str::uuid(),
    'pos_pin_salt' => $pinSalt,
    'pos_pin_hash' => hash('sha256', $pinSalt.':'.$cashierPin),
    'pos_pin_set_at' => now(),
]);

app(TenantProvisioner::class)->provision($tenant);
$tenant->refresh();

$branch = $tenant->branches()->orderBy('id')->firstOrFail();
$warehouse = $tenant->warehouses()
    ->where('branch_id', $branch->id)
    ->orderBy('id')
    ->firstOrFail();

$tax = $tenant->taxes()->firstOrCreate(
    ['name' => 'IVA 16%'],
    ['rate' => 16, 'is_included' => false, 'is_active' => true],
);

$product = $tenant->products()->firstOrCreate(
    ['sku' => 'E2E-1'],
    [
        'name' => 'Producto E2E',
        'unit' => 'unit',
        'price' => 100,
        'cost' => 60,
        'tax_id' => $tax->id,
        'track_stock' => true,
        'is_active' => true,
    ],
);

$stockManager = app(StockManager::class);
$stock = $product->stocks()->where('warehouse_id', $warehouse->id)->first();

if ($stock === null) {
    $stockManager->recordInitial($product, $warehouse, 50, 60, null, 5);
} else {
    $stockManager->adjust($product, $warehouse, 50);
}

$deviceName = 'Caja E2E';
$deviceManager = app(PosDeviceManager::class);
$existing = $tenant->posDevices()->where('name', $deviceName)->first();
$pairingCode = $existing !== null
    ? $deviceManager->refreshPairingCode($existing)
    : $deviceManager->create($tenant, $branch, $warehouse, $deviceName)['code'];

echo json_encode([
    'tenantSlug' => $tenant->slug,
    'tenantName' => $tenant->name,
    'pairingCode' => $pairingCode,
    'productSku' => $product->sku,
    'productName' => $product->name,
    'deviceName' => $deviceName,
    'cashierName' => $owner->name,
    'cashierPin' => $cashierPin,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
