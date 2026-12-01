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
        Schema::create('fiber_optic_segments', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('no')->nullable()->index();
            $table->string('segmen_id')->unique();
            $table->string('nama_segmen');
            $table->string('area_kota')->nullable()->index();
            $table->string('klasifikasi')->default('Distribusi')->index(); // Backbone | Distribusi
            $table->string('letak_kabel')->default('Udara')->index(); // Udara | Darat
            $table->unsignedInteger('jumlah_core')->default(12);
            $table->decimal('panjang_kabel', 12, 2)->default(0); // dalam meter
            $table->string('target_month')->nullable(); // Target Month (Visit)
            $table->json('coordinates')->nullable(); // Array of [lat, lng]
            $table->string('color')->nullable();
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fiber_optic_segments');
    }
};
