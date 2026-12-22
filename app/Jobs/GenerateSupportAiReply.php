<?php

namespace App\Jobs;

use App\Models\SupportConversation;
use App\Models\Tenant;
use App\Services\Support\SupportManager;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateSupportAiReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 75;

    public function __construct(public readonly int $conversationId) {}

    public function handle(SupportManager $manager, TenantContext $context): void
    {
        $conversation = SupportConversation::query()
            ->withoutGlobalScope('tenant')
            ->find($this->conversationId);

        if ($conversation === null) {
            return;
        }

        $tenant = Tenant::query()->find($conversation->tenant_id);

        if ($tenant === null) {
            return;
        }

        $previousTenant = $context->get();
        $context->set($tenant);

        try {
            $conversation = SupportConversation::query()
                ->withoutGlobalScope('tenant')
                ->find($this->conversationId);

            if ($conversation !== null) {
                $manager->processAiReply($conversation);
            }
        } finally {
            if ($previousTenant !== null) {
                $context->set($previousTenant);
            } else {
                $context->forget();
            }
        }
    }
}
