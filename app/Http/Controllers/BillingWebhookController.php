<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessBillingWebhook;
use App\Models\BillingWebhookEvent;
use App\Services\Billing\BillingManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingWebhookController extends Controller
{
    public function handle(Request $request, string $provider, BillingManager $billing): JsonResponse
    {
        $gateway = $billing->webhookGateway($provider);
        $event = $gateway->verifyWebhook($request);

        $record = BillingWebhookEvent::query()->firstOrCreate(
            [
                'provider' => $event->provider,
                'event_id' => $event->eventId,
            ],
            [
                'event_type' => $event->type,
                'payload' => $event->payload,
            ],
        );

        if ($record->wasRecentlyCreated || ($record->processed_at === null && $record->error !== null)) {
            ProcessBillingWebhook::dispatch($record->id);
        }

        return response()->json(['received' => true]);
    }
}
