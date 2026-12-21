<?php

namespace App\Models;

use App\Enums\MembershipRole;
use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Membership extends Model
{
    use Syncable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'user_id',
        'uuid',
        'role',
        'pos_pin_salt',
        'pos_pin_hash',
        'pos_pin_set_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'pos_pin_salt',
        'pos_pin_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pos_pin_set_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function roleEnum(): ?MembershipRole
    {
        return MembershipRole::tryFrom($this->role);
    }

    public function isOwner(): bool
    {
        return $this->role === MembershipRole::Owner->value;
    }

    public function canOperatePos(): bool
    {
        return $this->roleEnum()?->canOperatePos() ?? false;
    }

    public function hasPosPin(): bool
    {
        return is_string($this->pos_pin_hash) && $this->pos_pin_hash !== ''
            && is_string($this->pos_pin_salt) && $this->pos_pin_salt !== '';
    }

    public function syncResource(): string
    {
        return 'cashiers';
    }
}
