<?php

namespace App\Filament\Resources\Plans\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->label('Identificador')
                    ->required()
                    ->alphaDash()
                    ->maxLength(80)
                    ->unique(ignoreRecord: true)
                    ->helperText('Ejemplo: basico, pro, anual'),
                TextInput::make('price')
                    ->label('Precio')
                    ->required()
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->prefix('$'),
                Select::make('currency')
                    ->label('Moneda')
                    ->options([
                        'COP' => 'COP - Peso colombiano',
                        'USD' => 'USD - Dólar',
                        'MXN' => 'MXN - Peso mexicano',
                        'PEN' => 'PEN - Sol',
                        'ARS' => 'ARS - Peso argentino',
                        'CLP' => 'CLP - Peso chileno',
                        'EUR' => 'EUR - Euro',
                    ])
                    ->required()
                    ->default('USD'),
                Select::make('interval')
                    ->label('Periodicidad')
                    ->options([
                        'monthly' => 'Mensual',
                        'yearly' => 'Anual',
                    ])
                    ->required()
                    ->default('monthly'),
                Textarea::make('description')
                    ->label('Descripción')
                    ->rows(3)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Activo')
                    ->default(true),
            ]);
    }
}
