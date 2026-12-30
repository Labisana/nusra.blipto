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
            'installation_reports',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'docx_path')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('docx_path', 500)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        $tables = [
            'bts_preventive_schedules',
            'customer_visit_schedules',
            'infra_preventive_schedules',
            'maintenance_activities',
            'installation_reports',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'docx_path')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('docx_path');
                });
            }
        }
    }
};
