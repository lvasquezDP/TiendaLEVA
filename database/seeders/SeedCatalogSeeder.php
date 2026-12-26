<?php

namespace Database\Seeders;

use App\Services\Catalog\SeedCatalogImageService;
use App\Services\Catalog\SeedCatalogImporter;
use Illuminate\Database\Seeder;

class SeedCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $path = (string) config('catalog.seed.csv_path');

        if (! is_file($path)) {
            $this->command?->warn("No se encontró el CSV del catálogo semilla en {$path}; se omite.");

            return;
        }

        $summary = app(SeedCatalogImporter::class)->importFile($path);
        $this->command?->info("Catálogo semilla: {$summary['created']} creados, {$summary['updated']} actualizados, {$summary['unchanged']} sin cambios.");

        $queued = app(SeedCatalogImageService::class)->queuePending();
        $this->command?->info("Descargas de imágenes encoladas: {$queued}.");
    }
}
