<?php

use App\Models\CustomerDevice;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $serializedDevices = CustomerDevice::query()
            ->where('category', 'aktif')
            ->whereNotNull('serial_number')
            ->where('serial_number', '!=', '-')
            ->where('serial_number', '!=', '')
            ->get();

        foreach ($serializedDevices as $sDev) {
            $devName = strtolower($sDev->jenis_perangkat . ' ' . ($sDev->tipe_model ?? ''));
            CustomerDevice::query()
                ->where('customer_id', $sDev->customer_id)
                ->where('category', 'aktif')
                ->where(function ($q) {
                    $q->whereNull('serial_number')
                      ->orWhere('serial_number', '-')
                      ->orWhere('serial_number', '');
                })
                ->where(function ($q) use ($sDev, $devName) {
                    $q->where('tipe_model', $sDev->jenis_perangkat)
                      ->orWhere('tipe_model', $sDev->tipe_model)
                      ->orWhere(function ($sub) use ($devName) {
                          if (str_contains($devName, 'router')) {
                              $sub->where('jenis_perangkat', 'Router');
                          }
                          if (str_contains($devName, 'ont') || str_contains($devName, 'onu')) {
                              $sub->orWhere('jenis_perangkat', 'ONT/ONU');
                          }
                          if (str_contains($devName, 'radio')) {
                              $sub->orWhere('jenis_perangkat', 'Radio Station');
                          }
                      });
                })
                ->delete();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No reversal needed as removed items were redundant duplicates
    }
};
