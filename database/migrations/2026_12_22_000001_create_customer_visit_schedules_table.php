<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_visit_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('period_month', 7)->index(); // YYYY-MM
            $table->string('visit_cycle', 20); // 1_BULAN | 3_BULAN
            $table->unsignedTinyInteger('quarter_slot')->default(0); // 0 = bulanan, 1..3 = kelompok 3 bulanan
            $table->unsignedTinyInteger('target_week')->default(1); // 1..4
            $table->date('scheduled_date')->nullable();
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

            $table->unique(['customer_id', 'period_month'], 'cust_visit_customer_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_visit_schedules');
    }
};
