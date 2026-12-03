<?php

use App\Enums\Role;
use App\Models\FiberOpticSegment;
use App\Models\User;
use App\Services\KmzService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

test('authenticated users can view fiber optic infrastructure map page', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);

    FiberOpticSegment::create([
        'no' => 1,
        'segmen_id' => 'FO-MTR-001',
        'nama_segmen' => 'Backbone Mataram - Cakra',
        'area_kota' => 'Mataram',
        'klasifikasi' => 'Backbone',
        'letak_kabel' => 'Udara',
        'jumlah_core' => 48,
        'panjang_kabel' => 2500,
        'target_month' => 'Desember 2026',
        'coordinates' => [
            [-8.5833, 116.1167],
            [-8.5900, 116.1350],
        ],
    ]);

    $response = $this->actingAs($admin)->get('/infrastruktur-fo');

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('fiber-optic/Index')
        ->has('segments', 1)
        ->where('segments.0.segmen_id', 'FO-MTR-001')
        ->where('stats.backbone_count', 1)
    );
});

test('admin can create, update, and delete fiber optic segment with automatic distance calculation', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $teknisi = User::factory()->create(['role' => Role::Teknisi]);

    // Teknisi cannot create segment
    $this->actingAs($teknisi)->post('/infrastruktur-fo', [
        'segmen_id' => 'FO-BLK-01',
        'nama_segmen' => 'Test Teknisi',
        'klasifikasi' => 'Distribusi',
        'letak_kabel' => 'Udara',
        'jumlah_core' => 12,
    ])->assertForbidden();

    // Admin creates segment without panjang_kabel -> auto calculated from coordinates
    $this->actingAs($admin)->post('/infrastruktur-fo', [
        'no' => 1,
        'segmen_id' => 'FO-PRY-001',
        'nama_segmen' => 'Distribusi Praya Kota',
        'area_kota' => 'Lombok Tengah',
        'klasifikasi' => 'Distribusi',
        'letak_kabel' => 'Darat',
        'jumlah_core' => 24,
        'panjang_kabel' => 0,
        'target_month' => 'Januari 2027',
        'coordinates' => [
            [-8.7050, 116.2700],
            [-8.7150, 116.2800],
        ],
    ])->assertRedirect();

    $segment = FiberOpticSegment::where('segmen_id', 'FO-PRY-001')->first();
    expect($segment)->not->toBeNull()
        ->and($segment->klasifikasi)->toBe('Distribusi')
        ->and($segment->letak_kabel)->toBe('Darat')
        ->and($segment->jumlah_core)->toBe(24)
        ->and($segment->panjang_kabel)->toBeGreaterThan(1000)
        ->and($segment->target_month)->toBe('Januari 2027');

    // Admin updates segment
    $this->actingAs($admin)->put("/infrastruktur-fo/{$segment->id}", [
        'no' => 2,
        'segmen_id' => 'FO-PRY-001',
        'nama_segmen' => 'Backbone Praya - Bandara',
        'area_kota' => 'Lombok Tengah',
        'klasifikasi' => 'Backbone',
        'letak_kabel' => 'Udara',
        'jumlah_core' => 96,
        'panjang_kabel' => 5400,
        'target_month' => 'Februari 2027',
        'coordinates' => [
            [-8.7050, 116.2700],
            [-8.7550, 116.2750],
        ],
    ])->assertRedirect();

    expect($segment->fresh()->klasifikasi)->toBe('Backbone')
        ->and($segment->fresh()->jumlah_core)->toBe(96)
        ->and($segment->fresh()->panjang_kabel)->toBe(5400.0);

    // Admin deletes segment
    $this->actingAs($admin)->delete("/infrastruktur-fo/{$segment->id}")->assertRedirect();
    expect(FiberOpticSegment::find($segment->id))->toBeNull();
});

