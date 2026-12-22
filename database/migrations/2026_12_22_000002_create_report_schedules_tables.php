<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('enabled')->default(false);
            $table->string('frequency', 20)->default('monthly');
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->string('send_time', 5)->default('08:00');
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('include_owners')->default(true);
            $table->json('recipients')->nullable();
            $table->string('content_mode', 20)->default('all');
            $table->json('sections')->nullable();
            $table->json('formats')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'enabled'], 'report_schedules_tenant_enabled_index');
        });

        Schema::create('report_schedule_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_schedule_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('scheduled');
            $table->date('period_from');
            $table->date('period_to');
            $table->string('period_key', 40)->nullable();
            $table->json('recipients')->nullable();
            $table->json('formats')->nullable();
            $table->json('sections')->nullable();
            $table->string('status', 20)->default('queued');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'report_schedule_id', 'period_key'], 'report_schedule_runs_schedule_period_unique');
            $table->index(['tenant_id', 'created_at'], 'report_schedule_runs_tenant_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_schedule_runs');
        Schema::dropIfExists('report_schedules');
    }
};
