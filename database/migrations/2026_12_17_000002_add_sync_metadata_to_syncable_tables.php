<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $tables = [
        'branches',
        'warehouses',
        'categories',
        'taxes',
        'products',
        'stocks',
        'stock_movements',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->uuid('uuid')->nullable();
            });

            DB::table($tableName)
                ->whereNull('uuid')
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($tableName): void {
                    foreach ($rows as $row) {
                        DB::table($tableName)
                            ->where('id', $row->id)
                            ->update(['uuid' => (string) Str::uuid()]);
                    }
                });

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->unique(['tenant_id', 'uuid'], $tableName.'_tenant_uuid_unique');
                $table->index(['tenant_id', 'updated_at'], $tableName.'_sync_cursor_index');
            });
        }

        Schema::create('sync_tombstones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('resource', 40);
            $table->uuid('entity_uuid');
            $table->timestamp('deleted_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'resource', 'entity_uuid'], 'sync_tombstones_entity_unique');
            $table->index(['tenant_id', 'deleted_at'], 'sync_tombstones_cursor_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_tombstones');

        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropUnique($tableName.'_tenant_uuid_unique');
                $table->dropIndex($tableName.'_sync_cursor_index');
                $table->dropColumn('uuid');
            });
        }
    }
};
