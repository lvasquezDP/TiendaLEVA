<?php

namespace App\Filament\Resources\Plans\Schemas;

use App\Models\Plan;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        $limitFields = [];

        foreach (Plan::LIMITS as $key => $label) {
            $limitFields[] = TextInput::make($key)
                ->label($label)
                ->integer()
                ->minValue(0)
                ->nullable()
                ->helperText('Vacío = ilimitado; 0 = no permitido.');
        }

        return $schema
            ->components([
                Section::make('Datos del paquete')
                    ->schema([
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
                            ->label('Precio (IVA incluido)')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->prefix('$')
                            ->helperText('Precio del paquete con IVA incluido. Se cobra de forma mensual.'),
                        Select::make('currency')
                            ->label('Moneda')
                            ->options([
                                'MXN' => 'MXN - Peso mexicano',
                                'COP' => 'COP - Peso colombiano',
                                'USD' => 'USD - Dólar',
                                'PEN' => 'PEN - Sol',
                                'ARS' => 'ARS - Peso argentino',
                                'CLP' => 'CLP - Peso chileno',
                                'EUR' => 'EUR - Euro',
                            ])
                            ->required()
                            ->default('MXN'),
                        Select::make('interval')
                            ->label('Periodicidad')
                            ->options([
                                'monthly' => 'Mensual',
                            ])
                            ->required()
                            ->default('monthly'),
                        TextInput::make('stripe_price_id')
                            ->label('Price ID de Stripe')
                            ->maxLength(255)
                            ->helperText('Opcional. Se usa cuando BILLING_GATEWAY=stripe. El precio en Stripe debe incluir IVA.'),
                        Textarea::make('description')
                            ->label('Descripción')
                            ->rows(3)
                            ->columnSpanFull(),
                        Toggle::make('is_active')
                            ->label('Activo')
                            ->default(true),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
                Section::make('Límites del paquete')
                    ->description('Si un paquete baja de límite, los datos existentes se conservan; solo se bloquean nuevas creaciones.')
                    ->schema($limitFields)
                    ->columns(2)
                    ->columnSpanFull(),
                Section::make('Funciones incluidas')
                    ->schema([
                        CheckboxList::make('features')
                            ->label('Funciones del paquete')
                            ->options(Plan::FEATURES)
                            ->default(array_keys(Plan::FEATURES))
                            ->columns(2)
                            ->formatStateUsing(fn ($state): array => $state === null
                                ? array_keys(Plan::FEATURES)
                                : array_values(array_filter((array) $state, 'is_string')))
                            ->helperText('Los paquetes sin configuración previa conservan todas las funciones. Desmarca una función para excluirla.')
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
