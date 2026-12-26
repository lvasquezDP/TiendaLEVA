<?php

namespace App\Filament\Resources\SeedCatalogItems\Widgets;

use App\Services\Catalog\SeedCatalogImageService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SeedCatalogStatsWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $stats = app(SeedCatalogImageService::class)->stats();
        $size = $stats['total_size_bytes'] < 1048576
            ? number_format($stats['total_size_bytes'] / 1024, 1).' KB'
            : number_format($stats['total_size_bytes'] / 1048576, 2).' MB';

        return [
            Stat::make('Productos semilla', number_format($stats['total']))
                ->description('Catálogo compartido por código de barras'),
            Stat::make('Con imagen descargada', number_format($stats['downloaded']))
                ->description('Guardadas en disco del servidor')
                ->color('success'),
            Stat::make('Pendientes / fallidas', number_format($stats['pending']).' / '.number_format($stats['failed']))
                ->description("{$stats['missing']} sin URL de origen")
                ->color($stats['failed'] > 0 ? 'danger' : 'warning'),
            Stat::make('Tamaño en disco', $size)
                ->description('Imágenes originales y miniaturas'),
        ];
    }
}
