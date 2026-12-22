<?php

namespace App\Filament\Resources\Plans\Tables;

use App\Models\Plan;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PlansTable
{
    /**
     * @var array<string, string>
     */
    private const LIMIT_SHORT_LABELS = [
        'max_employees' => 'Empleados',
        'max_pos_devices' => 'Cajas',
        'max_warehouses' => 'Almacenes',
        'max_branches' => 'Sucursales',
        'max_products' => 'Productos',
        'max_suppliers' => 'Proveedores',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Paquete')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Identificador')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('price')
                    ->label('Precio (IVA incluido)')
                    ->formatStateUsing(fn ($state, Plan $record): string => number_format((float) $state, 2).' '.$record->currency)
                    ->sortable(),
                TextColumn::make('interval')
                    ->label('Periodicidad')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'monthly' => 'Mensual',
                        'yearly' => 'Anual',
                        default => $state,
                    }),
                TextColumn::make('limits_summary')
                    ->label('Límites')
                    ->state(fn (Plan $record): string => collect($record->limits())
                        ->map(function (?int $limit, string $key): string {
                            $label = self::LIMIT_SHORT_LABELS[$key] ?? $key;

                            return $label.': '.($limit === null ? 'Ilimitado' : (string) $limit);
                        })
                        ->implode(' · '))
                    ->wrap(),
                TextColumn::make('features_summary')
                    ->label('Funciones')
                    ->state(fn (Plan $record): string => collect($record->enabledFeatures())
                        ->map(fn (string $feature): string => Plan::FEATURES[$feature] ?? $feature)
                        ->implode(', ') ?: 'Ninguna')
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
                TextColumn::make('subscriptions_count')
                    ->label('Suscripciones')
                    ->counts('subscriptions')
                    ->alignCenter(),
                TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('is_active')
                    ->label('Estado')
                    ->options([
                        1 => 'Activos',
                        0 => 'Inactivos',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('price');
    }
}
