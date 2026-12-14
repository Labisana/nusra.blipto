<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_prospects', function (Blueprint $table) {
            $table->id();
            $table->string('nama_calon_pelanggan');
            $table->string('kontak', 60)->nullable();
            $table->text('alamat');
            $table->string('tipe_layanan', 50)->default('Broadband');
            $table->string('kebutuhan_bandwidth', 80)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('nearest_odp_name')->nullable();
            $table->string('nearest_segment_name')->nullable();
            $table->decimal('distance_to_odp_meters', 10, 2)->nullable();
            $table->string('coverage_status', 30)->default('SURVEY'); // COVERABLE | SURVEY | OUT_OF_RANGE
            $table->string('pic_sales', 120)->nullable();
            $table->text('catatan')->nullable();
            $table->string('status', 30)->default('NEW'); // NEW | SURVEY | COVERABLE | NOT_COVERABLE | CONVERTED
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_prospects');
    }
};
