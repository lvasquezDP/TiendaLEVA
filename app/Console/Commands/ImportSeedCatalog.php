<?php

namespace App\Console\Commands;

use App\Services\Catalog\SeedCatalogImageService;
use App\Services\Catalog\SeedCatalogImporter;
use Illuminate\Console\Command;

class ImportSeedCatalog extends Command
{
    protected $signature = 'seed-catalog:import
        {file? : Ruta del CSV del catálogo semilla}
        {--download : Encola la descarga de imágenes pendientes}';

    protected $description = 'Importa o actualiza el catálogo semilla compartido desde un CSV (idempotente por código de barras)';

    public function handle(SeedCatalogImporter $importer, SeedCatalogImageService $images): int
    {
        $path = (string) ($this->argument('file') ?: config('catalog.seed.csv_path'));

        try {
            $summary = $importer->importFile($path);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Catálogo semilla procesado: {$summary['total']} filas, {$summary['created']} creadas, {$summary['updated']} actualizadas, {$summary['unchanged']} sin cambios, {$summary['skipped']} omitidas.");

        if ($this->option('download')) {
            $queued = $images->queuePending();
            $this->info("Descargas de imágenes encoladas: {$queued}.");
        }

        return self::SUCCESS;
    }
}
