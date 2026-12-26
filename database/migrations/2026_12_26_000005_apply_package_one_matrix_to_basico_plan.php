<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Aplica la matriz del paquete 1 al plan legado `basico` sin tocar sus
     * suscripciones vigentes. El precio configurado por el admin se conserva.
     */
    public function up(): void
    {
        $plan = DB::table('plans')->where('slug', 'basico')->first();

        if ($plan === null) {
            return;
        }

        DB::table('plans')
            ->where('id', $plan->id)
            ->update([
                'name' => 'Paquete 1',
                'description' => 'Paquete para tiendas pequeñas de una sola tienda: sin sucursales ni almacenes múltiples.',
                'max_employees' => 1,
                'max_pos_devices' => 1,
                'max_warehouses' => 1,
                'max_branches' => 1,
                'max_products' => 5000,
                'max_suppliers' => null,
                'features' => json_encode(['supplier_documents', 'support_chat']),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        $plan = DB::table('plans')->where('slug', 'basico')->first();

        if ($plan === null) {
            return;
        }

        DB::table('plans')
            ->where('id', $plan->id)
            ->update([
                'max_employees' => null,
                'max_pos_devices' => null,
                'max_warehouses' => null,
                'max_branches' => null,
                'max_products' => null,
                'max_suppliers' => null,
                'features' => json_encode([
                    'supplier_documents',
                    'advanced_reports',
                    'scheduled_reports',
                    'support_chat',
                ]),
                'updated_at' => now(),
            ]);
    }
};
