<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('work_orders', 'continuation_reason')) {
                $table->text('continuation_reason')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('work_orders', 'continuation_scheduled_at')) {
                $table->dateTime('continuation_scheduled_at')->nullable()->after('continuation_reason');
            }
            if (!Schema::hasColumn('work_orders', 'continuation_acknowledged_by')) {
                $table->foreignId('continuation_acknowledged_by')->nullable()->after('continuation_scheduled_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('work_orders', 'continuation_acknowledged_at')) {
                $table->dateTime('continuation_acknowledged_at')->nullable()->after('continuation_acknowledged_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            if (Schema::hasColumn('work_orders', 'continuation_acknowledged_by')) {
                $table->dropForeign(['continuation_acknowledged_by']);
                $table->dropColumn('continuation_acknowledged_by');
            }
            if (Schema::hasColumn('work_orders', 'continuation_acknowledged_at')) {
                $table->dropColumn('continuation_acknowledged_at');
            }
            if (Schema::hasColumn('work_orders', 'continuation_scheduled_at')) {
                $table->dropColumn('continuation_scheduled_at');
            }
            if (Schema::hasColumn('work_orders', 'continuation_reason')) {
                $table->dropColumn('continuation_reason');
            }
        });
    }
};
