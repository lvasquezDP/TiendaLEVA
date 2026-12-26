<?php

namespace App\Console\Commands;

use App\Services\Catalog\SeedCatalogImageService;
use Illuminate\Console\Command;

class SeedCatalogStats extends Command
{
    protected $signature = 'seed-catalog:stats';

    protected $description = 'Muestra el estado y tamaño en disco de las imágenes del catálogo semilla';

    public function handle(SeedCatalogImageService $images): int
    {
        $stats = $images->stats();
        $size = DownloadSeedCatalogImages::formatBytes($stats['total_size_bytes']);

        $this->line("Catálogo semilla: {$stats['total']} productos · {$stats['downloaded']} con imagen descargada · {$stats['failed']} fallidas · {$stats['pending']} pendientes · {$stats['missing']} sin URL · {$size} en disco.");

        return self::SUCCESS;
    }
}
