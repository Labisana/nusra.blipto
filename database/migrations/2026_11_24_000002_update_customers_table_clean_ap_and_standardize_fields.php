<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Normalisasi data lastmile dan service pada database
        if (Schema::hasTable('customers')) {
            // Normalisasi lastmile
            DB::table('customers')
                ->where('lastmile', 'like', '%fiber%')
                ->orWhere('lastmile', 'like', '%fo%')
                ->update(['lastmile' => 'FO']);

            DB::table('customers')
                ->where('lastmile', 'like', '%wire%')
                ->update(['lastmile' => 'WIRELESS']);

            // Normalisasi service: MANAGE SERVICE atau NON MANAGE SERVICE
            DB::table('customers')
                ->where('service', 'like', '%managed%')
                ->orWhere('service', 'like', '%manage%')
                ->update(['service' => 'MANAGE SERVICE']);

            DB::table('customers')
                ->where('service', 'not like', '%manage%')
                ->orWhereNull('service')
                ->update(['service' => 'NON MANAGE SERVICE']);

            // Sesuai aturan: jika FO, kosongkan radio_station & ap_sektor
            DB::table('customers')
                ->where('lastmile', 'FO')
                ->update([
                    'radio_station' => null,
                    'ap_sektor' => null,
                ]);

            // Jika WIRELESS, kosongkan onu_ont, odp, pon_port
            DB::table('customers')
                ->where('lastmile', 'WIRELESS')
                ->update([
                    'onu_ont' => null,
                    'odp' => null,
                    'pon_port' => null,
                ]);

            // 2. Hapus kolom jumlah_ap, merk_ap, tipe_ap
            Schema::table('customers', function (Blueprint $table) {
                $columnsToDrop = [];
                if (Schema::hasColumn('customers', 'jumlah_ap')) {
                    $columnsToDrop[] = 'jumlah_ap';
                }
                if (Schema::hasColumn('customers', 'merk_ap')) {
                    $columnsToDrop[] = 'merk_ap';
                }
                if (Schema::hasColumn('customers', 'tipe_ap')) {
                    $columnsToDrop[] = 'tipe_ap';
                }

                if (!empty($columnsToDrop)) {
                    $table->dropColumn($columnsToDrop);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table) {
                if (!Schema::hasColumn('customers', 'jumlah_ap')) {
                    $table->unsignedInteger('jumlah_ap')->nullable();
                }
                if (!Schema::hasColumn('customers', 'merk_ap')) {
                    $table->string('merk_ap')->nullable();
                }
                if (!Schema::hasColumn('customers', 'tipe_ap')) {
                    $table->string('tipe_ap')->nullable();
                }
            });
        }
    }
};
