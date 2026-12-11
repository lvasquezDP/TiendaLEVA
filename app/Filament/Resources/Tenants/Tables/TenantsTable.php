<?php

namespace App\Filament\Resources\Tenants\Tables;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\Billing\BillingNotifier;
use App\Services\Billing\SubscriptionManager;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class TenantsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Tienda')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Subdominio')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('domain')
                    ->label('Dominio')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Activa',
                        'suspended' => 'Suspendida',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('subscription.status')
                    ->label('Suscripción')
                    ->badge()
                    ->formatStateUsing(function ($state): string {
                        if ($state instanceof SubscriptionStatus) {
                            return $state->label();
                        }

                        return is_string($state)
                            ? SubscriptionStatus::tryFrom($state)?->label() ?? $state
                            : 'Sin suscripción';
                    })
                    ->color(function ($state): string {
                        if ($state instanceof SubscriptionStatus) {
                            return $state->color();
                        }

                        return is_string($state)
                            ? SubscriptionStatus::tryFrom($state)?->color() ?? 'gray'
                            : 'gray';
                    }),
                TextColumn::make('subscription.plan.name')
                    ->label('Plan')
                    ->placeholder('—'),
                TextColumn::make('subscription.current_period_end')
                    ->label('Periodo hasta')
                    ->dateTime('d/m/Y')
                    ->placeholder('—'),
                TextColumn::make('memberships_count')
                    ->label('Usuarios')
                    ->counts('memberships')
                    ->alignCenter(),
                TextColumn::make('currency')
                    ->label('Moneda')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('trial_ends_at')
                    ->label('Fin de prueba')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('Creada')
                    ->dateTime('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options([
                        'active' => 'Activa',
                        'suspended' => 'Suspendida',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('extendTrial')
                    ->label('Extender prueba')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->modalHeading('Extender prueba')
                    ->modalSubmitActionLabel('Extender')
                    ->schema([
                        TextInput::make('days')
                            ->label('Días a extender')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue(365)
                            ->default(14)
                            ->suffix('días'),
                    ])
                    ->action(function (Tenant $record, array $data): void {
                        app(SubscriptionManager::class)->extendTrial($record, (int) $data['days']);
                        app(BillingNotifier::class)->trialExtended($record, (int) $data['days']);

                        Notification::make()
                            ->title('Prueba extendida')
                            ->body('La tienda tiene '.$data['days'].' días adicionales de prueba.')
                            ->success()
                            ->send();
                    }),
                Action::make('activate')
                    ->label('Activar')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->modalHeading('Activar suscripción')
                    ->modalSubmitActionLabel('Activar')
                    ->visible(fn (Tenant $record): bool => $record->subscription?->status !== SubscriptionStatus::Active)
                    ->schema([
                        Select::make('plan_id')
                            ->label('Plan')
                            ->options(fn (): array => Plan::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->required()
                            ->searchable(),
                    ])
                    ->action(function (Tenant $record, array $data): void {
                        $plan = Plan::query()->findOrFail($data['plan_id']);
                        $subscription = app(SubscriptionManager::class)->activate($record, $plan);
                        app(BillingNotifier::class)->activated($record, $subscription);

                        Notification::make()
                            ->title('Suscripción activada')
                            ->body('La tienda quedó activa con el plan '.$plan->name.'.')
                            ->success()
                            ->send();
                    }),
                Action::make('suspend')
                    ->label('Suspender')
                    ->icon(Heroicon::OutlinedPauseCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Suspender tienda')
                    ->modalDescription('La tienda dejará de estar disponible hasta que se reactive.')
                    ->modalSubmitActionLabel('Suspender')
                    ->visible(fn (Tenant $record): bool => $record->status === 'active')
                    ->action(function (Tenant $record): void {
                        app(SubscriptionManager::class)->suspend($record);
                        app(BillingNotifier::class)->suspended($record);

                        Notification::make()
                            ->title('Tienda suspendida')
                            ->body('La tienda ya no está disponible para sus usuarios.')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
