<?php

namespace App\Filament\Resources\Tenants\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TenantForm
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
                    ->label('Subdominio')
                    ->required()
                    ->alphaDash()
                    ->maxLength(80)
                    ->unique(ignoreRecord: true)
                    ->helperText('Se usa en la URL: slug.tiendaleva.com'),
                TextInput::make('domain')
                    ->label('Dominio personalizado')
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->helperText('Opcional, por ejemplo: mitienda.com'),
                Select::make('status')
                    ->label('Estado')
                    ->options([
                        'active' => 'Activa',
                        'suspended' => 'Suspendida',
                    ])
                    ->required()
                    ->default('active'),
                TextInput::make('timezone')
                    ->label('Zona horaria')
                    ->required()
                    ->default('UTC')
                    ->maxLength(64)
                    ->helperText('Ejemplo: America/Bogota'),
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
                DateTimePicker::make('trial_ends_at')
                    ->label('Fin del periodo de prueba'),
            ]);
    }
}
