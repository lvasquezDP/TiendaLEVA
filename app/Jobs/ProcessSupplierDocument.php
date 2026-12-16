<?php

namespace App\Jobs;

use App\Models\SupplierDocument;
use App\Models\Tenant;
use App\Services\Purchasing\SupplierDocumentManager;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessSupplierDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $supplierDocumentId) {}

    public function handle(SupplierDocumentManager $manager, TenantContext $context): void
    {
        $document = SupplierDocument::query()
            ->withoutGlobalScope('tenant')
            ->find($this->supplierDocumentId);

        if ($document === null) {
            return;
        }

        $tenant = Tenant::query()->find($document->tenant_id);

        if ($tenant === null) {
            return;
        }

        $previousTenant = $context->get();
        $context->set($tenant);

        try {
            $document = SupplierDocument::query()
                ->withoutGlobalScope('tenant')
                ->findOrFail($this->supplierDocumentId);

            $manager->process($document);
        } finally {
            $context->set($previousTenant);
        }
    }
}
