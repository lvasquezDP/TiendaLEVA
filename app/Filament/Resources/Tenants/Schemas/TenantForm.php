<?php

namespace App\Filament\Resources\Tenants\Schemas;

use App\Models\Plan;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        $overrideFields = [];

        foreach (Plan::LIMITS as $key => $label) {
            $overrideFields[] = Toggle::make("limit_overrides_form.{$key}.enabled")
                ->label($label)
                ->helperText('Activo: se usa el valor personalizado. Apagado: vuelve al valor del paquete.')
                ->inline(false);

            $overrideFields[] = TextInput::make("limit_overrides_form.{$key}.value")
                ->label('Valor personalizado')
                ->integer()
                ->minValue(0)
                ->nullable()
                ->helperText('Vacío = ilimitado.')
                ->visible(fn (Get $get): bool => (bool) $get("limit_overrides_form.{$key}.enabled"));

            $overrideFields[] = TextInput::make("limit_overrides_form.{$key}.reason")
                ->label('Motivo del ajuste')
                ->maxLength(255)
                ->required(fn (Get $get): bool => (bool) $get("limit_overrides_form.{$key}.enabled"))
                ->visible(fn (Get $get): bool => (bool) $get("limit_overrides_form.{$key}.enabled"));

            $overrideFields[] = TextInput::make("limit_overrides_form.{$key}.audit")
                ->label('Registro (quién, cuándo y motivo)')
                ->disabled()
                ->dehydrated(false)
                ->columnSpanFull();
        }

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
                Section::make('Límites personalizados')
                    ->description('Regalos o ajustes por tienda: el valor personalizado tiene prioridad sobre el límite del paquete. Bajar un límite nunca borra datos; solo bloquea creaciones nuevas.')
                    ->schema($overrideFields)
                    ->columns(3)
                    ->visible(fn (string $operation): bool => $operation === 'edit')
                    ->columnSpanFull(),
            ]);
    }
}