test('can export fiber optic segments to KMZ and re-import KMZ cleanly', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);

    $seg = FiberOpticSegment::create([
        'no' => 10,
        'segmen_id' => 'FO-EXP-010',
        'nama_segmen' => 'Backbone Senggigi',
        'area_kota' => 'Lombok Barat',
        'klasifikasi' => 'Backbone',
        'letak_kabel' => 'Udara',
        'jumlah_core' => 48,
        'panjang_kabel' => 3200.5,
        'target_month' => 'Maret 2027',
        'jumlah_tiang' => 15,
        'jumlah_slack' => 3,
        'odc' => 'ODC-SBG-01',
        'jb' => 'JB-01, JB-02',
        'odp' => 'ODP-SBG-05',
        'coordinates' => [
            [-8.4900, 116.0400],
            [-8.5100, 116.0550],
        ],
        'map_nodes' => [
            ['type' => 'ODC', 'name' => 'ODC-SBG-01', 'lat' => -8.4910, 'lng' => 116.0410],
            ['type' => 'ODP', 'name' => 'ODP-SBG-05', 'lat' => -8.5080, 'lng' => 116.0540],
        ],
    ]);

    // 1. Export KMZ via endpoint
    $response = $this->actingAs($admin)->get('/infrastruktur-fo/export-kmz');
    $response->assertOk();
    $response->assertHeader('content-type', 'application/vnd.google-earth.kmz');

    $file = $response->getFile();
    $zip = new ZipArchive;
    expect($zip->open($file->getPathname()))->toBeTrue();
    $kml = $zip->getFromName('doc.kml');
    $zip->close();

    expect($kml)->toBeString()
        ->and($kml)->toContain('FO-EXP-010')
        ->and($kml)->toContain('Backbone Senggigi')
        ->and($kml)->toContain('Lombok Barat')
        ->and($kml)->toContain('48')
        ->and($kml)->toContain('Maret 2027')
        ->and($kml)->toContain('ODC-SBG-01')
        ->and($kml)->toContain('ODP-SBG-05')
        ->and($kml)->toContain('116.04,-8.49,0');

    // 2. Delete existing data, then import the exported KMZ back
    $seg->delete();
    expect(FiberOpticSegment::count())->toBe(0);

    $kmzPath = app(KmzService::class)->exportToKmz(collect([
        new FiberOpticSegment([
            'no' => 10,
            'segmen_id' => 'FO-EXP-010',
            'nama_segmen' => 'Backbone Senggigi',
            'area_kota' => 'Lombok Barat',
            'klasifikasi' => 'Backbone',
            'letak_kabel' => 'Udara',
            'jumlah_core' => 48,
            'panjang_kabel' => 3200.5,
            'target_month' => 'Maret 2027',
            'jumlah_tiang' => 15,
            'jumlah_slack' => 3,
            'odc' => 'ODC-SBG-01',
            'jb' => 'JB-01, JB-02',
            'odp' => 'ODP-SBG-05',
            'coordinates' => [
                [-8.4900, 116.0400],
                [-8.5100, 116.0550],
            ],
            'map_nodes' => [
                ['type' => 'ODC', 'name' => 'ODC-SBG-01', 'lat' => -8.4910, 'lng' => 116.0410],
                ['type' => 'ODP', 'name' => 'ODP-SBG-05', 'lat' => -8.5080, 'lng' => 116.0540],
            ],
        ]),
    ]));

    $uploaded = new UploadedFile($kmzPath, 'test-infra.kmz', 'application/vnd.google-earth.kmz', null, true);

    $importRes = $this->actingAs($admin)->post('/infrastruktur-fo/import-kmz', [
        'file' => $uploaded,
    ]);
    $importRes->assertRedirect();
    $importRes->assertSessionHas('toast.type', 'success');

    $imported = FiberOpticSegment::where('segmen_id', 'FO-EXP-010')->first();
    expect($imported)->not->toBeNull()
        ->and($imported->no)->toBe(10)
        ->and($imported->nama_segmen)->toBe('Backbone Senggigi')
        ->and($imported->area_kota)->toBe('Lombok Barat')
        ->and($imported->klasifikasi)->toBe('Backbone')
        ->and($imported->letak_kabel)->toBe('Udara')
        ->and($imported->jumlah_core)->toBe(48)
        ->and($imported->panjang_kabel)->toBe(3200.5)
        ->and($imported->target_month)->toBe('Maret 2027')
        ->and($imported->jumlah_tiang)->toBe(15)
        ->and($imported->jumlah_slack)->toBe(3)
        ->and($imported->odc)->toBe('ODC-SBG-01')
        ->and($imported->jb)->toBe('JB-01, JB-02')
        ->and($imported->odp)->toBe('ODP-SBG-05')
        ->and($imported->coordinates)->toHaveCount(2)
        ->and($imported->map_nodes)->toHaveCount(2);

    @unlink($kmzPath);
});

