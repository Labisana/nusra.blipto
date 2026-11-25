<?php

use App\Enums\CustomerType;
use App\Enums\Role;
use App\Enums\TransactionActivity;
use App\Enums\TransactionDirection;
use App\Enums\WorkOrderStatus;
use App\Models\Customer;
use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\StockTransactionItem;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('users can log in with email, name, or phone number', function () {
    $user = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@nusra.test',
        'phone' => '081298765432',
        'password' => bcrypt('password123'),
        'role' => Role::Teknisi,
    ]);

    // 1. Login with Email
    $responseEmail = $this->post('/login', [
        'email' => 'budi@nusra.test',
        'password' => 'password123',
    ]);
    $responseEmail->assertRedirect();
    $this->assertAuthenticatedAs($user);
    $this->post('/logout');

    // 2. Login with Name
    $responseName = $this->post('/login', [
        'email' => 'Budi Santoso',
        'password' => 'password123',
    ]);
    $responseName->assertRedirect();
    $this->assertAuthenticatedAs($user);
    $this->post('/logout');

    // 3. Login with Phone Number
    $responsePhone = $this->post('/login', [
        'email' => '081298765432',
        'password' => 'password123',
    ]);
    $responsePhone->assertRedirect();
    $this->assertAuthenticatedAs($user);
    $this->post('/logout');

    // 4. Login with Formatted Phone Number
    $responseFormattedPhone = $this->post('/login', [
        'email' => '0812-9876-5432',
        'password' => 'password123',
    ]);
    $responseFormattedPhone->assertRedirect();
    $this->assertAuthenticatedAs($user);
    $this->post('/logout');

    // 5. Wrong Password
    $responseWrong = $this->post('/login', [
        'email' => 'budi@nusra.test',
        'password' => 'wrongpassword',
    ]);
    $responseWrong->assertSessionHasErrors();
    $this->assertGuest();
});

test('teknisi cannot view or export customer devices recap page', function () {
    $teknisi = User::factory()->create(['role' => Role::Teknisi]);
    $admin = User::factory()->create(['role' => Role::Admin]);
    $spv = User::factory()->create(['role' => Role::Spv]);

    // Teknisi is blocked
    $this->actingAs($teknisi)
        ->get('/pelanggan/rekap-perangkat')
        ->assertForbidden();

    $this->actingAs($teknisi)
        ->get('/pelanggan/rekap-perangkat/export')
        ->assertForbidden();

    // Admin & SPV can access
    $this->actingAs($admin)
        ->get('/pelanggan/rekap-perangkat')
        ->assertOk();

    $this->actingAs($spv)
        ->get('/pelanggan/rekap-perangkat')
        ->assertOk();
});

test('work order includes warehouse outgoing items for router and ont synchronization', function () {
    $customer = Customer::create([
        'nama_pelanggan' => 'PT Sinar Abadi',
        'tipe_pelanggan' => CustomerType::Broadband,
        'lastmile' => 'FO',
        'status' => 'Pending Instalasi',
    ]);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-SYNC-001',
        'customer_id' => $customer->id,
        'status' => WorkOrderStatus::Scheduled,
    ]);

    $routerItem = Item::create([
        'sku' => 'ROUTER-RB750-001',
        'name' => 'Router Mikrotik RB750Gr3',
        'type' => 'serial',
        'unit' => 'Unit',
    ]);

    $onuItem = Item::create([
        'sku' => 'ONU-ZTE-F609-001',
        'name' => 'ONU ZTE F609',
        'type' => 'serial',
        'unit' => 'Unit',
    ]);

    $tx = StockTransaction::create([
        'reference' => 'BK-TEST-001',
        'direction' => TransactionDirection::Out,
        'activity' => TransactionActivity::Instalasi,
        'customer_id' => $customer->id,
        'work_order_id' => $wo->id,
        'transaction_date' => now()->toDateString(),
    ]);

    StockTransactionItem::create([
        'stock_transaction_id' => $tx->id,
        'item_id' => $routerItem->id,
        'quantity' => 1,
        'serials_json' => ['SN-RB-12345'],
    ]);

    StockTransactionItem::create([
        'stock_transaction_id' => $tx->id,
        'item_id' => $onuItem->id,
        'quantity' => 1,
        'serials_json' => ['SN-ZTE-67890'],
    ]);

    $wo->refresh();
    $outgoing = $wo->warehouse_outgoing_items;

    expect($outgoing)->toHaveCount(2)
        ->and($outgoing[0]['item_name'])->toBe('Router Mikrotik RB750Gr3')
        ->and($outgoing[0]['serial_numbers'])->toBe(['SN-RB-12345'])
        ->and($outgoing[1]['item_name'])->toBe('ONU ZTE F609')
        ->and($outgoing[1]['serial_numbers'])->toBe(['SN-ZTE-67890']);
});

