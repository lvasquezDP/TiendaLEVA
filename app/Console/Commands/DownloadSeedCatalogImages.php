<?php

namespace App\Console\Commands;

use App\Services\Catalog\SeedCatalogImageService;
use Illuminate\Console\Command;

class DownloadSeedCatalogImages extends Command
{
    protected $signature = 'seed-catalog:download-images
        {--limit= : Número máximo de imágenes pendientes a encolar}
        {--retry-failed : Reintenta las descargas que fallaron}';

    protected $description = 'Encola la descarga única de imágenes del catálogo semilla compartido';

    public function handle(SeedCatalogImageService $images): int
    {
        $queued = 0;

        if ($this->option('retry-failed')) {
            $queued = $images->retryFailed();
        } else {
            $limit = $this->option('limit');
            $queued = $images->queuePending($limit !== null ? max(1, (int) $limit) : null);
        }

        $this->info("Descargas encoladas: {$queued}.");

        $stats = $images->stats();
        $size = self::formatBytes($stats['total_size_bytes']);

        $this->line("Catálogo semilla: {$stats['total']} productos · {$stats['downloaded']} con imagen descargada · {$stats['failed']} fallidas · {$stats['pending']} pendientes · {$stats['missing']} sin URL · {$size} en disco.");

        return self::SUCCESS;
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1, '.', ',').' KB';
        }

        return number_format($bytes / (1024 * 1024), 2, '.', ',').' MB';
    }
}
