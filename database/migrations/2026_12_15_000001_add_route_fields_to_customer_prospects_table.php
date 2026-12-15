<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_prospects', function (Blueprint $table) {
            $table->string('routing_method', 20)->default('straight')->after('distance_to_odp_meters'); // road | straight
            $table->json('route_geometry')->nullable()->after('routing_method'); // [[lat, lng], ...]
        });
    }

    public function down(): void
    {
        Schema::table('customer_prospects', function (Blueprint $table) {
            $table->dropColumn(['routing_method', 'route_geometry']);
        });
    }
};
