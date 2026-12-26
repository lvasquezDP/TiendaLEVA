<?php

namespace App\Jobs;

use App\Models\SeedCatalogItem;
use App\Services\Catalog\SeedCatalogImageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DownloadSeedCatalogImage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $seedCatalogItemId) {}

    public function handle(SeedCatalogImageService $service): void
    {
        $item = SeedCatalogItem::query()->find($this->seedCatalogItemId);

        if ($item === null) {
            return;
        }

        $service->download($item);
    }
}
