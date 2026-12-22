<?php

namespace App\Console\Commands;

use App\Services\Billing\SubscriptionManager;
use Illuminate\Console\Command;
use Throwable;

class ProcessBillingSubscriptions extends Command
{
    protected $signature = 'billing:process-subscriptions';

    protected $description = 'Procesa pruebas vencidas, periodos de gracia y cancelaciones programadas';

    public function handle(SubscriptionManager $manager): int
    {
        try {
            $result = $manager->processScheduledBilling();
        } catch (Throwable $exception) {
            report($exception);
            $this->error('No se pudo procesar la facturación: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info(
            "Facturación: {$result['trial_past_due']} pruebas vencidas, "
            ."{$result['suspended']} suspendidas por falta de pago, "
            ."{$result['canceled']} canceladas."
        );

        return self::SUCCESS;
    }
}
