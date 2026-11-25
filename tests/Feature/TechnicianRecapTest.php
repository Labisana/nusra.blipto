<?php

use App\Enums\CustomerType;
use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('only spv can view the technician activity recap page', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);
    $teknisi = User::factory()->create(['role' => Role::Teknisi]);

    $this->actingAs($teknisi)
        ->get('/work-orders/rekap-kegiatan')
        ->assertForbidden();

    $this->actingAs($spv)
        ->get('/work-orders/rekap-kegiatan')
        ->assertOk();
});

test('only spv can export technician activities to csv', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);
    $teknisi = User::factory()->create(['role' => Role::Teknisi]);

    $this->actingAs($teknisi)
        ->get('/work-orders/rekap-kegiatan/export')
        ->assertForbidden();

    $this->actingAs($spv)
        ->get('/work-orders/rekap-kegiatan/export')
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');
});

test('spv can schedule work order with lead technician and team technicians', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);
    $leadTech = User::factory()->create(['role' => Role::Teknisi]);
    $teamTech1 = User::factory()->create(['role' => Role::Teknisi]);
    $teamTech2 = User::factory()->create(['role' => Role::Teknisi]);

    $customer = Customer::create([
        'nama_pelanggan' => 'PT Testing Mandiri',
        'tipe_pelanggan' => CustomerType::Broadband,
        'lastmile' => 'FO',
        'status' => 'Aktif',
    ]);

    $workOrder = WorkOrder::create([
        'wo_number' => 'WO-TEST-001',
        'customer_id' => $customer->id,
        'status' => WorkOrderStatus::PendingSchedule,
        'created_by' => $spv->id,
    ]);

    $scheduleTime = Carbon::now()->addDay()->format('Y-m-d H:i');

    $response = $this->actingAs($spv)
        ->post("/work-orders/{$workOrder->id}/schedule", [
            'assigned_technician_id' => $leadTech->id,
            'team_technician_ids' => [$teamTech1->id, $teamTech2->id],
            'scheduled_at' => $scheduleTime,
            'notes' => 'Pasang modem dan cek redaman ODP',
        ]);

    $response->assertRedirect();

    $workOrder->refresh();

    expect($workOrder->status)->toBe(WorkOrderStatus::Scheduled)
        ->and($workOrder->assigned_technician_id)->toBe($leadTech->id)
        ->and($workOrder->team_technician_ids)->toBe([$teamTech1->id, $teamTech2->id])
        ->and($workOrder->team_technicians)->toHaveCount(2);

    // Filter scope for technician works for both lead and team members
    expect(WorkOrder::forTechnician($leadTech->id)->count())->toBe(1)
        ->and(WorkOrder::forTechnician($teamTech1->id)->count())->toBe(1)
        ->and(WorkOrder::forTechnician($teamTech2->id)->count())->toBe(1);
});
