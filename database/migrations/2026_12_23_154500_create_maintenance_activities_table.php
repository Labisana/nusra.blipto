<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('maintenance_activities')) {
            return;
        }

        Schema::create('maintenance_activities', function (Blueprint $table): void {
            $table->id();
            $table->string('portego_ticket_id', 100)->unique();
            $table->string('ticket_number', 100)->index();
            $table->string('subject')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('sid', 100)->nullable();
            $table->date('scheduled_date')->nullable()->index();
            $table->foreignId('assigned_technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('team_technician_ids')->nullable();
            $table->string('status', 30)->default('SCHEDULED')->index();
            $table->text('notes')->nullable();
            $table->text('result_summary')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_activities');
    }
};
