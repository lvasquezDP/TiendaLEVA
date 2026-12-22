<?php

namespace App\Services\Billing;

use App\Exceptions\PlanLimitException;
use App\Models\Plan;
use App\Models\Tenant;

class PlanAccess
{
    public function planFor(Tenant $tenant): ?Plan
    {
        return $tenant->subscription?->plan;
    }

    public function limit(Tenant $tenant, string $key): ?int
    {
        return $this->planFor($tenant)?->limit($key);
    }

    public function hasFeature(Tenant $tenant, string $feature): bool
    {
        $plan = $this->planFor($tenant);

        return $plan === null ? true : $plan->hasFeature($feature);
    }

    /**
     * @return array<string, bool>
     */
    public function featureMap(Tenant $tenant): array
    {
        $map = [];

        foreach (array_keys(Plan::FEATURES) as $feature) {
            $map[$feature] = $this->hasFeature($tenant, $feature);
        }

        return $map;
    }

    public function ensureWithinLimit(Tenant $tenant, string $key, int $currentCount, int $adding = 1): void
    {
        $max = $this->limit($tenant, $key);

        if ($max === null || $currentCount + $adding <= $max) {
            return;
        }

        $label = Plan::LIMITS[$key] ?? $key;

        throw new PlanLimitException(
            $max === 0
                ? "Tu paquete no incluye {$label}. Mejora tu paquete para usar esta función."
                : "Tu paquete permite hasta {$max} en {$label}. Mejora tu paquete para agregar más."
        );
    }

    /**
     * @return array<string, array{label: string, used: int, limit: int|null}>
     */
    public function usageSummary(Tenant $tenant): array
    {
        $used = [
            'max_employees' => $tenant->memberships()->where('role', '!=', 'owner')->count(),
            'max_pos_devices' => $tenant->posDevices()->count(),
            'max_warehouses' => $tenant->warehouses()->count(),
            'max_branches' => $tenant->branches()->count(),
            'max_products' => $tenant->products()->count(),
            'max_suppliers' => $tenant->suppliers()->count(),
        ];

        $summary = [];

        foreach (Plan::LIMITS as $key => $label) {
            $summary[$key] = [
                'label' => $label,
                'used' => $used[$key] ?? 0,
                'limit' => $this->limit($tenant, $key),
            ];
        }

        return $summary;
    }
}
