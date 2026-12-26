<?php

namespace App\Filament\Resources\SeedCatalogItems\Tables;

use App\Models\SeedCatalogItem;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SeedCatalogItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                IconColumn::make('image_available')
                    ->label('Imagen')
                    ->state(fn (SeedCatalogItem $record): bool => $record->hasImage())
                    ->boolean(),
                TextColumn::make('barcode')
                    ->label('Código de barras')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('name')
                    ->label('Producto')
                    ->searchable()
                    ->limit(45)
                    ->wrap(),
                TextColumn::make('brand')
                    ->label('Marca')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('presentation')
                    ->label('Presentación')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('category')
                    ->label('Categoría')
                    ->placeholder('—'),
                TextColumn::make('unit')
                    ->label('Unidad')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('image_status')
                    ->label('Imagen')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        SeedCatalogItem::IMAGE_DOWNLOADED => 'Descargada',
                        SeedCatalogItem::IMAGE_FAILED => 'Falló',
                        SeedCatalogItem::IMAGE_MISSING => 'Sin imagen',
                        default => 'Pendiente',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        SeedCatalogItem::IMAGE_DOWNLOADED => 'success',
                        SeedCatalogItem::IMAGE_FAILED => 'danger',
                        SeedCatalogItem::IMAGE_MISSING => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('image_size_bytes')
                    ->label('Tamaño')
                    ->formatStateUsing(fn ($state): string => $state ? number_format(((int) $state) / 1024, 1).' KB' : '—')
                    ->alignEnd(),
                TextColumn::make('image_error')
                    ->label('Error')
                    ->limit(60)
                    ->tooltip(fn (SeedCatalogItem $record): ?string => $record->image_error)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source')
                    ->label('Fuente')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source_url')
                    ->label('Atribución')
                    ->limit(40)
                    ->url(fn (SeedCatalogItem $record): ?string => $record->source_url, shouldOpenInNewTab: true)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('image_fetched_at')
                    ->label('Descargada')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('image_status')
                    ->label('Estado de imagen')
                    ->options([
                        SeedCatalogItem::IMAGE_DOWNLOADED => 'Descargada',
                        SeedCatalogItem::IMAGE_PENDING => 'Pendiente',
                        SeedCatalogItem::IMAGE_FAILED => 'Falló',
                        SeedCatalogItem::IMAGE_MISSING => 'Sin imagen',
                    ]),
                SelectFilter::make('category')
                    ->label('Categoría')
                    ->options(fn (): array => SeedCatalogItem::query()
                        ->whereNotNull('category')
                        ->where('category', '!=', '')
                        ->orderBy('category')
                        ->distinct()
                        ->pluck('category', 'category')
                        ->all()),
            ])
            ->defaultSort('category')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->striped();
    }
}
