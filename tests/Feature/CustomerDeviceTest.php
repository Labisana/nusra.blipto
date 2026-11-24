<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\User;
use Tests\TestCase;

class CustomerDeviceTest extends TestCase
{
    public function test_customer_can_have_active_and_passive_devices(): void
    {
        $customer = Customer::factory()->create();

        $active = CustomerDevice::create([
            'customer_id' => $customer->id,
            'category' => 'aktif',
            'jenis_perangkat' => 'ONT/ONU',
            'merk' => 'ZTE',
            'tipe_model' => 'ZXHN F609',
            'serial_number' => 'ZTEG123456',
            'jumlah' => 1,
            'satuan' => 'Unit',
            'tahun_pasang' => 2026,
            'kondisi' => 'Baik',
            'status' => 'Terpasang',
        ]);

        $passive = CustomerDevice::create([
            'customer_id' => $customer->id,
            'category' => 'pasif',
            'jenis_perangkat' => 'Drop Core Fiber Optik',
            'jumlah' => 100,
            'satuan' => 'Meter',
            'tahun_pasang' => 2026,
            'kondisi' => 'Baik',
            'status' => 'Terpasang',
        ]);

        $this->assertEquals(1, $customer->activeDevices()->count());
        $this->assertEquals(1, $customer->passiveDevices()->count());
        $this->assertEquals(2, $customer->devices()->count());
    }

    public function test_user_can_access_device_rekap(): void
    {
        $user = User::factory()->create(['role' => Role::Spv]);

        $response = $this->actingAs($user)
            ->get(route('customers.devices.rekap'));

        $response->assertOk();
    }

    public function test_user_can_export_device_rekap_csv(): void
    {
        $user = User::factory()->create(['role' => Role::Spv]);

        $response = $this->actingAs($user)
            ->get(route('customers.devices.export', ['year' => 2026]));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=utf-8');
    }

    public function test_authorized_user_can_add_device_to_customer(): void
    {
        $spv = User::factory()->create(['role' => Role::Spv]);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($spv)
            ->post(route('customers.devices.store', $customer), [
                'category' => 'aktif',
                'jenis_perangkat' => 'Router',
                'merk' => 'Mikrotik',
                'tipe_model' => 'RB750Gr3',
                'serial_number' => 'SN-MTK-999',
                'jumlah' => 1,
                'satuan' => 'Unit',
                'tahun_pasang' => 2026,
                'kondisi' => 'Baik',
                'status' => 'Terpasang',
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('customer_devices', [
            'customer_id' => $customer->id,
            'serial_number' => 'SN-MTK-999',
            'category' => 'aktif',
        ]);
    }

    public function test_tahun_pasang_is_auto_derived_from_tanggal_pasang(): void
    {
        $customer = Customer::factory()->create();

        $device = CustomerDevice::create([
            'customer_id' => $customer->id,
            'category' => 'aktif',
            'jenis_perangkat' => 'ONT/ONU',
            'jumlah' => 1,
            'satuan' => 'Unit',
            'tanggal_pasang' => '2025-08-20',
            'kondisi' => 'Baik',
            'status' => 'Terpasang',
        ]);

        $this->assertEquals(2025, $device->fresh()->tahun_pasang);
    }
}
