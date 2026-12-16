<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_number');
            $table->string('code', 120)->nullable();
            $table->text('description')->nullable();
            $table->decimal('quantity', 12, 3)->nullable();
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->boolean('tax_included')->default(false);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('match_type', 20)->nullable();
            $table->decimal('match_confidence', 5, 2)->nullable();
            $table->boolean('ignored')->default(false);
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->unique(['supplier_document_id', 'line_number'], 'supplier_document_lines_document_line_unique');
            $table->index(['tenant_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_document_lines');
    }
};
