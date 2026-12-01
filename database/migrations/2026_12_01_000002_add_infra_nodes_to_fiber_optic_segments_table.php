<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('fiber_optic_segments', function (Blueprint $table) {
            $table->unsignedInteger('jumlah_tiang')->default(0)->after('target_month');
            $table->unsignedInteger('jumlah_slack')->default(0)->after('jumlah_tiang');
            $table->string('odc')->nullable()->after('jumlah_slack');
            $table->string('jb')->nullable()->after('odc');
            $table->string('odp')->nullable()->after('jb');
            $table->json('map_nodes')->nullable()->after('coordinates');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fiber_optic_segments', function (Blueprint $table) {
            $table->dropColumn([
                'jumlah_tiang',
                'jumlah_slack',
                'odc',
                'jb',
                'odp',
                'map_nodes',
            ]);
        });
    }
};
