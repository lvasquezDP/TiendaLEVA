<?php

namespace App\Filament\Resources\SeedCatalogItems;

use App\Filament\Resources\SeedCatalogItems\Pages\ListSeedCatalogItems;
use App\Filament\Resources\SeedCatalogItems\Tables\SeedCatalogItemsTable;
use App\Models\SeedCatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SeedCatalogItemResource extends Resource
{
    protected static ?string $model = SeedCatalogItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $navigationLabel = 'Catálogo semilla';

    protected static ?string $modelLabel = 'producto semilla';

    protected static ?string $pluralModelLabel = 'catálogo semilla';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return 'Plataforma';
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) SeedCatalogItem::query()->count();
    }

    public static function table(Table $table): Table
    {
        return SeedCatalogItemsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSeedCatalogItems::route('/'),
        ];
    }
}
