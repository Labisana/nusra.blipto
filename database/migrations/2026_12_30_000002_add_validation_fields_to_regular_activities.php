<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'bts_preventive_schedules',
            'customer_visit_schedules',
            'infra_preventive_schedules',
            'maintenance_activities',
        ];

        foreach ($tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'validated_by')) {
                    $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'validated_at')) {
                    $table->timestamp('validated_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'validation_notes')) {
                    $table->text('validation_notes')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        $tables = [
            'bts_preventive_schedules',
            'customer_visit_schedules',
            'infra_preventive_schedules',
            'maintenance_activities',
        ];

        foreach ($tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'validated_by')) {
                    $table->dropConstrainedForeignId('validated_by');
                }
                if (Schema::hasColumn($tableName, 'validated_at')) {
                    $table->dropColumn('validated_at');
                }
                if (Schema::hasColumn($tableName, 'validation_notes')) {
                    $table->dropColumn('validation_notes');
                }
            });
        }
    }
};
