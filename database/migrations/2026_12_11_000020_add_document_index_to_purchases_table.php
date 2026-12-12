<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            // La unicidad real se valida en StorePurchaseRequest: una compra
            // cancelada no debe bloquear volver a registrar el mismo documento.
            $table->index(
                ['tenant_id', 'supplier_id', 'document_number'],
                'purchases_tenant_supplier_document_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex('purchases_tenant_supplier_document_index');
        });
    }
};
