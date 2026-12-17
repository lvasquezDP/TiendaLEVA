<?php

namespace App\Models;

use App\Enums\SupplierDocumentSource;
use App\Enums\SupplierDocumentStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierDocument extends Model
{
    use BelongsToTenant;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'supplier_id',
        'purchase_id',
        'warehouse_id',
        'uploaded_by',
        'status',
        'source',
        'original_name',
        'mime_type',
        'size',
        'file_path',
        'document_number',
        'purchased_at',
        'currency',
        'extracted_data',
        'raw_text',
        'qr_payload',
        'error_message',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SupplierDocumentStatus::class,
            'source' => SupplierDocumentSource::class,
            'purchased_at' => 'date',
            'extracted_data' => 'array',
            'processed_at' => 'datetime',
            'size' => 'integer',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SupplierDocumentLine::class)->orderBy('line_number');
    }
}
