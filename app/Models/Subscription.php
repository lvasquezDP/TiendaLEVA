<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'plan_id',
        'status',
        'billing_provider',
        'provider_customer_id',
        'provider_subscription_id',
        'provider_status',
        'cancel_at_period_end',
        'grace_ends_at',
        'last_payment_at',
        'last_payment_failed_at',
        'canceled_at',
        'current_period_start',
        'current_period_end',
        'trial_reminder_sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'cancel_at_period_end' => 'boolean',
            'grace_ends_at' => 'datetime',
            'last_payment_at' => 'datetime',
            'last_payment_failed_at' => 'datetime',
            'canceled_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'trial_reminder_sent_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
