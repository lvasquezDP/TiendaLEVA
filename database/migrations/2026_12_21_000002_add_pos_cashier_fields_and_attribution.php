<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable()->after('id');
            $table->string('pos_pin_salt', 64)->nullable()->after('role');
            $table->string('pos_pin_hash', 64)->nullable()->after('pos_pin_salt');
            $table->timestamp('pos_pin_set_at')->nullable()->after('pos_pin_hash');
        });

        DB::table('memberships')
            ->whereNull('uuid')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('memberships')
                        ->where('id', $row->id)
                        ->update(['uuid' => (string) Str::uuid()]);
                }
            });

        Schema::table('memberships', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'uuid'], 'memberships_tenant_uuid_unique');
            $table->index(['tenant_id', 'updated_at'], 'memberships_sync_cursor_index');
        });

        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->foreignId('opened_by_membership_id')->nullable()->after('pos_device_id')->constrained('memberships')->nullOnDelete();
            $table->uuid('opened_by_uuid')->nullable()->after('opened_by_membership_id');
            $table->string('opened_by_name')->nullable()->after('opened_by_uuid');
            $table->foreignId('closed_by_membership_id')->nullable()->after('opened_by_name')->constrained('memberships')->nullOnDelete();
            $table->uuid('closed_by_uuid')->nullable()->after('closed_by_membership_id');
            $table->string('closed_by_name')->nullable()->after('closed_by_uuid');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->foreignId('cashier_membership_id')->nullable()->after('pos_device_id')->constrained('memberships')->nullOnDelete();
            $table->uuid('cashier_uuid')->nullable()->after('cashier_membership_id');
            $table->string('cashier_name')->nullable()->after('cashier_uuid');
            $table->index(['tenant_id', 'cashier_membership_id'], 'sales_tenant_cashier_index');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropIndex('sales_tenant_cashier_index');
            $table->dropConstrainedForeignId('cashier_membership_id');
            $table->dropColumn(['cashier_uuid', 'cashier_name']);
        });

        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closed_by_membership_id');
            $table->dropConstrainedForeignId('opened_by_membership_id');
            $table->dropColumn(['opened_by_uuid', 'opened_by_name', 'closed_by_uuid', 'closed_by_name']);
        });

        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropUnique('memberships_tenant_uuid_unique');
            $table->dropIndex('memberships_sync_cursor_index');
            $table->dropColumn(['uuid', 'pos_pin_salt', 'pos_pin_hash', 'pos_pin_set_at']);
        });
    }
};
