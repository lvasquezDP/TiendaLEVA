<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('series', 10);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'series'], 'pos_number_sequences_tenant_series_unique');
        });

        Schema::create('pos_number_ranges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_device_id')->constrained()->restrictOnDelete();
            $table->string('series', 10);
            $table->unsignedBigInteger('start_number');
            $table->unsignedBigInteger('end_number');
            $table->timestamps();

            $table->unique(['tenant_id', 'series', 'start_number'], 'pos_number_ranges_tenant_series_start_unique');
            $table->index(['tenant_id', 'pos_device_id', 'series'], 'pos_number_ranges_device_series_index');
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('pos_device_id')->nullable()->constrained('pos_devices')->nullOnDelete();
            $table->foreignId('pos_number_range_id')->nullable()->constrained('pos_number_ranges')->nullOnDelete();
            $table->string('series', 10);
            $table->unsignedBigInteger('number');
            $table->string('status', 20)->default('accepted')->index();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->timestamp('sold_at');
            $table->timestamp('synced_at')->nullable();
            $table->json('review_reasons')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'uuid'], 'sales_tenant_uuid_unique');
            $table->unique(['tenant_id', 'series', 'number'], 'sales_tenant_series_number_unique');
            $table->index(['tenant_id', 'sold_at'], 'sales_tenant_sold_at_index');
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('product_uuid');
            $table->string('product_name');
            $table->string('sku', 80)->nullable();
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->boolean('tax_included')->default(false);
            $table->decimal('line_subtotal', 12, 2)->default(0);
            $table->decimal('line_tax', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'sale_id'], 'sale_items_tenant_sale_index');
            $table->index(['tenant_id', 'product_uuid'], 'sale_items_tenant_product_uuid_index');
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->string('method', 30);
            $table->decimal('amount', 12, 2);
            $table->string('reference', 120)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'sale_id'], 'sale_payments_tenant_sale_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('pos_number_ranges');
        Schema::dropIfExists('pos_number_sequences');
    }
};
