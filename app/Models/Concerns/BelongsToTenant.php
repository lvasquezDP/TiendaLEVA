<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $context = app(TenantContext::class);

            if ($context->has()) {
                $builder->where(
                    $builder->getModel()->qualifyColumn('tenant_id'),
                    $context->id()
                );
            }
        });

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);
            $currentTenantId = $model->getAttribute('tenant_id');

            if (! $context->has()) {
                if ($currentTenantId === null) {
                    throw new RuntimeException('Cannot create a tenant-owned record without an active tenant context.');
                }

                return;
            }

            if ($currentTenantId === null) {
                $model->setAttribute('tenant_id', $context->id());

                return;
            }

            if ((int) $currentTenantId !== $context->id()) {
                throw new RuntimeException('Cannot create a record for a different tenant.');
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new RuntimeException('The tenant_id of a record cannot be changed.');
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeForTenant(Builder $query, Tenant|int $tenant): Builder
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        return $query
            ->withoutGlobalScope('tenant')
            ->where($query->getModel()->qualifyColumn('tenant_id'), $tenantId);
    }
}
