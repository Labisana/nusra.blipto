<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('infra_preventive_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiber_optic_segment_id')->constrained('fiber_optic_segments')->cascadeOnDelete();
            $table->string('period_month', 7)->index(); // YYYY-MM
            $table->unsignedTinyInteger('visit_sequence')->default(1);
            $table->unsignedTinyInteger('monthly_quota')->default(2);
            $table->unsignedTinyInteger('target_week')->default(1); // 1..4
            $table->date('scheduled_date')->nullable();
            $table->foreignId('assigned_technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('team_technician_ids')->nullable();
            $table->string('status', 30)->default('PENDING_SCHEDULE')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('result_summary')->nullable();
            $table->json('checklist_data')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['fiber_optic_segment_id', 'period_month', 'visit_sequence'],
                'infra_prev_segment_period_seq_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('infra_preventive_schedules');
    }
};
