<?php

namespace App\Filament\Resources\SeedCatalogItems\Pages;

use App\Filament\Resources\SeedCatalogItems\SeedCatalogItemResource;
use App\Filament\Resources\SeedCatalogItems\Widgets\SeedCatalogStatsWidget;
use App\Services\Catalog\SeedCatalogImageService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ListSeedCatalogItems extends ListRecords
{
    protected static string $resource = SeedCatalogItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadPending')
                ->label('Descargar pendientes')
                ->icon(Heroicon::OutlinedCloudArrowDown)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Descargar imágenes pendientes')
                ->modalDescription('Se encolará la descarga de las imágenes pendientes del catálogo semilla compartido.')
                ->action(function (SeedCatalogImageService $images): void {
                    $count = $images->queuePending();

                    Notification::make()
                        ->title("{$count} descargas encoladas")
                        ->success()
                        ->send();
                }),
            Action::make('retryFailed')
                ->label('Reintentar fallidas')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Reintentar descargas fallidas')
                ->modalDescription('Se reintentarán las imágenes que fallaron al descargarse.')
                ->action(function (SeedCatalogImageService $images): void {
                    $count = $images->retryFailed();

                    Notification::make()
                        ->title("{$count} descargas fallidas reencoladas")
                        ->success()
                        ->send();
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SeedCatalogStatsWidget::class,
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(1)
                    ->schema($this->getWidgetsSchemaComponents($this->getHeaderWidgets())),
                EmbeddedTable::make(),
            ]);
    }
}
