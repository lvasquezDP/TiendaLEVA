<?php

namespace App\Models;

use App\Enums\SupportConversationStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SupportConversation extends Model
{
    use BelongsToTenant, HasFactory;

    public const CATEGORY_GENERAL = 'general';

    /**
     * @var array<string, string>
     */
    public const CATEGORIES = [
        self::CATEGORY_GENERAL => 'General',
        'sales' => 'Ventas y POS',
        'inventory' => 'Inventario',
        'cash' => 'Caja y cobros',
        'purchasing' => 'Compras y proveedores',
        'billing' => 'Facturación',
        'other' => 'Otro',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'subject',
        'category',
        'status',
        'ai_enabled',
        'created_by_user_id',
        'created_by_name',
        'created_by_email',
        'assigned_to_user_id',
        'assigned_to_name',
        'escalated_at',
        'escalation_reason',
        'last_message_at',
        'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SupportConversationStatus::class,
            'ai_enabled' => 'boolean',
            'escalated_at' => 'datetime',
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(SupportMessage::class)->latestOfMany('id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(SupportConversationRead::class);
    }

    public static function categoryLabel(?string $category): string
    {
        return self::CATEGORIES[$category ?? self::CATEGORY_GENERAL] ?? self::CATEGORY_GENERAL;
    }
}
