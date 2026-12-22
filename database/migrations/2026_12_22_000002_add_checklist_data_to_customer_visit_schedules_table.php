<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_visit_schedules', function (Blueprint $table) {
            $table->json('checklist_data')->nullable()->after('result_summary');
        });
    }

    public function down(): void
    {
        Schema::table('customer_visit_schedules', function (Blueprint $table) {
            $table->dropColumn('checklist_data');
        });
    }
};
