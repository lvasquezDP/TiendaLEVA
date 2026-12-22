<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid');
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('amount', 12, 2);
            $table->string('reason', 255);
            $table->foreignId('cashier_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->uuid('cashier_uuid')->nullable();
            $table->string('cashier_name')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'uuid'], 'cash_movements_tenant_uuid_unique');
            $table->index(['tenant_id', 'cash_session_id', 'occurred_at'], 'cash_movements_session_occurred_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
    }
};
