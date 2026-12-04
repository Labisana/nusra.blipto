<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bts_preventive_schedules', function (Blueprint $table) {
            $table->unsignedTinyInteger('target_week')->default(1)->after('visit_sequence')->index();
        });
    }

    public function down(): void
    {
        Schema::table('bts_preventive_schedules', function (Blueprint $table) {
            $table->dropColumn('target_week');
        });
    }
};
