<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SeedCatalogItem extends Model
{
    public const IMAGE_PENDING = 'pending';

    public const IMAGE_DOWNLOADED = 'downloaded';

    public const IMAGE_FAILED = 'failed';

    public const IMAGE_MISSING = 'missing';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'barcode',
        'name',
        'brand',
        'presentation',
        'category',
        'unit',
        'image_url',
        'source',
        'source_url',
        'completeness',
        'scans',
        'image_path',
        'image_thumb_path',
        'image_checksum',
        'image_status',
        'image_error',
        'image_size_bytes',
        'image_fetched_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completeness' => 'decimal:2',
            'scans' => 'integer',
            'image_size_bytes' => 'integer',
            'image_fetched_at' => 'datetime',
        ];
    }

    public function hasImage(): bool
    {
        return $this->image_status === self::IMAGE_DOWNLOADED
            && filled($this->image_path)
            && filled($this->image_thumb_path);
    }

    public function imageStatusLabel(): string
    {
        return match ($this->image_status) {
            self::IMAGE_DOWNLOADED => 'Descargada',
            self::IMAGE_FAILED => 'Falló',
            self::IMAGE_MISSING => 'Sin imagen',
            default => 'Pendiente',
        };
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
                ->orWhereRaw('LOWER(barcode) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(brand, \'\')) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(category, \'\')) LIKE ?', [$term]);
        });
    }
}
