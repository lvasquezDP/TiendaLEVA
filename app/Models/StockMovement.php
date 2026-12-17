<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockMovement extends Model
{
    use BelongsToTenant, Syncable;

    public const TYPE_INITIAL = 'initial';

    public const TYPE_PURCHASE = 'purchase';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_TRANSFER_IN = 'transfer_in';

    public const TYPE_TRANSFER_OUT = 'transfer_out';

    public const TYPE_SALE = 'sale';

    public const TYPE_RETURN = 'return';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'warehouse_id',
        'product_id',
        'user_id',
        'type',
        'quantity',
        'unit_cost',
        'notes',
        'reference_type',
        'reference_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_INITIAL => 'Inicial',
            self::TYPE_PURCHASE => 'Compra',
            self::TYPE_ADJUSTMENT => 'Ajuste',
            self::TYPE_TRANSFER_IN => 'Transferencia entrada',
            self::TYPE_TRANSFER_OUT => 'Transferencia salida',
            self::TYPE_SALE => 'Venta',
            self::TYPE_RETURN => 'DevoluciÃ³n',
        ];
    }

    public static function typeLabel(string $type): string
    {
        return self::typeLabels()[$type] ?? $type;
    }
}
