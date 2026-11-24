<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDeviceTest extends TestCase
{
    use RefreshDatabase;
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

    public function test_customer_lastmile_fo_and_wireless_rules(): void
    {
        // Test FO clears radio_station and ap_sektor
        $foCustomer = Customer::factory()->create([
            'lastmile' => 'FO',
            'onu_ont' => 'ZTE F609',
            'odp' => 'ODP-01',
            'pon_port' => 'Port 1',
            'radio_station' => 'Should be cleared',
            'ap_sektor' => 'Should be cleared',
            'service' => 'MANAGE SERVICE',
        ]);

        $this->assertEquals('FO', $foCustomer->lastmile);
        $this->assertEquals('MANAGE SERVICE', $foCustomer->service);
        $this->assertNull($foCustomer->fresh()->radio_station);
        $this->assertNull($foCustomer->fresh()->ap_sektor);
        $this->assertEquals('ZTE F609', $foCustomer->fresh()->onu_ont);

        // Test WIRELESS clears onu_ont, odp, and pon_port
        $wirelessCustomer = Customer::factory()->create([
            'lastmile' => 'WIRELESS',
            'radio_station' => 'LHG 5',
            'ap_sektor' => 'Sektor 1',
            'onu_ont' => 'Should be cleared',
            'odp' => 'Should be cleared',
            'pon_port' => 'Should be cleared',
            'service' => 'NON MANAGE SERVICE',
        ]);

        $this->assertEquals('WIRELESS', $wirelessCustomer->lastmile);
        $this->assertEquals('NON MANAGE SERVICE', $wirelessCustomer->service);
        $this->assertNull($wirelessCustomer->fresh()->onu_ont);
        $this->assertNull($wirelessCustomer->fresh()->odp);
        $this->assertNull($wirelessCustomer->fresh()->pon_port);
        $this->assertEquals('LHG 5', $wirelessCustomer->fresh()->radio_station);
    }
}
