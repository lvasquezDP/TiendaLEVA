<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('pairing_code_hash', 64)->nullable();
            $table->timestamp('pairing_expires_at')->nullable();
            $table->string('api_token_hash', 64)->nullable();
            $table->timestamp('paired_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'uuid'], 'pos_devices_tenant_uuid_unique');
            $table->unique(['tenant_id', 'name'], 'pos_devices_tenant_name_unique');
            $table->index(['tenant_id', 'api_token_hash'], 'pos_devices_tenant_token_index');
            $table->index(['tenant_id', 'pairing_code_hash'], 'pos_devices_tenant_pairing_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_devices');
    }
};
