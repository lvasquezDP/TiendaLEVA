<?php

namespace Tests\Feature\Tenancy;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Catalog\CatalogImportService;
use App\Services\Inventory\StockManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantCatalogImportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Warehouse $warehouse;

    private Category $category;

    private Tax $tax;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->tenant = Tenant::factory()->create();
        $this->owner = User::factory()->create();

        $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($this->tenant);
        $this->warehouse = $this->tenant->warehouses()->firstOrFail();

        $this->category = $this->tenant->categories()->create([
            'name' => 'General',
            'is_active' => true,
        ]);

        $this->tax = $this->tenant->taxes()->create([
            'name' => 'IVA 16%',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_import_page_renders_and_template_downloads(): void
    {
        $this->get(route('tenant.products.import.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/products/import')
                ->has('columns', 13)
                ->where('preview', null)
                ->where('file', null)
                ->where('maxRows', CatalogImportService::MAX_ROWS));

        $response = $this->get(route('tenant.products.import.template'));

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = (string) $response->getContent();

        $this->assertStringContainsString('nombre,sku,codigo_barras,categoria,impuesto', $content);
        $this->assertStringContainsString('Producto de ejemplo,SKU-001', $content);
    }

    public function test_upload_csv_preview_shows_create_update_and_error_rows(): void
    {
        $this->createExistingProduct('SKU-EXIST', 'Existente', 100);

        $file = $this->uploadCsv(implode("\n", [
            'nombre,sku,codigo_barras,categoria,impuesto,unidad,precio,costo,controlar_stock,activo,stock_inicial,stock_minimo',
            'Nuevo,SKU-NEW,7501111111111,General,IVA 16%,unit,150,90,1,1,10,2',
            'Existente editado,SKU-EXIST,,General,IVA 16%,unit,120,50,1,0,5,1',
            'Sin categoria,SKU-BAD,,Desconocida,IVA 16%,unit,10,0,1,1,0,0',
        ]));

        Storage::disk('local')->assertExists("imports/{$this->tenant->id}/{$file}");

        $this->get(route('tenant.products.import.preview', $file))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/products/import')
                ->where('file', $file)
                ->where('preview.summary.total', 3)
                ->where('preview.summary.create', 1)
                ->where('preview.summary.update', 1)
                ->where('preview.summary.error', 1)
                ->where('preview.rows.0.status', 'create')
                ->where('preview.rows.0.category', 'General')
                ->where('preview.rows.0.initial_stock', '10.000')
                ->where('preview.rows.1.status', 'update')
                ->where('preview.rows.2.status', 'error')
                ->has('preview.rows.2.errors', 1)
                ->where('preview.rows.2.errors.0', 'Categoría no encontrada: Desconocida.'));
    }

    public function test_confirm_import_creates_and_updates_products_with_initial_stock(): void
    {
        $existing = $this->createExistingProduct('SKU-EXIST', 'Existente', 100);
        app(StockManager::class)->recordInitial($existing, $this->warehouse, 7, 50);

        $file = $this->uploadCsv(implode("\n", [
            'nombre,sku,codigo_barras,categoria,impuesto,unidad,precio,costo,controlar_stock,activo,stock_inicial,stock_minimo',
            'Nuevo,SKU-NEW,7501111111111,General,IVA 16%,unit,150,90,1,1,10,2',
            'Existente editado,SKU-EXIST,,General,IVA 16%,unit,120,50,1,0,999,5',
        ]));

        $this->post(route('tenant.products.import.confirm', $file), [
            'warehouse_id' => $this->warehouse->id,
        ])->assertRedirect(route('tenant.products.index'))
            ->assertSessionHas('success', 'Importación completada: 1 creados, 1 actualizados.');

        $new = Product::query()->where('sku', 'SKU-NEW')->firstOrFail();

        $this->assertSame('Nuevo', $new->name);
        $this->assertSame('7501111111111', $new->barcode);
        $this->assertEquals(150, (float) $new->price);
        $this->assertEquals(90, (float) $new->cost);
        $this->assertSame($this->category->id, $new->category_id);
        $this->assertSame($this->tax->id, $new->tax_id);
        $this->assertSame('unit', $new->unit);
        $this->assertTrue($new->track_stock);
        $this->assertTrue($new->is_active);

        $newStock = Stock::query()
            ->where('product_id', $new->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->firstOrFail();

        $this->assertEquals(10, (float) $newStock->quantity);
        $this->assertEquals(2, (float) $newStock->min_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $new->id,
            'warehouse_id' => $this->warehouse->id,
            'type' => StockMovement::TYPE_INITIAL,
        ]);
        $this->assertSame(1, StockMovement::query()->where('product_id', $new->id)->count());

        $existing->refresh();

        $this->assertSame('Existente editado', $existing->name);
        $this->assertEquals(120, (float) $existing->price);
        $this->assertFalse($existing->is_active);

        $existingStock = Stock::query()
            ->where('product_id', $existing->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->firstOrFail();

        $this->assertEquals(7, (float) $existingStock->quantity);
        $this->assertSame(1, StockMovement::query()->where('product_id', $existing->id)->count());

        Storage::disk('local')->assertMissing("imports/{$this->tenant->id}/{$file}");
    }

    public function test_confirm_requires_warehouse_when_initial_stock_is_present(): void
    {
        $file = $this->uploadCsv(implode("\n", [
            'nombre,sku,unidad,precio,stock_inicial',
            'Con stock,SKU-STOCK,unit,10,5',
        ]));

        $this->post(route('tenant.products.import.confirm', $file), [])
            ->assertSessionHasErrors(['warehouse_id']);

        $this->assertDatabaseMissing('products', ['sku' => 'SKU-STOCK']);
        Storage::disk('local')->assertExists("imports/{$this->tenant->id}/{$file}");

        $this->post(route('tenant.products.import.confirm', $file), [
            'warehouse_id' => $this->warehouse->id,
        ])->assertRedirect(route('tenant.products.index'))
            ->assertSessionHas('success');

        $product = Product::query()->where('sku', 'SKU-STOCK')->firstOrFail();
        $stock = Stock::query()->where('product_id', $product->id)->where('warehouse_id', $this->warehouse->id)->firstOrFail();

        $this->assertEquals(5, (float) $stock->quantity);
    }

    public function test_invalid_rows_are_reported_and_omitted(): void
    {
        $file = $this->uploadCsv(implode("\n", [
            'nombre,sku,codigo_barras,categoria,impuesto,unidad,precio,costo,controlar_stock,activo,stock_inicial,stock_minimo',
            'Valido,SKU-OK,1234,General,IVA 16%,unit,50,20,1,1,0,0',
            'Duplicado,SKU-OK,5678,General,IVA 16%,unit,60,20,1,1,0,0',
            ',SKU-NOSKU,,General,IVA 16%,unit,10,0,1,1,0,0',
            'Unidad mala,SKU-UNIT,,General,IVA 16%,docena,10,0,1,1,0,0',
            'Categoria mala,SKU-CAT,,Nada,IVA 16%,unit,10,0,1,1,0,0',
        ]));

        $this->get(route('tenant.products.import.preview', $file))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('preview.summary.create', 1)
                ->where('preview.summary.error', 4)
                ->where('preview.rows.0.status', 'create')
                ->where('preview.rows.1.errors.0', 'SKU duplicado en el archivo.')
                ->where('preview.rows.2.errors.0', 'El nombre es obligatorio.')
                ->where('preview.rows.3.errors.0', 'Unidad no válida: docena.')
                ->where('preview.rows.4.errors.0', 'Categoría no encontrada: Nada.'));

        $this->post(route('tenant.products.import.confirm', $file), [])
            ->assertRedirect(route('tenant.products.index'))
            ->assertSessionHas('success', 'Importación completada: 1 creados, 0 actualizados, 4 filas con errores omitidas.');

        $this->assertSame(1, Product::query()->count());
        $this->assertDatabaseHas('products', ['sku' => 'SKU-OK']);
    }

    public function test_file_without_valid_rows_reports_error_and_imports_nothing(): void
    {
        $file = $this->uploadCsv(implode("\n", [
            'nombre,sku,precio',
            ',SKU-EMPTY,10',
        ]));

        $this->post(route('tenant.products.import.confirm', $file), [])
            ->assertRedirect(route('tenant.products.index'))
            ->assertSessionHas('error');

        $this->assertSame(0, Product::query()->count());
    }

    public function test_malformed_csv_is_rejected_and_upload_removed(): void
    {
        $file = $this->uploadCsv("nombre,precio\nProducto,10\n");

        $this->get(route('tenant.products.import.preview', $file))
            ->assertRedirect(route('tenant.products.import.index'))
            ->assertSessionHasErrors(['file']);

        Storage::disk('local')->assertMissing("imports/{$this->tenant->id}/{$file}");
    }

    public function test_import_is_isolated_between_tenants(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);

        $other->categories()->create(['name' => 'Privada', 'is_active' => true]);
        $otherProduct = $other->products()->create([
            'name' => 'Producto ajeno',
            'sku' => 'SKU-OTHER',
            'unit' => 'unit',
            'price' => 999,
            'cost' => 500,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $otherOwner = User::factory()->create();
        $other->memberships()->create([
            'user_id' => $otherOwner->id,
            'role' => 'owner',
        ]);

        $file = $this->uploadCsv(implode("\n", [
            'nombre,sku,categoria,precio',
            'Mismo SKU propio,SKU-OTHER,,10',
            'Categoria privada,SKU-PRIVADA,Privada,10',
        ]));

        $this->get(route('tenant.products.import.preview', $file))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('preview.summary.create', 1)
                ->where('preview.summary.update', 0)
                ->where('preview.summary.error', 1)
                ->where('preview.rows.0.status', 'create')
                ->where('preview.rows.1.errors.0', 'Categoría no encontrada: Privada.'));

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $other->slug)
            ->get(route('tenant.products.import.preview', $file))
            ->assertNotFound();

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $other->slug)
            ->post(route('tenant.products.import.confirm', $file), [])
            ->assertNotFound();

        $this->actingAs($this->owner)
            ->withHeader('X-Tenant', $this->tenant->slug)
            ->post(route('tenant.products.import.confirm', $file), [])
            ->assertRedirect(route('tenant.products.index'));

        $ownProduct = Product::query()->where('sku', 'SKU-OTHER')->firstOrFail();

        $this->assertNotSame($otherProduct->id, $ownProduct->id);
        $this->assertEquals(10, (float) $ownProduct->price);
        $this->assertEquals(999, (float) $otherProduct->fresh()->price);
        $this->assertDatabaseMissing('products', [
            'tenant_id' => $this->tenant->id,
            'sku' => 'SKU-PRIVADA',
        ]);
    }

    private function createExistingProduct(string $sku, string $name, float $price): Product
    {
        return $this->tenant->products()->create([
            'name' => $name,
            'sku' => $sku,
            'unit' => 'unit',
            'price' => $price,
            'cost' => 50,
            'category_id' => $this->category->id,
            'tax_id' => $this->tax->id,
            'track_stock' => true,
            'is_active' => true,
        ]);
    }

    private function uploadCsv(string $csv): string
    {
        $response = $this->post(route('tenant.products.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('productos.csv', $csv),
        ]);

        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('/products/import/', $location);

        return basename((string) parse_url($location, PHP_URL_PATH));
    }
}
