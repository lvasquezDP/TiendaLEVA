<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->decimal('discount_total', 12, 2)->default(0)->after('subtotal');
            $table->decimal('tip_amount', 12, 2)->default(0)->after('total');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->string('discount_type', 10)->nullable()->after('unit_price');
            $table->decimal('discount_value', 12, 2)->default(0)->after('discount_type');
            $table->decimal('discount_amount', 12, 2)->default(0)->after('discount_value');
            $table->string('discount_reason', 120)->nullable()->after('discount_amount');
        });

        Schema::table('credit_note_items', function (Blueprint $table): void {
            $table->decimal('discount_amount', 12, 2)->default(0)->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('credit_note_items', function (Blueprint $table): void {
            $table->dropColumn('discount_amount');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropColumn(['discount_type', 'discount_value', 'discount_amount', 'discount_reason']);
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn(['discount_total', 'tip_amount']);
        });
    }
};