test('odp nodes link to matching customers and segment edit can delete map_nodes', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);

    \App\Models\Customer::create([
        'nama_pelanggan' => 'PT Pelanggan ODP 1',
        'tipe_pelanggan' => \App\Enums\CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::Aktif,
        'cid' => 'CID-ODP-01',
        'odp' => 'ODP-MTR-01',
    ]);

    $seg = FiberOpticSegment::create([
        'no' => 1,
        'segmen_id' => 'FO-LINK-01',
        'nama_segmen' => 'Distribusi ODP Link',
        'klasifikasi' => 'Distribusi',
        'letak_kabel' => 'Udara',
        'jumlah_core' => 12,
        'panjang_kabel' => 500,
        'jumlah_tiang' => 2,
        'odp' => 'ODP-MTR-01',
        'map_nodes' => [
            ['type' => 'Tiang', 'name' => 'Tiang-01', 'lat' => -8.58, 'lng' => 116.11],
            ['type' => 'ODP', 'name' => 'ODP-MTR-01', 'lat' => -8.581, 'lng' => 116.111],
        ],
    ]);

    $response = $this->actingAs($admin)->get('/infrastruktur-fo');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('fiber-optic/Index')
        ->has('odpCustomers.ODP-MTR-01', 1)
        ->where('odpCustomers.ODP-MTR-01.0.nama_pelanggan', 'PT Pelanggan ODP 1')
        ->where('customerOdpOptions.0', 'ODP-MTR-01')
    );

    // Edit segment to delete the Tiang node and keep only ODP
    $this->actingAs($admin)->put("/infrastruktur-fo/{$seg->id}", [
        'no' => 1,
        'segmen_id' => 'FO-LINK-01',
        'nama_segmen' => 'Distribusi ODP Link',
        'klasifikasi' => 'Distribusi',
        'letak_kabel' => 'Udara',
        'jumlah_core' => 12,
        'panjang_kabel' => 500,
        'jumlah_tiang' => 0,
        'odp' => 'ODP-MTR-01',
        'map_nodes' => [
            ['type' => 'ODP', 'name' => 'ODP-MTR-01', 'lat' => -8.581, 'lng' => 116.111],
        ],
    ])->assertRedirect();

    expect($seg->fresh()->map_nodes)->toHaveCount(1)
        ->and($seg->fresh()->jumlah_tiang)->toBe(0);
});

test('admin can add infrastructure item by coordinates directly to a segment', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);

    $seg = FiberOpticSegment::create([
        'no' => 1,
        'segmen_id' => 'FO-COORD-01',
        'nama_segmen' => 'Segmen Input Koordinat',
        'klasifikasi' => 'Distribusi',
        'letak_kabel' => 'Udara',
        'jumlah_core' => 12,
        'panjang_kabel' => 1000,
    ]);

    $response = $this->actingAs($admin)->post("/infrastruktur-fo/{$seg->id}/nodes", [
        'type' => 'ODP',
        'name' => 'ODP-COORD-01',
        'lat' => -8.5833,
        'lng' => 116.1167,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('toast.type', 'success');

    $fresh = $seg->fresh();
    expect($fresh->map_nodes)->toHaveCount(1)
        ->and($fresh->map_nodes[0]['type'])->toBe('ODP')
        ->and($fresh->map_nodes[0]['name'])->toBe('ODP-COORD-01')
        ->and($fresh->map_nodes[0]['lat'])->toBe(-8.5833)
        ->and($fresh->map_nodes[0]['lng'])->toBe(116.1167)
        ->and($fresh->odp)->toBe('ODP-COORD-01');
});
