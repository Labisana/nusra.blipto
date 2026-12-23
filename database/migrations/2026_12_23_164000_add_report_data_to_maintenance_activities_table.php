<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_activities', function (Blueprint $table): void {
            if (! Schema::hasColumn('maintenance_activities', 'report_data')) {
                $table->json('report_data')->nullable()->after('result_summary');
            }
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_activities', function (Blueprint $table): void {
            if (Schema::hasColumn('maintenance_activities', 'report_data')) {
                $table->dropColumn('report_data');
            }
        });
    }
};
