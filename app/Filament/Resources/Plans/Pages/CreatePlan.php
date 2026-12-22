<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Filament\Resources\Plans\PlanResource;
use App\Models\Plan;
use Filament\Resources\Pages\CreateRecord;

class CreatePlan extends CreateRecord
{
    protected static string $resource = PlanResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['features'] = $this->normalizeFeatures($data['features'] ?? null);

        return $data;
    }

    /**
     * @return list<string>
     */
    private function normalizeFeatures(mixed $features): array
    {
        if (! is_array($features)) {
            return [];
        }

        return array_values(array_intersect(array_keys(Plan::FEATURES), $features));
    }
}
