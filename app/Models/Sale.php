<?php

namespace App\Models;

use App\Enums\SaleStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use BelongsToTenant, Syncable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'uuid',
        'branch_id',
        'warehouse_id',
        'pos_device_id',
        'cash_session_id',
        'cashier_membership_id',
        'cashier_uuid',
        'cashier_name',
        'pos_number_range_id',
        'series',
        'number',
        'status',
        'subtotal',
        'discount_total',
        'tax_total',
        'total',
        'tip_amount',
        'adjustment_amount',
        'adjustment_reason',
        'sold_at',
        'synced_at',
        'reviewed_at',
        'reviewed_by',
        'review_reasons',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SaleStatus::class,
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'tip_amount' => 'decimal:2',
            'adjustment_amount' => 'decimal:2',
            'sold_at' => 'datetime',
            'synced_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'review_reasons' => 'array',
            'number' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function posDevice(): BelongsTo
    {
        return $this->belongsTo(PosDevice::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'cashier_membership_id');
    }

    public function numberRange(): BelongsTo
    {
        return $this->belongsTo(PosNumberRange::class, 'pos_number_range_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function folio(): string
    {
        return $this->series.'-'.$this->number;
    }
}
