<?php

namespace App\Jobs;

use App\Models\BillingWebhookEvent;
use App\Services\Billing\BillingManager;
use App\Services\Billing\BillingWebhookEvent as WebhookPayload;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessBillingWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public function __construct(public readonly int $eventId) {}

    public function handle(BillingManager $billing, SubscriptionManager $subscriptions): void
    {
        $record = BillingWebhookEvent::query()->find($this->eventId);

        if ($record === null || $record->processed_at !== null) {
            return;
        }

        try {
            $gateway = $billing->gateway($record->provider);
            $payload = new WebhookPayload(
                $record->provider,
                $record->event_id,
                (string) ($record->event_type ?? ''),
                is_array($record->payload) ? $record->payload : [],
            );

            $gateway->handleWebhook($payload, $subscriptions);

            $record->update([
                'processed_at' => now(),
                'error' => null,
            ]);
        } catch (Throwable $exception) {
            $record->update([
                'error' => mb_substr($exception->getMessage(), 0, 1000),
            ]);

            throw $exception;
        }
    }
}
