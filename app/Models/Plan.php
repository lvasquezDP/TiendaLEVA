<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    /**
     * @var array<string, string>
     */
    public const FEATURES = [
        'supplier_documents' => 'Facturas de proveedor (XML/OCR/QR)',
        'advanced_reports' => 'Reportes avanzados, exportaciones y programación',
        'scheduled_reports' => 'Reportes programados por correo',
        'support_chat' => 'Chat de soporte en tiempo real',
        'multi_store' => 'Panel central multi-tienda',
        'locations' => 'Sucursales y almacenes',
    ];

    /**
     * Funciones vigentes cuando un paquete legado tiene `features = null`.
     * Las funciones nuevas no se heredan automáticamente para no abrir
     * accidentalmente multi-tienda o sucursales en planes existentes.
     *
     * @var list<string>
     */
    public const LEGACY_FEATURES = [
        'supplier_documents',
        'advanced_reports',
        'scheduled_reports',
        'support_chat',
    ];

    /**
     * @var array<string, string>
     */
    public const LIMITS = [
        'max_employees' => 'Empleados (además del dueño)',
        'max_pos_devices' => 'Cajas / terminales POS',
        'max_warehouses' => 'Almacenes',
        'max_branches' => 'Sucursales',
        'max_products' => 'Productos',
        'max_suppliers' => 'Proveedores',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'price',
        'currency',
        'interval',
        'description',
        'is_active',
        'stripe_price_id',
        'max_employees',
        'max_pos_devices',
        'max_warehouses',
        'max_branches',
        'max_products',
        'max_suppliers',
        'features',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
            'max_employees' => 'integer',
            'max_pos_devices' => 'integer',
            'max_warehouses' => 'integer',
            'max_branches' => 'integer',
            'max_products' => 'integer',
            'max_suppliers' => 'integer',
            'features' => 'array',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * @return list<string>
     */
    public function enabledFeatures(): array
    {
        if ($this->features === null) {
            return self::LEGACY_FEATURES;
        }

        return array_values(array_filter(
            $this->features,
            fn ($feature): bool => is_string($feature) && array_key_exists($feature, self::FEATURES),
        ));
    }

    public function hasFeature(string $feature): bool
    {
        if (! array_key_exists($feature, self::FEATURES)) {
            return true;
        }

        return in_array($feature, $this->enabledFeatures(), true);
    }

    public function limit(string $key): ?int
    {
        if (! array_key_exists($key, self::LIMITS)) {
            return null;
        }

        $value = $this->getAttribute($key);

        return $value === null ? null : max(0, (int) $value);
    }

    /**
     * @return array<string, int|null>
     */
    public function limits(): array
    {
        $limits = [];

        foreach (array_keys(self::LIMITS) as $key) {
            $limits[$key] = $this->limit($key);
        }

        return $limits;
    }
}
