<?php

namespace Tests\Feature\Tenancy;

use App\Exceptions\PlanLimitException;
use App\Jobs\DownloadSeedCatalogImage;
use App\Models\Plan;
use App\Models\Product;
use App\Models\SeedCatalogItem;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\Catalog\InitialCatalogService;
use App\Services\Catalog\ProductImageService;
use App\Services\Catalog\SeedCatalogImageService;
use App\Services\Catalog\SeedCatalogImporter;
use App\Services\Inventory\StockManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SeedCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_seed_catalog_import_is_idempotent_and_preserves_text_barcodes(): void
    {
        $path = $this->writeCsv([
            'codigo_barras,nombre,marca,presentacion,categoria,unidad,precio_venta,costo,iva,clave_sat,imagen_url,fuente,fuente_url,completitud,escaneos',
            '012345678905,Producto con cero inicial,Marca A,200 ml,Bebidas,pieza,,,,,https://images.openfoodfacts.org/a.jpg,open_food_facts,https://mx.openfoodfacts.org/producto/012345678905,0.90,2',
            '7501111111111,Galletas de prueba,Marca B,150 g,Botanas y dulces,pieza,,,,,,open_food_facts,https://mx.openfoodfacts.org/producto/7501111111111,0.80,1',
        ]);

        $this->artisan('seed-catalog:import', ['file' => $path])->assertSuccessful();

        $this->assertSame(2, SeedCatalogItem::query()->count());
        $first = SeedCatalogItem::query()->where('barcode', '012345678905')->firstOrFail();
        $this->assertSame('012345678905', $first->barcode);
        $this->assertSame('open_food_facts', $first->source);
        $this->assertSame('https://mx.openfoodfacts.org/producto/012345678905', $first->source_url);
        $this->assertSame(SeedCatalogItem::IMAGE_PENDING, $first->image_status);

        $second = SeedCatalogItem::query()->where('barcode', '7501111111111')->firstOrFail();
        $this->assertSame(SeedCatalogItem::IMAGE_MISSING, $second->image_status);

        $this->artisan('seed-catalog:import', ['file' => $path])->assertSuccessful();
        $this->assertSame(2, SeedCatalogItem::query()->count());

        $summary = app(SeedCatalogImporter::class)->importFile($path);
        $this->assertSame(0, $summary['created']);
        $this->assertSame(0, $summary['updated']);
        $this->assertSame(2, $summary['unchanged']);
    }

    public function test_tenant_can_browse_and_import_seed_catalog_skipping_duplicates_and_creating_categories(): void
    {
        [$tenant, $owner] = $this->makeTenant();
        $tax = $tenant->taxes()->create([
            'name' => 'IVA 16%',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);
        $this->seedStorageImage('seed-catalog/images/7501234567890.png', 'seed-catalog/thumbs/7501234567890.jpg');
        $this->createSeedItem('7501234567890', 'Jugo de uva', 'Bebidas', [
            'brand' => 'Marca Uva',
            'presentation' => '1 litro',
            'image_status' => SeedCatalogItem::IMAGE_DOWNLOADED,
            'image_path' => 'seed-catalog/images/7501234567890.png',
            'image_thumb_path' => 'seed-catalog/thumbs/7501234567890.jpg',
            'image_checksum' => str_repeat('a', 64),
            'image_size_bytes' => 1234,
        ]);
        $this->createSeedItem('7509999999999', 'Refresco nuevo', 'Bebidas');

        $existing = $tenant->products()->create([
            'name' => 'Jugo ya existente',
            'sku' => 'EXIST-1',
            'barcode' => '7501234567890',
            'unit' => 'unit',
            'price' => 35,
            'cost' => 20,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $this->actingAs($owner)->withHeader('X-Tenant', $tenant->slug);

        $this->get(route('tenant.products.catalog.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/products/initial-catalog')
                ->where('totalSeedItems', 2)
                ->where('totalSeedWithImage', 1)
                ->has('categories', 1)
                ->where('categories.0.name', 'Bebidas')
                ->where('categories.0.total', 2)
                ->where('productCount', 1)
                ->where('productLimit', null)
                ->where('existingBarcodes.0', '7501234567890')
                ->has('items.data', 2));

        $this->post(route('tenant.products.catalog.import'), [
            'barcodes' => ['7501234567890', '7509999999999'],
            'tax_id' => $tax->id,
        ])->assertRedirect(route('tenant.products.catalog.price-capture'))
            ->assertSessionHas('success');

        $existing->refresh();
        $this->assertSame('35.00', $existing->price);
        $this->assertSame('Jugo ya existente', $existing->name);

        $imported = $tenant->products()->where('barcode', '7509999999999')->firstOrFail();
        $this->assertSame('Refresco nuevo', $imported->name);
        $this->assertSame('SEM-7509999999999', $imported->sku);
        $this->assertSame('0.00', $imported->price);
        $this->assertFalse($imported->is_active);
        $this->assertSame('Marca', $imported->brand);
        $this->assertSame('1 pieza', $imported->presentation);
        $this->assertSame($tax->id, $imported->tax_id);
        $this->assertSame('unit', $imported->unit);
        $this->assertSame(SeedCatalogItem::IMAGE_PENDING, SeedCatalogItem::query()->where('barcode', '7509999999999')->value('image_status'));

        $category = $tenant->categories()->where('name', 'Bebidas')->firstOrFail();
        $this->assertSame($category->id, $imported->category_id);
        $this->assertSame(2, $tenant->products()->count());

        $this->post(route('tenant.products.catalog.import'), [
            'barcodes' => ['7501234567890'],
            'tax_id' => $tax->id,
        ])->assertRedirect(route('tenant.products.catalog.index'))
            ->assertSessionHas('error');
        $this->assertSame(2, $tenant->products()->count());

        $this->post(route('tenant.products.catalog.import'), [
            'barcodes' => ['7501234567890', '7501234567890'],
            'tax_id' => $tax->id,
        ]);
    }

    public function test_import_links_seed_image_and_attribution_when_downloaded(): void
    {
        [$tenant, $owner] = $this->makeTenant();
        $this->seedStorageImage('seed-catalog/images/7502222222222.png', 'seed-catalog/thumbs/7502222222222.jpg');
        $item = $this->createSeedItem('7502222222222', 'Agua', 'Bebidas', [
            'image_status' => SeedCatalogItem::IMAGE_DOWNLOADED,
            'image_path' => 'seed-catalog/images/7502222222222.png',
            'image_thumb_path' => 'seed-catalog/thumbs/7502222222222.jpg',
            'image_checksum' => str_repeat('b', 64),
            'image_size_bytes' => 2048,
            'image_url' => 'https://images.openfoodfacts.org/agua.jpg',
            'source' => 'open_food_facts',
            'source_url' => 'https://mx.openfoodfacts.org/producto/7502222222222',
        ]);

        $result = app(InitialCatalogService::class)->import($tenant, $owner, ['7502222222222'], null);
        $this->assertSame(1, $result['created']);

        $product = $tenant->products()->where('barcode', '7502222222222')->firstOrFail();
        $this->assertSame($item->id, $product->seed_catalog_item_id);
        $this->assertSame('seed_catalog', $product->image_source);
        $this->assertSame('https://images.openfoodfacts.org/agua.jpg', $product->image_source_url);
        $this->assertSame('seed-catalog/thumbs/7502222222222.jpg', $product->image_thumb_path);
        $this->assertTrue($product->hasImage());

        $this->actingAs($owner)->withHeader('X-Tenant', $tenant->slug);
        $this->get(route('tenant.products.catalog.image', $item))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('tenant.products.image', $product))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_initial_catalog_import_respects_plan_product_limit(): void
    {
        $plan = Plan::factory()->create(['max_products' => 1]);
        [$tenant, $owner] = $this->makeTenant($plan);
        $this->createSeedItem('7503333333333', 'Producto A', 'Despensa');
        $this->createSeedItem('7504444444444', 'Producto B', 'Despensa');

        $this->actingAs($owner)->withHeader('X-Tenant', $tenant->slug);

        $this->get(route('tenant.products.catalog.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('productCount', 0)
                ->where('productLimit', 1));

        try {
            app(InitialCatalogService::class)->import($tenant, $owner, ['7503333333333', '7504444444444'], null);
            $this->fail('Se esperaba PlanLimitException.');
        } catch (PlanLimitException $exception) {
            $this->assertStringContainsString('Productos', $exception->getMessage());
        }

        $this->assertSame(0, $tenant->products()->count());

        $result = app(InitialCatalogService::class)->import($tenant, $owner, ['7503333333333'], null);
        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $tenant->products()->count());
    }

    public function test_price_capture_activates_pending_products_and_records_initial_stock_through_stock_manager(): void
    {
        [$tenant, $owner] = $this->makeTenant();
        $warehouse = $tenant->warehouses()->firstOrFail();
        $tax = $tenant->taxes()->create([
            'name' => 'IVA 16%',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);
        $this->createSeedItem('7505555555555', 'Café molido', 'Despensa');
        $this->createSeedItem('7506666666666', 'Té verde', 'Despensa');

        $service = app(InitialCatalogService::class);
        $service->import($tenant, $owner, ['7505555555555', '7506666666666'], $tax->id);

        $coffee = $tenant->products()->where('barcode', '7505555555555')->firstOrFail();
        $tea = $tenant->products()->where('barcode', '7506666666666')->firstOrFail();

        $this->actingAs($owner)->withHeader('X-Tenant', $tenant->slug);

        $this->get(route('tenant.products.catalog.price-capture'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/products/price-capture')
                ->where('pendingCount', 2)
                ->has('products.data', 2));

        $this->post(route('tenant.products.catalog.price-capture.save'), [
            'warehouse_id' => $warehouse->id,
            'rows' => [
                [
                    'id' => $coffee->id,
                    'price' => '89.50',
                    'cost' => '60.00',
                    'tax_id' => $tax->id,
                    'initial_stock' => '12',
                ],
                [
                    'id' => $tea->id,
                    'price' => '45.00',
                ],
            ],
        ])->assertRedirect(route('tenant.products.catalog.price-capture'))
            ->assertSessionHas('success');

        $coffee->refresh();
        $this->assertSame('89.50', $coffee->price);
        $this->assertSame('60.00', $coffee->cost);
        $this->assertSame($tax->id, $coffee->tax_id);
        $this->assertTrue($coffee->is_active);
        $this->assertDatabaseHas('stocks', [
            'tenant_id' => $tenant->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $coffee->id,
            'quantity' => 12,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'tenant_id' => $tenant->id,
            'product_id' => $coffee->id,
            'type' => StockMovement::TYPE_INITIAL,
            'quantity' => 12,
        ]);
        $tea->refresh();
        $this->assertSame('45.00', $tea->price);
        $this->assertSame($tax->id, $tea->tax_id);
        $this->assertTrue($tea->is_active);
        $this->assertSame(0, $tea->stockMovements()->count());

        // Un producto ya activado con precio no se sobrescribe si se reenvía.
        $this->post(route('tenant.products.catalog.price-capture.save'), [
            'rows' => [['id' => $coffee->id, 'price' => '1.00']],
        ])->assertSessionHas('error');
        $this->assertSame('89.50', $coffee->fresh()->price);

        // Precio cero no es válido para activar.
        $this->post(route('tenant.products.catalog.price-capture.save'), [
            'rows' => [['id' => $this->createPendingProduct($tenant)->id, 'price' => '0']],
        ])->assertSessionHasErrors('rows.0.price');
    }

    public function test_price_capture_does_not_overwrite_stock_of_product_with_movements(): void
    {
        [$tenant, $owner] = $this->makeTenant();
        $warehouse = $tenant->warehouses()->firstOrFail();
        $product = $this->createPendingProduct($tenant, ['barcode' => '7507777777777']);
        app(StockManager::class)->recordInitial($product, $warehouse, 5, 10);

        $result = app(InitialCatalogService::class)->capturePrices($tenant, $owner, [
            ['id' => $product->id, 'price' => '25', 'initial_stock' => '99'],
        ], $warehouse->id);

        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['stock_recorded']);
        $this->assertSame(5.0, (float) $product->stocks()->sum('quantity'));
    }

    public function test_initial_catalog_and_images_are_isolated_between_tenants(): void
    {
        [$tenantA, $ownerA] = $this->makeTenant();
        [$tenantB, $ownerB] = $this->makeTenant();
        $this->createSeedItem('7508888888888', 'Producto compartido', 'Bebidas');

        $this->actingAs($ownerA)->withHeader('X-Tenant', $tenantA->slug);
        $this->post(route('tenant.products.catalog.import'), ['barcodes' => ['7508888888888']]);
        $productA = $tenantA->products()->where('barcode', '7508888888888')->firstOrFail();

        $this->actingAs($ownerA)->withHeader('X-Tenant', $tenantA->slug);
        $this->put(route('tenant.products.update', $productA), [
            'name' => 'Producto de tienda A',
            'sku' => $productA->sku,
            'barcode' => $productA->barcode,
            'unit' => 'unit',
            'price' => '10',
            'is_active' => true,
        ])->assertRedirect(route('tenant.products.index'));

        $this->actingAs($ownerB)->withHeader('X-Tenant', $tenantB->slug);
        $this->get(route('tenant.products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 0));
        $this->get(route('tenant.products.edit', $productA))->assertNotFound();
        $this->get(route('tenant.products.image', $productA))->assertNotFound();

        // La tienda B ve el catálogo semilla compartido pero crea su propio producto.
        $this->get(route('tenant.products.catalog.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('existingBarcodes', [])
                ->has('items.data', 1));
        $this->post(route('tenant.products.catalog.import'), ['barcodes' => ['7508888888888']])
            ->assertRedirect(route('tenant.products.catalog.price-capture'));
        $productB = $tenantB->products()->where('barcode', '7508888888888')->firstOrFail();
        $this->assertNotSame($productA->id, $productB->id);
        $this->assertSame('0.00', $productB->price);
    }

    public function test_seed_image_download_success_failure_and_retry_with_http_fake(): void
    {
        Queue::fake();
        $image = $this->pngBytes();
        $item = $this->createSeedItem('7501010101010', 'Producto con imagen', 'Bebidas', [
            'image_url' => 'https://images.openfoodfacts.org/foto.png',
            'image_status' => SeedCatalogItem::IMAGE_PENDING,
        ]);

        [$tenant] = $this->makeTenant();
        $product = $tenant->products()->create([
            'name' => 'Producto tienda',
            'sku' => 'SEM-7501010101010',
            'barcode' => '7501010101010',
            'unit' => 'unit',
            'price' => 0,
            'cost' => 0,
            'track_stock' => true,
            'is_active' => false,
            'seed_catalog_item_id' => $item->id,
            'image_source' => 'seed_catalog',
        ]);

        Http::fake([
            'images.openfoodfacts.org/foto.png' => Http::response($image, 200, ['Content-Type' => 'image/png']),
            'images.openfoodfacts.org/roto.png' => Http::sequence()
                ->push('<html>error</html>', 200, ['Content-Type' => 'text/html'])
                ->push($image, 200, ['Content-Type' => 'image/png']),
        ]);

        $service = app(SeedCatalogImageService::class);
        $this->assertTrue($service->download($item));
        $item->refresh();

        $this->assertSame(SeedCatalogItem::IMAGE_DOWNLOADED, $item->image_status);
        $this->assertSame(hash('sha256', $image), $item->image_checksum);
        $this->assertNotNull($item->image_path);
        $this->assertNotNull($item->image_thumb_path);
        $this->assertNull($item->image_error);
        $this->assertGreaterThan(0, $item->image_size_bytes);
        Storage::disk('local')->assertExists($item->image_path);
        Storage::disk('local')->assertExists($item->image_thumb_path);

        $product->refresh();
        $this->assertSame($item->image_thumb_path, $product->image_thumb_path);
        $this->assertTrue($product->hasImage());

        $stats = $service->stats();
        $this->assertSame(1, $stats['downloaded']);
        $this->assertSame($item->image_size_bytes, $stats['total_size_bytes']);

        $failing = $this->createSeedItem('7502020202020', 'Producto que falla', 'Bebidas', [
            'image_url' => 'https://images.openfoodfacts.org/roto.png',
            'image_status' => SeedCatalogItem::IMAGE_PENDING,
        ]);

        $this->assertFalse($service->download($failing));
        $failing->refresh();
        $this->assertSame(SeedCatalogItem::IMAGE_FAILED, $failing->image_status);
        $this->assertNotNull($failing->image_error);
        $this->assertStringContainsString('no es una imagen', (string) $failing->image_error);

        $this->assertSame(1, $service->retryFailed());
        Queue::assertPushed(DownloadSeedCatalogImage::class, fn (DownloadSeedCatalogImage $job): bool => $job->seedCatalogItemId === $failing->id);
        $this->assertSame(SeedCatalogItem::IMAGE_PENDING, $failing->fresh()->image_status);

        $retried = $service->download($failing->fresh());
        $this->assertTrue($retried, (string) $failing->fresh()->image_error);
        $this->assertSame(SeedCatalogItem::IMAGE_DOWNLOADED, $failing->fresh()->image_status);
    }

    public function test_seed_image_download_rejects_disallowed_hosts(): void
    {
        $item = $this->createSeedItem('7503030303030', 'Host ajeno', 'Bebidas', [
            'image_url' => 'https://evil.example.com/foto.png',
            'image_status' => SeedCatalogItem::IMAGE_PENDING,
        ]);

        Http::fake();

        $this->assertFalse(app(SeedCatalogImageService::class)->download($item));
        Http::assertNothingSent();
        $this->assertSame(SeedCatalogItem::IMAGE_FAILED, $item->fresh()->image_status);
        $this->assertStringContainsString('dominio', (string) $item->fresh()->image_error);
    }

    public function test_pos_sync_includes_thumbnail_url_and_serves_authenticated_product_image(): void
    {
        [$tenant, $owner] = $this->makeTenant();
        [$otherTenant] = $this->makeTenant();
        $branch = $tenant->branches()->firstOrFail();
        $warehouse = $tenant->warehouses()->firstOrFail();
        $otherBranch = $otherTenant->branches()->firstOrFail();
        $otherWarehouse = $otherTenant->warehouses()->firstOrFail();

        $manager = app(PosDeviceManager::class);
        $created = $manager->create($tenant, $branch, $warehouse, 'Caja Imagen');
        $token = $manager->pair($tenant, $created['code'])['token'];
        $otherCreated = $manager->create($otherTenant, $otherBranch, $otherWarehouse, 'Caja Otra');
        $otherToken = $manager->pair($otherTenant, $otherCreated['code'])['token'];

        $product = $tenant->products()->create([
            'name' => 'Producto con foto',
            'sku' => 'FOTO-1',
            'barcode' => '7504040404040',
            'unit' => 'unit',
            'price' => 25,
            'cost' => 10,
            'track_stock' => true,
            'is_active' => true,
        ]);
        $withoutImage = $tenant->products()->create([
            'name' => 'Producto sin foto',
            'sku' => 'FOTO-2',
            'unit' => 'unit',
            'price' => 15,
            'cost' => 5,
            'track_stock' => true,
            'is_active' => true,
        ]);
        $zeroPriceActive = $tenant->products()->create([
            'name' => 'Producto sin precio activo por error',
            'sku' => 'FOTO-3',
            'unit' => 'unit',
            'price' => 0,
            'cost' => 0,
            'track_stock' => true,
            'is_active' => true,
        ]);

        app(ProductImageService::class)->attachUpload(
            $product,
            UploadedFile::fake()->image('producto.jpg', 200, 200),
        );
        $product->refresh();

        $tenantSlug = $tenant->slug;

        $response = $this->withHeader('X-Tenant', $tenantSlug)
            ->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('api.pos.sync.pull'));

        $response->assertOk();
        $products = collect($response->json('changes.products'))->keyBy('sku');
        $payload = $products['FOTO-1'];
        $this->assertStringContainsString('/api/pos/products/'.$product->uuid.'/image', (string) $payload['image_thumb_url']);
        $this->assertNotNull($payload['image_version']);
        $this->assertNull($products['FOTO-2']['image_thumb_url']);
        $this->assertFalse($products['FOTO-3']['is_active']);

        $this->withHeader('X-Tenant', $tenantSlug)
            ->withHeader('Authorization', 'Bearer '.$token)
            ->get(route('api.pos.products.image', ['product' => $product->uuid]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->withHeader('X-Tenant', $tenantSlug)
            ->withHeader('Authorization', 'Bearer '.$token)
            ->get(route('api.pos.products.image', ['product' => $withoutImage->uuid]))
            ->assertNotFound();

        // Otra tienda/terminal no puede servir la imagen de este producto.
        $this->withHeader('X-Tenant', $otherTenant->slug)
            ->withHeader('Authorization', 'Bearer '.$otherToken)
            ->get(route('api.pos.products.image', ['product' => $product->uuid]))
            ->assertNotFound();
    }

    public function test_product_image_can_be_uploaded_replaced_and_removed_and_is_scoped_to_tenant(): void
    {
        [$tenant, $owner] = $this->makeTenant();
        $this->actingAs($owner)->withHeader('X-Tenant', $tenant->slug);

        $this->post(route('tenant.products.store'), [
            'name' => 'Producto con imagen propia',
            'sku' => 'IMG-1',
            'unit' => 'unit',
            'price' => '20',
            'cost' => '5',
            'track_stock' => false,
            'is_active' => true,
            'image' => UploadedFile::fake()->image('foto.png', 300, 200),
        ])->assertRedirect(route('tenant.products.index'));

        $product = $tenant->products()->where('sku', 'IMG-1')->firstOrFail();
        $this->assertSame('tenant_upload', $product->image_source);
        $this->assertNotNull($product->image_path);
        $this->assertStringStartsWith("tenant-products/{$tenant->id}/", $product->image_path);
        Storage::disk('local')->assertExists($product->image_path);
        Storage::disk('local')->assertExists($product->image_thumb_path);

        $oldPath = $product->image_path;
        $this->put(route('tenant.products.update', $product), [
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => 'unit',
            'price' => '20',
            'cost' => '5',
            'track_stock' => false,
            'is_active' => true,
            'image' => UploadedFile::fake()->image('nueva.jpg', 150, 150),
        ])->assertRedirect(route('tenant.products.index'));

        $product->refresh();
        $this->assertNotSame($oldPath, $product->image_path);
        Storage::disk('local')->assertMissing($oldPath);

        $this->put(route('tenant.products.update', $product), [
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => 'unit',
            'price' => '20',
            'cost' => '5',
            'track_stock' => false,
            'is_active' => true,
            'remove_image' => true,
        ])->assertRedirect(route('tenant.products.index'));

        $product->refresh();
        $this->assertNull($product->image_path);
        $this->assertNull($product->image_thumb_path);
        $this->assertNull($product->image_source);

        $this->post(route('tenant.products.store'), [
            'name' => 'Imagen inválida',
            'sku' => 'IMG-2',
            'unit' => 'unit',
            'price' => '20',
            'track_stock' => false,
            'is_active' => true,
            'image' => UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('image');

        $this->post(route('tenant.products.store'), [
            'name' => 'Imagen pesada',
            'sku' => 'IMG-3',
            'unit' => 'unit',
            'price' => '20',
            'track_stock' => false,
            'is_active' => true,
            'image' => UploadedFile::fake()->image('grande.jpg')->size(6000),
        ])->assertSessionHasErrors('image');
    }

    public function test_active_product_with_zero_price_is_rejected(): void
    {
        [$tenant, $owner] = $this->makeTenant();
        $this->actingAs($owner)->withHeader('X-Tenant', $tenant->slug);

        $this->post(route('tenant.products.store'), [
            'name' => 'Precio cero',
            'sku' => 'CERO-1',
            'unit' => 'unit',
            'price' => '0',
            'is_active' => true,
        ])->assertSessionHasErrors('price');

        $this->assertSame(0, $tenant->products()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: Tenant, 1: User}
     */
    private function makeTenant(?Plan $plan = null): array
    {
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $owner->id, 'role' => 'owner']);
        app(TenantProvisioner::class)->provision($tenant);

        if ($plan !== null) {
            app(SubscriptionManager::class)->startTrial($tenant, $plan);
        }

        return [$tenant, $owner];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSeedItem(string $barcode, string $name, string $category, array $overrides = []): SeedCatalogItem
    {
        return SeedCatalogItem::query()->create(array_merge([
            'barcode' => $barcode,
            'name' => $name,
            'brand' => 'Marca',
            'presentation' => '1 pieza',
            'category' => $category,
            'unit' => 'pieza',
            'image_status' => SeedCatalogItem::IMAGE_PENDING,
            'source' => 'open_food_facts',
            'source_url' => "https://mx.openfoodfacts.org/producto/{$barcode}",
        ], $overrides));
    }

    private function createPendingProduct(Tenant $tenant, array $overrides = []): Product
    {
        return $tenant->products()->create(array_merge([
            'name' => 'Producto pendiente',
            'sku' => 'PEND-'.uniqid(),
            'barcode' => '7500000000001',
            'unit' => 'unit',
            'price' => 0,
            'cost' => 0,
            'track_stock' => true,
            'is_active' => false,
        ], $overrides));
    }

    /**
     * @param  list<string>  $lines
     */
    private function writeCsv(array $lines): string
    {
        $path = tempnam(sys_get_temp_dir(), 'seed-catalog-').'.csv';
        file_put_contents($path, implode("\r\n", $lines)."\r\n");

        return $path;
    }

    private function seedStorageImage(string $imagePath, string $thumbPath): void
    {
        Storage::disk('local')->put($imagePath, $this->pngBytes());
        Storage::disk('local')->put($thumbPath, $this->pngBytes());
    }

    private function pngBytes(): string
    {
        $image = imagecreatetruecolor(8, 8);
        $color = imagecolorallocate($image, 200, 40, 40);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
