<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('user_role')->nullable()->index();
            $table->string('action', 50)->index(); // CREATE, UPDATE, DELETE, APPROVE, REJECT, SCHEDULE, SUBMIT_REPORT, VERIFY, LOGIN
            $table->string('module', 50)->index(); // transaksi_masuk, transaksi_keluar, work_order, pelanggan, stok, bts_bsc, pengguna, auth
            $table->string('subject_type')->nullable()->index();
            $table->unsignedBigInteger('subject_id')->nullable()->index();
            $table->string('subject_ref')->nullable()->index(); // e.g. WO-202611-0001, DO-..., C-001
            $table->text('description');
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['module', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
