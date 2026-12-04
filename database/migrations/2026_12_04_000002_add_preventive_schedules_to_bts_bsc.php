<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bts_bsc', function (Blueprint $table) {
            $table->unsignedSmallInteger('monthly_visit_quota')->default(0)->after('status');
        });

        Schema::create('bts_preventive_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bts_bsc_id')->constrained('bts_bsc')->cascadeOnDelete();
            $table->string('period_month', 7)->index(); // Format: YYYY-MM
            $table->unsignedSmallInteger('visit_sequence');
            $table->date('scheduled_date')->nullable()->index();
            $table->foreignId('assigned_technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('team_technician_ids')->nullable();
            $table->string('status', 30)->default('PENDING_SCHEDULE')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('result_summary')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bts_bsc_id', 'period_month', 'visit_sequence'], 'bts_preventive_unique_slot');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bts_preventive_schedules');

        Schema::table('bts_bsc', function (Blueprint $table) {
            $table->dropColumn('monthly_visit_quota');
        });
    }
};
