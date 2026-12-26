<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('brand')->nullable()->after('name');
            $table->string('presentation')->nullable()->after('brand');
            $table->unsignedBigInteger('seed_catalog_item_id')->nullable()->after('tax_id')->index();
            $table->string('image_path')->nullable()->after('description');
            $table->string('image_thumb_path')->nullable()->after('image_path');
            $table->string('image_source', 30)->nullable()->after('image_thumb_path');
            $table->string('image_source_url', 2048)->nullable()->after('image_source');
            $table->string('image_checksum', 64)->nullable()->after('image_source_url');
            $table->unsignedBigInteger('image_size_bytes')->nullable()->after('image_checksum');
            $table->timestamp('image_updated_at')->nullable()->after('image_size_bytes');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['seed_catalog_item_id']);
            $table->dropColumn([
                'brand',
                'presentation',
                'seed_catalog_item_id',
                'image_path',
                'image_thumb_path',
                'image_source',
                'image_source_url',
                'image_checksum',
                'image_size_bytes',
                'image_updated_at',
            ]);
        });
    }
};
