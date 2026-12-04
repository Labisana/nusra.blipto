<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bts_preventive_schedules', function (Blueprint $table) {
            $table->json('checklist_data')->nullable()->after('result_summary');
            $table->json('attachments')->nullable()->after('checklist_data');
        });
    }

    public function down(): void
    {
        Schema::table('bts_preventive_schedules', function (Blueprint $table) {
            $table->dropColumn(['checklist_data', 'attachments']);
        });
    }
};
