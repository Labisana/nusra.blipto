<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->string('wo_number')->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('assigned_technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('scheduled_at')->nullable()->index();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->string('status')->default('PENDING_SCHEDULE')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
            $table->index(['customer_id', 'status']);
            $table->index(['assigned_technician_id', 'status']);
        });

        Schema::create('installation_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->dateTime('submitted_at')->index();
            $table->dateTime('actual_finished_at')->nullable();
            $table->text('technical_summary')->nullable();
            $table->json('attachments')->nullable();
            $table->json('materials')->nullable();
            $table->string('verification_status')->default('PENDING')->index();
            $table->text('verification_notes')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();

            $table->index(['work_order_id', 'verification_status']);
        });

        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->foreignId('work_order_id')
                ->nullable()
                ->after('customer_id')
                ->constrained('work_orders')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_order_id');
        });

        Schema::dropIfExists('installation_reports');
        Schema::dropIfExists('work_orders');
    }
};
