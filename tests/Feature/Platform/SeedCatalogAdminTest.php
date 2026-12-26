<?php

namespace Tests\Feature\Platform;

use App\Filament\Resources\SeedCatalogItems\Pages\ListSeedCatalogItems;
use App\Filament\Resources\SeedCatalogItems\Widgets\SeedCatalogStatsWidget;
use App\Jobs\DownloadSeedCatalogImage;
use App\Models\SeedCatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SeedCatalogAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_see_seed_catalog_stats_and_retry_failed_downloads(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $downloaded = SeedCatalogItem::query()->create([
            'barcode' => '7501111111111',
            'name' => 'Con imagen',
            'category' => 'Bebidas',
            'image_url' => 'https://images.openfoodfacts.org/ok.png',
            'image_status' => SeedCatalogItem::IMAGE_DOWNLOADED,
            'image_path' => 'seed-catalog/images/7501111111111.png',
            'image_thumb_path' => 'seed-catalog/thumbs/7501111111111.jpg',
            'image_size_bytes' => 2048,
        ]);
        $failed = SeedCatalogItem::query()->create([
            'barcode' => '7502222222222',
            'name' => 'Fallida',
            'category' => 'Bebidas',
            'image_url' => 'https://images.openfoodfacts.org/fail.png',
            'image_status' => SeedCatalogItem::IMAGE_FAILED,
            'image_error' => 'Error de red',
        ]);

        $this->actingAs($admin);

        $this->get('/admin/seed-catalog-items')->assertOk();

        Livewire::actingAs($admin)
            ->test(SeedCatalogStatsWidget::class)
            ->assertSee('Productos semilla')
            ->assertSee('2')
            ->assertSee('Con imagen descargada')
            ->assertSee('1');

        Livewire::actingAs($admin)
            ->test(ListSeedCatalogItems::class)
            ->assertCanSeeTableRecords([$downloaded, $failed])
            ->callAction('retryFailed');

        $failed->refresh();
        $this->assertSame(SeedCatalogItem::IMAGE_PENDING, $failed->image_status);
        $this->assertNull($failed->image_error);
        Queue::assertPushed(DownloadSeedCatalogImage::class, fn (DownloadSeedCatalogImage $job): bool => $job->seedCatalogItemId === $failed->id);
    }

    public function test_regular_user_cannot_access_seed_catalog_admin(): void
    {
        $user = User::factory()->create(['is_platform_admin' => false]);

        $this->actingAs($user)->get('/admin/seed-catalog-items')->assertForbidden();
    }
}
