<?php

namespace App\Services\Pos;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Membership;
use App\Models\Product;
use App\Models\Stock;
use App\Models\SyncTombstone;
use App\Models\Tax;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PosSyncService
{
    /**
     * @var list<string>
     */
    public const RESOURCES = [
        'products',
        'categories',
        'taxes',
        'branches',
        'warehouses',
        'stocks',
        'cashiers',
    ];

    /**
     * @return array<string, mixed>
     */
    public function pull(mixed $resourcesInput = null, ?string $cursor = null): array
    {
        $requested = $this->parseResources($resourcesInput);
        $state = $this->decodeCursor($cursor);
        $limit = max(1, (int) config('pos.sync_page_size', 200));
        $hasMore = false;
        $changes = [];
        $nextResourceStates = $state['resources'];

        foreach ($requested as $resource) {
            $previous = $state['resources'][$resource] ?? null;
            $rows = $this->queryResource($resource, $previous, $limit);

            if ($rows->count() > $limit) {
                $hasMore = true;
            }

            /** @var Collection<int, mixed> $page */
            $page = $rows->take($limit);

            if ($page->isNotEmpty()) {
                $last = $page->last();
                $nextResourceStates[$resource] = [
                    'at' => $this->formatTimestamp($last->updated_at),
                    'id' => (int) $last->getKey(),
                ];
            }

            $changes[$resource] = $page
                ->map(fn (mixed $row): array => $this->serializeResource($resource, $row))
                ->values()
                ->all();
        }

        $previousTombstoneState = $state['tombstones'];
        $tombs = $this->queryTombstones($requested, $previousTombstoneState, $limit);

        if ($tombs->count() > $limit) {
            $hasMore = true;
        }

        /** @var Collection<int, SyncTombstone> $tombPage */
        $tombPage = $tombs->take($limit);
        $nextTombstoneState = $previousTombstoneState;

        if ($tombPage->isNotEmpty()) {
            $last = $tombPage->last();
            $nextTombstoneState = [
                'at' => $this->formatTimestamp($last->deleted_at),
                'id' => (int) $last->getKey(),
            ];
        }

        return [
            'api_version' => '1',
            'cursor' => $this->encodeCursor([
                'v' => 1,
                'resources' => $nextResourceStates,
                'tombstones' => $nextTombstoneState,
            ]),
            'has_more' => $hasMore,
            'server_time' => now()->toIso8601String(),
            'changes' => $changes,
            'deleted' => $tombPage
                ->map(fn (SyncTombstone $tombstone): array => [
                    'resource' => $tombstone->resource,
                    'uuid' => $tombstone->entity_uuid,
                    'deleted_at' => $tombstone->deleted_at->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return list<string>
     */
    private function parseResources(mixed $input): array
    {
        if ($input === null || (is_string($input) && trim($input) === '')) {
            return self::RESOURCES;
        }

        $items = is_array($input) ? $input : explode(',', (string) $input);
        $resources = [];

        foreach ($items as $item) {
            $name = trim((string) $item);

            if ($name === '') {
                continue;
            }

            if (! in_array($name, self::RESOURCES, true)) {
                throw ValidationException::withMessages([
                    'resources' => "El recurso {$name} no es válido.",
                ]);
            }

            if (! in_array($name, $resources, true)) {
                $resources[] = $name;
            }
        }

        if ($resources === []) {
            throw ValidationException::withMessages([
                'resources' => 'Indica al menos un recurso a sincronizar.',
            ]);
        }

        return $resources;
    }

    /**
     * @return Collection<int, mixed>
     */
    private function queryResource(string $resource, ?array $cursor, int $limit): Collection
    {
        $query = match ($resource) {
            'products' => Product::query()->with(['category:id,uuid', 'tax:id,uuid']),
            'categories' => Category::query(),
            'taxes' => Tax::query(),
            'branches' => Branch::query(),
            'warehouses' => Warehouse::query()->with('branch:id,uuid'),
            'stocks' => Stock::query()->with(['product:id,uuid', 'warehouse:id,uuid']),
            'cashiers' => Membership::query()
                ->where('tenant_id', app(TenantContext::class)->id())
                ->with('user:id,name'),
            default => throw ValidationException::withMessages([
                'resources' => "El recurso {$resource} no es válido.",
            ]),
        };

        $this->applyCursor($query, 'updated_at', $cursor);

        return $query
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();
    }

    /**
     * @param  list<string>  $resources
     * @return Collection<int, SyncTombstone>
     */
    private function queryTombstones(array $resources, ?array $cursor, int $limit): Collection
    {
        $query = SyncTombstone::query()->whereIn('resource', $resources);

        $this->applyCursor($query, 'deleted_at', $cursor);

        return $query
            ->orderBy('deleted_at')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();
    }

    private function applyCursor(Builder $query, string $column, ?array $cursor): void
    {
        if ($cursor === null) {
            return;
        }

        $at = Carbon::parse($cursor['at']);
        $id = (int) $cursor['id'];

        $query->where(function (Builder $query) use ($column, $at, $id): void {
            $query->where($column, '>', $at)
                ->orWhere(function (Builder $query) use ($column, $at, $id): void {
                    $query->where($column, '=', $at)
                        ->where('id', '>', $id);
                });
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeResource(string $resource, mixed $row): array
    {
        return match ($resource) {
            'products' => [
                'uuid' => $row->uuid,
                'category_uuid' => $row->category?->uuid,
                'tax_uuid' => $row->tax?->uuid,
                'name' => $row->name,
                'brand' => $row->brand,
                'presentation' => $row->presentation,
                'sku' => $row->sku,
                'barcode' => $row->barcode,
                'description' => $row->description,
                'unit' => $row->unit,
                'price' => (string) $row->price,
                'cost' => (string) $row->cost,
                'track_stock' => (bool) $row->track_stock,
                'is_active' => (bool) $row->is_active && (float) $row->price > 0,
                'image_thumb_url' => $row->hasImage()
                    ? route('api.pos.products.image', ['product' => $row->uuid, 'v' => $row->imageVersion()])
                    : null,
                'image_version' => $row->hasImage() ? $row->imageVersion() : null,
                'updated_at' => $this->formatTimestamp($row->updated_at),
            ],
            'categories' => [
                'uuid' => $row->uuid,
                'name' => $row->name,
                'description' => $row->description,
                'is_active' => (bool) $row->is_active,
                'updated_at' => $this->formatTimestamp($row->updated_at),
            ],
            'taxes' => [
                'uuid' => $row->uuid,
                'name' => $row->name,
                'rate' => (string) $row->rate,
                'is_included' => (bool) $row->is_included,
                'is_active' => (bool) $row->is_active,
                'updated_at' => $this->formatTimestamp($row->updated_at),
            ],
            'branches' => [
                'uuid' => $row->uuid,
                'name' => $row->name,
                'address' => $row->address,
                'phone' => $row->phone,
                'is_active' => (bool) $row->is_active,
                'updated_at' => $this->formatTimestamp($row->updated_at),
            ],
            'warehouses' => [
                'uuid' => $row->uuid,
                'branch_uuid' => $row->branch?->uuid,
                'name' => $row->name,
                'code' => $row->code,
                'is_default' => (bool) $row->is_default,
                'updated_at' => $this->formatTimestamp($row->updated_at),
            ],
            'stocks' => [
                'uuid' => $row->uuid,
                'product_uuid' => $row->product?->uuid,
                'warehouse_uuid' => $row->warehouse?->uuid,
                'quantity' => (string) $row->quantity,
                'min_quantity' => (string) $row->min_quantity,
                'updated_at' => $this->formatTimestamp($row->updated_at),
            ],
            'cashiers' => [
                'uuid' => $row->uuid,
                'name' => $row->user?->name ?? '',
                'role' => $row->role,
                'role_label' => $row->roleEnum()?->label() ?? $row->role,
                'can_operate_pos' => $row->canOperatePos(),
                'pin_salt' => $row->hasPosPin() ? $row->pos_pin_salt : null,
                'pin_hash' => $row->hasPosPin() ? $row->pos_pin_hash : null,
                'updated_at' => $this->formatTimestamp($row->updated_at),
            ],
        };
    }

    /**
     * @return array{v: int, resources: array<string, array{at: string, id: int}|null>, tombstones: array{at: string, id: int}|null}
     */
    private function decodeCursor(?string $raw): array
    {
        $empty = [
            'v' => 1,
            'resources' => [],
            'tombstones' => null,
        ];

        if ($raw === null || trim($raw) === '') {
            return $empty;
        }

        $raw = trim($raw);
        $padding = strlen($raw) % 4 === 0 ? 0 : 4 - (strlen($raw) % 4);
        $decoded = base64_decode(strtr($raw, '-_', '+/').str_repeat('=', $padding), true);
        $data = is_string($decoded) ? json_decode($decoded, true) : null;

        if (! is_array($data) || ($data['v'] ?? null) !== 1 || ! is_array($data['resources'] ?? null)) {
            throw ValidationException::withMessages([
                'cursor' => 'El cursor de sincronización no es válido.',
            ]);
        }

        $resources = [];

        foreach ($data['resources'] as $resource => $state) {
            if (! is_string($resource) || ! in_array($resource, self::RESOURCES, true)) {
                throw ValidationException::withMessages([
                    'cursor' => 'El cursor de sincronización no es válido.',
                ]);
            }

            if ($state === null) {
                continue;
            }

            if (! $this->isValidCursorState($state)) {
                throw ValidationException::withMessages([
                    'cursor' => 'El cursor de sincronización no es válido.',
                ]);
            }

            $resources[$resource] = [
                'at' => $state['at'],
                'id' => (int) $state['id'],
            ];
        }

        $tombstones = $data['tombstones'] ?? null;

        if ($tombstones !== null) {
            if (! $this->isValidCursorState($tombstones)) {
                throw ValidationException::withMessages([
                    'cursor' => 'El cursor de sincronización no es válido.',
                ]);
            }

            $tombstones = [
                'at' => $tombstones['at'],
                'id' => (int) $tombstones['id'],
            ];
        }

        return [
            'v' => 1,
            'resources' => $resources,
            'tombstones' => $tombstones,
        ];
    }

    private function isValidCursorState(mixed $state): bool
    {
        if (! is_array($state) || ! isset($state['at'], $state['id']) || ! is_string($state['at']) || ! is_numeric($state['id'])) {
            return false;
        }

        try {
            Carbon::parse($state['at']);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function encodeCursor(array $state): string
    {
        $json = json_encode($state, JSON_UNESCAPED_SLASHES);
        $encoded = base64_encode((string) $json);

        return rtrim(strtr($encoded, '+/', '-_'), '=');
    }

    private function formatTimestamp(CarbonInterface|string|null $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toIso8601String();
        }

        return Carbon::parse((string) $value)->toIso8601String();
    }
}
