<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->decimal('adjustment_amount', 12, 2)->default(0)->after('tip_amount');
            $table->string('adjustment_reason', 120)->nullable()->after('adjustment_amount');
        });

        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->decimal('adjustment_amount', 12, 2)->default(0)->after('refund_amount');
        });
    }

    public function down(): void
    {
        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->dropColumn('adjustment_amount');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn(['adjustment_amount', 'adjustment_reason']);
        });
    }
};
