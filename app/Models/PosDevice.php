<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PosDevice extends Model
{
    use BelongsToTenant;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'uuid',
        'branch_id',
        'warehouse_id',
        'name',
        'pairing_code_hash',
        'pairing_expires_at',
        'api_token_hash',
        'paired_at',
        'last_seen_at',
        'revoked_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'pairing_code_hash',
        'api_token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pairing_expires_at' => 'datetime',
            'paired_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PosDevice $device): void {
            if ($device->uuid === null || $device->uuid === '') {
                $device->uuid = (string) Str::uuid();
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function status(): string
    {
        if ($this->revoked_at !== null) {
            return 'revoked';
        }

        if ($this->api_token_hash !== null && $this->paired_at !== null) {
            return 'paired';
        }

        return 'pending';
    }

    public function statusLabel(): string
    {
        return match ($this->status()) {
            'paired' => 'Emparejada',
            'revoked' => 'Revocada',
            default => 'Pendiente',
        };
    }
}
