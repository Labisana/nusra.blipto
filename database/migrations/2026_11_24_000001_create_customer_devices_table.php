<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();

            // Kategori perangkat: 'aktif' atau 'pasif'
            $table->string('category', 20)->default('aktif')->index();

            // Spesifikasi perangkat / material
            $table->string('jenis_perangkat', 100)->index();
            $table->string('merk', 100)->nullable();
            $table->string('tipe_model', 150)->nullable();
            $table->string('serial_number', 100)->nullable()->index();
            $table->string('mac_address', 50)->nullable();
            $table->string('spesifikasi')->nullable();

            // Kuantitas & unit
            $table->decimal('jumlah', 10, 2)->default(1);
            $table->string('satuan', 30)->default('Unit');

            // Parameter Rekap Tahunan
            $table->unsignedSmallInteger('tahun_pasang')->index();
            $table->date('tanggal_pasang')->nullable();

            // Kondisi & Status Operasional
            $table->string('kondisi', 50)->default('Baik');
            $table->string('status', 50)->default('Terpasang');
            $table->string('lokasi_titik', 150)->nullable();
            $table->text('keterangan')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_devices');
    }
};
