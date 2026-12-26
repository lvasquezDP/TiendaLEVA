<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seed_catalog_items', function (Blueprint $table): void {
            $table->id();
            $table->string('barcode', 80)->unique();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('presentation')->nullable();
            $table->string('category')->nullable()->index();
            $table->string('unit', 40)->default('pieza');
            $table->string('image_url', 2048)->nullable();
            $table->string('source', 80)->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->decimal('completeness', 5, 2)->nullable();
            $table->unsignedInteger('scans')->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_thumb_path')->nullable();
            $table->string('image_checksum', 64)->nullable();
            $table->string('image_status', 20)->default('pending')->index();
            $table->text('image_error')->nullable();
            $table->unsignedBigInteger('image_size_bytes')->nullable();
            $table->timestamp('image_fetched_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seed_catalog_items');
    }
};
