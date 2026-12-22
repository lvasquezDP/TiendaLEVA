<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid');
            $table->string('series', 10);
            $table->unsignedBigInteger('number');
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->nullOnDelete();
            $table->foreignId('cashier_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->uuid('cashier_uuid')->nullable();
            $table->string('cashier_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name')->nullable();
            $table->string('source', 20)->default('backoffice');
            $table->string('refund_method', 30);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('returned_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'uuid'], 'credit_notes_tenant_uuid_unique');
            $table->unique(['tenant_id', 'series', 'number'], 'credit_notes_tenant_series_number_unique');
            $table->index(['tenant_id', 'sale_id'], 'credit_notes_tenant_sale_index');
            $table->index(['tenant_id', 'returned_at'], 'credit_notes_tenant_returned_at_index');
            $table->index(['tenant_id', 'cash_session_id'], 'credit_notes_tenant_cash_session_index');
        });

        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained('sale_items')->restrictOnDelete();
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

            $table->index(['tenant_id', 'credit_note_id'], 'credit_note_items_tenant_note_index');
            $table->index(['tenant_id', 'sale_item_id'], 'credit_note_items_tenant_sale_item_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
    }
};
