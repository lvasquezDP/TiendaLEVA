<?php

namespace App\Models\Concerns;

use App\Models\SyncTombstone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

trait Syncable
{
    public static function bootSyncable(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('uuid') === null || $model->getAttribute('uuid') === '') {
                $model->setAttribute('uuid', (string) Str::uuid());
            }
        });

        static::deleted(function (Model $model): void {
            $uuid = $model->getAttribute('uuid');
            $tenantId = $model->getAttribute('tenant_id');

            if (! is_string($uuid) || $uuid === '' || $tenantId === null) {
                return;
            }

            SyncTombstone::query()->updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'resource' => $model->syncResource(),
                    'entity_uuid' => $uuid,
                ],
                [
                    'deleted_at' => now(),
                ],
            );
        });
    }

    public function syncResource(): string
    {
        return Str::snake(Str::pluralStudly(class_basename($this)));
    }
}
