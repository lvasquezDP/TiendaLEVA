<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('pos_device_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('open')->index();
            $table->decimal('opening_amount', 12, 2)->default(0);
            $table->decimal('expected_amount', 12, 2)->nullable();
            $table->decimal('counted_amount', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'uuid'], 'cash_sessions_tenant_uuid_unique');
            $table->index(['tenant_id', 'status'], 'cash_sessions_tenant_status_index');
            $table->index(['tenant_id', 'pos_device_id', 'status'], 'cash_sessions_device_status_index');
            $table->index(['tenant_id', 'opened_at'], 'cash_sessions_opened_at_index');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('cash_session_id')->nullable()->after('pos_device_id')->constrained('cash_sessions')->nullOnDelete();
            $table->index(['tenant_id', 'cash_session_id'], 'sales_tenant_cash_session_index');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cash_session_id');
        });

        Schema::dropIfExists('cash_sessions');
    }
};