test('customer index page renders cleanly for authenticated users with devices and null bts', function () {
    $user = User::factory()->create([
        'role' => Role::Spv,
    ]);

    $customer = Customer::create([
        'nama_pelanggan' => 'PT Pelanggan Refresh Test',
        'tipe_pelanggan' => CustomerType::Broadband,
        'lastmile' => 'FO',
        'status' => 'Pending Instalasi',
        'bts_bsc_id' => null,
    ]);

    $response = $this->actingAs($user)->get('/pelanggan');

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('customers/Index')
            ->has('customers')
            ->has('btsOptions')
            ->has('filters')
            ->has('options')
        );
});

test('technical support representative and area roles have technician permissions and can be assigned to work orders', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);
    $tsRep = User::factory()->create([
        'name' => 'Faisal TSR',
        'role' => Role::TsRepresentative,
    ]);
    $tsArea = User::factory()->create([
        'name' => 'Doni TSA',
        'role' => Role::TsArea,
    ]);

    // 1. Permission checks
    expect($tsRep->isTeknisi())->toBeTrue()
        ->and($tsRep->isTsRepresentative())->toBeTrue()
        ->and($tsRep->canManage())->toBeFalse()
        ->and($tsRep->canViewReports())->toBeFalse()
        ->and($tsRep->canManageUsers())->toBeFalse()
        ->and($tsRep->canApprove())->toBeFalse()
        ->and($tsRep->canViewActivityLogs())->toBeFalse();

    expect($tsArea->isTeknisi())->toBeTrue()
        ->and($tsArea->isTsArea())->toBeTrue()
        ->and($tsArea->canManage())->toBeFalse()
        ->and($tsArea->canViewReports())->toBeFalse()
        ->and($tsArea->canManageUsers())->toBeFalse()
        ->and($tsArea->canApprove())->toBeFalse()
        ->and($tsArea->canViewActivityLogs())->toBeFalse();

    // 2. Both are restricted from Rekap Perangkat and Log Aktivitas
    $this->actingAs($tsRep)->get('/pelanggan/rekap-perangkat')->assertForbidden();
    $this->actingAs($tsArea)->get('/pelanggan/rekap-perangkat')->assertForbidden();
    $this->actingAs($tsRep)->get('/log-aktivitas')->assertForbidden();
    $this->actingAs($tsArea)->get('/log-aktivitas')->assertForbidden();
    $this->actingAs($tsRep)->get('/work-orders/rekap-kegiatan')->assertForbidden();
    $this->actingAs($tsArea)->get('/work-orders/rekap-kegiatan')->assertForbidden();

    // 3. Both are listed in technician assignment dropdowns
    $this->actingAs($spv)
        ->get('/work-orders')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('technicians', fn ($techs) => collect($techs)->contains('name', 'Faisal TSR') && collect($techs)->contains('name', 'Doni TSA'))
        );

    // 4. SPV can schedule work order with TSR as lead and TSA in team
    $customer = Customer::create([
        'nama_pelanggan' => 'PT Testing TS Roles',
        'tipe_pelanggan' => CustomerType::Broadband,
        'lastmile' => 'FO',
        'status' => 'Pending Instalasi',
    ]);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-TS-001',
        'customer_id' => $customer->id,
        'status' => WorkOrderStatus::PendingSchedule,
    ]);

    $this->actingAs($spv)->post("/work-orders/{$wo->id}/schedule", [
        'scheduled_at' => now()->addDay()->format('Y-m-d 10:00'),
        'assigned_technician_id' => $tsRep->id,
        'team_technician_ids' => [$tsArea->id],
        'notes' => 'Tugas tim TSR dan TSA',
    ])->assertRedirect();

    $wo->refresh();
    expect($wo->assigned_technician_id)->toBe($tsRep->id)
        ->and($wo->team_technicians)->toHaveCount(1)
        ->and($wo->status)->toBe(WorkOrderStatus::Scheduled);

    // 5. TSR can view their assigned task in My Tasks and execute it
    $this->actingAs($tsRep)
        ->get('/work-orders?my_tasks=1')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('workOrders.data', 1)
        );
});

test('spv can create users with technical support representative and area roles', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);

    $this->actingAs($spv)->post('/pengguna', [
        'name' => 'Agus TSR',
        'email' => 'agus.tsr@nusra.test',
        'phone' => '087711223344',
        'role' => Role::TsRepresentative->value,
        'password' => 'password123',
    ])->assertRedirect();

    $this->actingAs($spv)->post('/pengguna', [
        'name' => 'Bambang TSA',
        'email' => 'bambang.tsa@nusra.test',
        'phone' => '087711223355',
        'role' => Role::TsArea->value,
        'password' => 'password123',
    ])->assertRedirect();

    $this->assertDatabaseHas('users', [
        'email' => 'agus.tsr@nusra.test',
        'role' => Role::TsRepresentative->value,
    ]);

    $this->assertDatabaseHas('users', [
        'email' => 'bambang.tsa@nusra.test',
        'role' => Role::TsArea->value,
    ]);
});
