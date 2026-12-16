<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_product_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_code', 120);
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('last_cost', 12, 2)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'supplier_id', 'supplier_code'], 'supplier_product_mapping_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_product_mappings');
    }
};
