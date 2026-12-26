<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    use BelongsToTenant, Syncable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'category_id',
        'tax_id',
        'seed_catalog_item_id',
        'name',
        'brand',
        'presentation',
        'sku',
        'barcode',
        'description',
        'image_path',
        'image_thumb_path',
        'image_source',
        'image_source_url',
        'image_checksum',
        'image_size_bytes',
        'image_updated_at',
        'unit',
        'price',
        'cost',
        'track_stock',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'cost' => 'decimal:2',
            'track_stock' => 'boolean',
            'is_active' => 'boolean',
            'image_size_bytes' => 'integer',
            'image_updated_at' => 'datetime',
        ];
    }

    public function seedCatalogItem(): BelongsTo
    {
        return $this->belongsTo(SeedCatalogItem::class);
    }

    public function hasImage(): bool
    {
        return filled($this->image_thumb_path) || filled($this->image_path);
    }

    public function imageVersion(): string
    {
        if (! $this->hasImage()) {
            return '';
        }

        if (filled($this->image_checksum)) {
            return substr((string) $this->image_checksum, 0, 12);
        }

        return substr(hash('sha256', (string) $this->image_thumb_path), 0, 12);
    }

    public function isPricePending(): bool
    {
        return (float) $this->price <= 0;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);

        if ($search === '') {
            return $query;
        }

        $term = '%'.Str::lower($search).'%';

        return $query->where(function (Builder $query) use ($term): void {
            $query->whereRaw('LOWER(name) LIKE ?', [$term])
                ->orWhereRaw('LOWER(sku) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(barcode, \'\')) LIKE ?', [$term]);
        });
    }
}
