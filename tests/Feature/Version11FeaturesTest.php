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

test('technician can postpone an in-progress work order to tomorrow and spv can acknowledge it', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);
    $technician = User::factory()->create(['role' => Role::Teknisi]);
    $otherTech = User::factory()->create(['role' => Role::Teknisi]);

    $customer = Customer::create([
        'nama_pelanggan' => 'PT Pelanggan Lanjut Besok',
        'tipe_pelanggan' => CustomerType::Busol,
        'lastmile' => 'FO',
        'status' => 'Pending Instalasi',
    ]);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-CONT-001',
        'customer_id' => $customer->id,
        'assigned_technician_id' => $technician->id,
        'status' => WorkOrderStatus::InProgress,
        'started_at' => now()->subHours(2),
    ]);

    // 1. Unassigned technician cannot postpone
    $this->actingAs($otherTech)->post("/work-orders/{$wo->id}/postpone", [
        'reason' => 'Cuaca hujan deras di lokasi',
        'continuation_scheduled_at' => now()->addDay()->format('Y-m-d 09:00'),
    ])->assertForbidden();

    // 2. Assigned technician can postpone
    $tomorrow = now()->addDay()->format('Y-m-d 09:00');
    $this->actingAs($technician)->post("/work-orders/{$wo->id}/postpone", [
        'reason' => 'Hujan badai tidak memungkinkan naik tiang fiber',
        'continuation_scheduled_at' => $tomorrow,
        'notes' => 'Telah dipasang FO drop cable 50m',
    ])->assertRedirect();

    $wo->refresh();
    expect($wo->status)->toBe(WorkOrderStatus::PendingContinuation)
        ->and($wo->continuation_reason)->toBe('Hujan badai tidak memungkinkan naik tiang fiber')
        ->and($wo->continuation_scheduled_at)->not->toBeNull()
        ->and($wo->continuation_acknowledged_by)->toBeNull();

    // 3. Technician cannot acknowledge (only SPV / Manager)
    $this->actingAs($technician)->post("/work-orders/{$wo->id}/acknowledge-continuation", [
        'notes' => 'Saya tahu',
    ])->assertForbidden();

    // 4. SPV acknowledges continuation
    $this->actingAs($spv)->post("/work-orders/{$wo->id}/acknowledge-continuation", [
        'notes' => 'Diizinkan, utamakan keselamatan kerja.',
    ])->assertRedirect();

    $wo->refresh();
    expect($wo->continuation_acknowledged_by)->toBe($spv->id)
        ->and($wo->continuation_acknowledged_at)->not->toBeNull();

    // 5. Technician resumes work next day
    $this->actingAs($technician)->post("/work-orders/{$wo->id}/resume")->assertRedirect();

    $wo->refresh();
    expect($wo->status)->toBe(WorkOrderStatus::InProgress);
});

test('dashboard provides comprehensive operational, customer, device, and inventory data', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);

    $response = $this->actingAs($spv)->get('/dashboard');

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->has('stats')
            ->has('woStats')
            ->has('recentWorkOrders')
            ->has('customerOverview')
            ->has('deviceOverview')
            ->has('actionAlerts')
            ->has('recentActivities')
            ->has('recentIncoming')
            ->has('recentOutgoing')
            ->has('lowStock')
        );
});

test('technician must process outgoing warehouse items before submitting installation report', function () {
    $technician = User::factory()->create(['role' => Role::Teknisi]);
    $customer = Customer::create([
        'nama_pelanggan' => 'PT Cek Barang Keluar',
        'tipe_pelanggan' => CustomerType::Busol,
        'lastmile' => 'FO',
        'status' => 'Pending Instalasi',
    ]);

    $item = Item::factory()->create(['name' => 'Mikrotik RB750Gr3']);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-OUT-001',
        'customer_id' => $customer->id,
        'assigned_technician_id' => $technician->id,
        'status' => WorkOrderStatus::InProgress,
        'started_at' => now(),
    ]);

    // 1. Without outgoing stock transaction, report submission is rejected
    expect($wo->hasOutgoingStock())->toBeFalse();

    $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'technical_summary' => 'Instalasi selesai tapi belum ambil barang',
        'materials' => [
            ['item_id' => $item->id, 'item_name' => $item->name, 'quantity' => 1],
        ],
    ])->assertRedirect()->assertSessionHas('toast', fn ($toast) => $toast['type'] === 'warning');

    $wo->refresh();
    expect($wo->status)->toBe(WorkOrderStatus::InProgress);

    // 2. Create outgoing transaction for this work order
    $admin = User::factory()->create(['role' => Role::Admin]);
    \App\Models\StockTransaction::create([
        'direction' => \App\Enums\TransactionDirection::Out,
        'activity' => 'Instalasi',
        'customer_id' => $customer->id,
        'work_order_id' => $wo->id,
        'transaction_date' => now()->toDateString(),
        'reference' => 'OUT-TEST-001',
        'user_id' => $admin->id,
        'status' => 'approved',
    ]);

    $wo->refresh();
    expect($wo->hasOutgoingStock())->toBeTrue();

    // 3. Now technician can submit installation report
    $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'technical_summary' => 'Instalasi berhasil diselesaikan dengan baik',
        'attachments' => ['data:image/png;base64,iVBORw0KGgo='],
        'materials' => [
            ['item_id' => $item->id, 'item_name' => $item->name, 'quantity' => 1],
        ],
    ])->assertRedirect()->assertSessionHas('toast', fn ($toast) => $toast['type'] === 'success');

    $wo->refresh();
    expect($wo->status)->toBe(WorkOrderStatus::WaitingVerification);
});

test('installation verification creates serialized active devices without duplicate dummy devices', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);
    $technician = User::factory()->create(['role' => Role::Teknisi]);

    $customer = Customer::create([
        'nama_pelanggan' => 'PT Pelanggan Single Perangkat Test',
        'tipe_pelanggan' => CustomerType::Busol,
        'lastmile' => 'FO',
        'status' => 'Pending Instalasi',
    ]);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-DEDUP-001',
        'customer_id' => $customer->id,
        'assigned_technician_id' => $technician->id,
        'status' => WorkOrderStatus::InProgress,
        'started_at' => now(),
    ]);

    $routerItem = Item::create([
        'sku' => 'RT-MIK-RB750',
        'name' => 'Router Mikrotik RB750',
        'type' => 'serial',
        'unit' => 'Unit',
    ]);

    $onuItem = Item::create([
        'sku' => 'ONT-ZTE-F609',
        'name' => 'ONU/ONT ZTE F609',
        'type' => 'serial',
        'unit' => 'Unit',
    ]);

    // Outgoing stock transaction
    \App\Models\StockTransaction::create([
        'direction' => TransactionDirection::Out,
        'activity' => 'Instalasi',
        'customer_id' => $customer->id,
        'work_order_id' => $wo->id,
        'transaction_date' => now()->toDateString(),
        'reference' => 'OUT-DEDUP-001',
        'user_id' => $spv->id,
        'status' => 'approved',
    ]);

    // Technician submits report with materials having serial numbers and network_details filled
    $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'technical_summary' => 'Instalasi FO selesai dengan ONT dan Router',
        'attachments' => ['data:image/png;base64,iVBORw0KGgo='],
        'materials' => [
            [
                'item_id' => $onuItem->id,
                'item_name' => 'ONU/ONT ZTE F609',
                'quantity' => 1,
                'serial_numbers' => ['F609-A04'],
            ],
            [
                'item_id' => $routerItem->id,
                'item_name' => 'Router Mikrotik RB750',
                'quantity' => 1,
                'serial_numbers' => ['RB750-005'],
            ],
        ],
        'network_details' => [
            'onu_ont' => 'ONU/ONT ZTE F609',
            'jenis_router' => 'Router Mikrotik RB750',
            'odp' => 'ODP-DPS-01',
            'pon_port' => 'PON-1',
        ],
    ])->assertRedirect();

    $wo->refresh();
    expect($wo->status)->toBe(WorkOrderStatus::WaitingVerification);

    // SPV verifies and approves the report
    $this->actingAs($spv)->post("/work-orders/{$wo->id}/verify", [
        'approved' => true,
        'notes' => 'OK, disetujui',
    ])->assertRedirect();

    $customer->refresh();
    $activeDevices = $customer->activeDevices;

    // Must only have exactly 2 active devices (the real serialized devices), not 4!
    expect($activeDevices)->toHaveCount(2)
        ->and($activeDevices->pluck('serial_number')->all())->toContain('F609-A04', 'RB750-005')
        ->and($activeDevices->whereNull('serial_number'))->toHaveCount(0)
        ->and($activeDevices->where('serial_number', '-'))->toHaveCount(0);
});

test('customer can be requested for dismantle creating a dismantle work order', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $customer = Customer::create([
        'nama_pelanggan' => 'PT Pelanggan Berhenti',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::Aktif,
        'alamat' => 'Jl. Bypass Ngurah Rai No. 10',
    ]);

    $response = $this->actingAs($admin)->post("/pelanggan/{$customer->id}/dismantle", [
        'notes' => 'Pelanggan menutup kantor, cabut perangkat.',
    ]);

    $response->assertRedirect();
    $customer->refresh();

    expect($customer->status)->toBe(\App\Enums\CustomerStatus::PendingDismantle);

    $wo = WorkOrder::query()->where('customer_id', $customer->id)->first();
    expect($wo)->not->toBeNull()
        ->and($wo->type)->toBe(\App\Enums\WorkOrderType::Dismantle)
        ->and($wo->is_dismantle)->toBeTrue()
        ->and($wo->status)->toBe(WorkOrderStatus::PendingSchedule);
});

test('work order dismantle requires incoming stock before technician report', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $technician = User::factory()->create(['role' => Role::Teknisi]);
    $spv = User::factory()->create(['role' => Role::Spv]);

    $customer = Customer::create([
        'nama_pelanggan' => 'Cafe Bali Mandiri',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::Aktif,
        'alamat' => 'Jl. Sunset Road No. 88',
    ]);

    $item = Item::create([
        'name' => 'Router Mikrotik RB750Gr3',
        'sku' => 'RT-RB750GR3',
        'type' => 'serial',
        'unit' => 'unit',
    ]);

    $serial = \App\Models\SerialNumber::create([
        'item_id' => $item->id,
        'serial_number' => 'RB750-DISM-01',
        'status' => 'issued',
        'customer_id' => $customer->id,
    ]);

    \App\Models\CustomerDevice::create([
        'customer_id' => $customer->id,
        'category' => 'aktif',
        'jenis_perangkat' => 'Router',
        'tipe_model' => 'RB750Gr3',
        'serial_number' => 'RB750-DISM-01',
        'jumlah' => 1,
        'satuan' => 'Unit',
        'status' => 'Terpasang',
        'tahun_pasang' => 2026,
    ]);

    // Request dismantle
    $this->actingAs($admin)->post("/pelanggan/{$customer->id}/dismantle", [
        'notes' => 'Tarik router.',
    ]);

    $wo = WorkOrder::query()->where('customer_id', $customer->id)->first();
    expect($wo)->not->toBeNull();

    // Schedule WO
    $this->actingAs($spv)->post("/work-orders/{$wo->id}/schedule", [
        'assigned_technician_id' => $technician->id,
        'scheduled_at' => now()->addHour()->toDateTimeString(),
        'notes' => 'Jadwal penarikan dismantle',
    ]);

    // Start work
    $this->actingAs($technician)->post("/work-orders/{$wo->id}/start");
    $wo->refresh();
    expect($wo->status)->toBe(WorkOrderStatus::InProgress);

    // Technician tries to report without incoming stock -> blocked with warning toast
    $responseNoStock = $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'technical_summary' => 'Perangkat sudah dicabut.',
        'materials' => [
            [
                'item_id' => $item->id,
                'item_name' => $item->name,
                'quantity' => 1,
                'serial_numbers' => ['RB750-DISM-01'],
            ],
        ],
    ]);

    $responseNoStock->assertRedirect();
    $responseNoStock->assertSessionHas('toast.type', 'warning');

    // Create incoming stock transaction for dismantle linked to WO
    $incomingTx = StockTransaction::create([
        'direction' => TransactionDirection::In,
        'activity' => TransactionActivity::Dismantle,
        'customer_id' => $customer->id,
        'work_order_id' => $wo->id,
        'transaction_date' => now()->toDateString(),
        'reference' => 'IN-DISM-001',
        'user_id' => $technician->id,
        'status' => 'approved',
    ]);

    StockTransactionItem::create([
        'stock_transaction_id' => $incomingTx->id,
        'item_id' => $item->id,
        'quantity' => 1,
    ]);

    $wo->refresh();
    expect($wo->hasIncomingStock())->toBeTrue();

    // Technician submits report again -> successful
    $responseWithStock = $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'technical_summary' => 'Dismantle selesai, router telah diserahkan ke gudang.',
        'attachments' => ['data:image/png;base64,iVBORw0KGgo='],
        'materials' => [
            [
                'item_id' => $item->id,
                'item_name' => $item->name,
                'quantity' => 1,
                'serial_numbers' => ['RB750-DISM-01'],
            ],
        ],
    ]);

    $responseWithStock->assertRedirect();
    $wo->refresh();
    expect($wo->status)->toBe(WorkOrderStatus::WaitingVerification);

    // SPV approves the dismantle report
    $this->actingAs($spv)->post("/work-orders/{$wo->id}/verify", [
        'approved' => true,
        'notes' => 'Dismantle selesai dan diverifikasi.',
    ])->assertRedirect();

    $wo->refresh();
    $customer->refresh();
    $serial->refresh();

    expect($wo->status)->toBe(WorkOrderStatus::Completed)
        ->and($customer->status)->toBe(\App\Enums\CustomerStatus::NonAktif)
        ->and($serial->status)->toBe(\App\Enums\SerialStatus::Available)
        ->and($serial->customer_id)->toBeNull();

    $device = \App\Models\CustomerDevice::where('customer_id', $customer->id)->first();
    expect($device->status)->toBe('Dismantle');
});

test('work order index supports filtering by type', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $c1 = Customer::create([
        'nama_pelanggan' => 'Cust Instalasi',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::PendingInstalasi,
    ]);
    $c2 = Customer::create([
        'nama_pelanggan' => 'Cust Dismantle',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::PendingDismantle,
    ]);

    WorkOrder::create([
        'wo_number' => 'WO-TEST-INSTALASI',
        'customer_id' => $c1->id,
        'type' => \App\Enums\WorkOrderType::Instalasi,
        'status' => WorkOrderStatus::PendingSchedule,
    ]);

    WorkOrder::create([
        'wo_number' => 'WO-TEST-DISMANTLE',
        'customer_id' => $c2->id,
        'type' => \App\Enums\WorkOrderType::Dismantle,
        'status' => WorkOrderStatus::PendingSchedule,
    ]);

    $responseInstalasi = $this->actingAs($admin)->get('/work-orders?type=instalasi');
    $responseInstalasi->assertOk();
    $dataInstalasi = $responseInstalasi->inertiaProps('workOrders')['data'];
    expect(collect($dataInstalasi)->pluck('wo_number'))->toContain('WO-TEST-INSTALASI')
        ->and(collect($dataInstalasi)->pluck('wo_number'))->not->toContain('WO-TEST-DISMANTLE');

    $responseDismantle = $this->actingAs($admin)->get('/work-orders?type=dismantle');
    $responseDismantle->assertOk();
    $dataDismantle = $responseDismantle->inertiaProps('workOrders')['data'];
    expect(collect($dataDismantle)->pluck('wo_number'))->toContain('WO-TEST-DISMANTLE')
        ->and(collect($dataDismantle)->pluck('wo_number'))->not->toContain('WO-TEST-INSTALASI');
});

test('notification service and endpoint provides latest system activities to all user roles', function () {
    $teknisi = User::factory()->create(['role' => Role::Teknisi]);
    $spv = User::factory()->create(['role' => Role::Spv]);

    // Create an activity log
    \App\Support\ActivityLogger::log(
        'SCHEDULE',
        'work_order',
        'Penugasan teknisi untuk WO baru',
        null,
        'WO-202611-NOTIF',
        null,
        $spv,
    );

    // Teknisi can access notification endpoint
    $resTeknisi = $this->actingAs($teknisi)->getJson('/notifikasi');
    $resTeknisi->assertOk();
    $data = $resTeknisi->json();
    expect($data)->toHaveKey('activities')
        ->and($data['activities'])->not->toBeEmpty()
        ->and($data['activities'][0]['subject_ref'])->toBe('WO-202611-NOTIF');

    // Teknisi marks as read
    $markRes = $this->actingAs($teknisi)->postJson('/notifikasi/mark-read');
    $markRes->assertOk();
    $teknisi->refresh();
    expect($teknisi->last_read_notification_at)->not->toBeNull();
});

test('dashboard displays technician work order schedules per technician', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);
    $tech1 = User::factory()->create(['name' => 'Teknisi Alpha', 'role' => Role::Teknisi]);

    $cust = Customer::create([
        'nama_pelanggan' => 'PT Pelanggan Jadwal Test',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::Aktif,
        'alamat' => 'Jl. Bypass Ngurah Rai No. 10',
    ]);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-SCHEDULE-TEST',
        'customer_id' => $cust->id,
        'assigned_technician_id' => $tech1->id,
        'scheduled_at' => now()->addDay(),
        'status' => WorkOrderStatus::Scheduled,
        'type' => \App\Enums\WorkOrderType::Instalasi,
    ]);

    // SPV views dashboard
    $resSpv = $this->actingAs($spv)->get('/dashboard');
    $resSpv->assertOk();
    $techSchedules = $resSpv->inertiaProps('technicianSchedules');
    expect($techSchedules)->not->toBeEmpty();
    $tech1Entry = collect($techSchedules)->firstWhere('id', $tech1->id);
    expect($tech1Entry)->not->toBeNull()
        ->and($tech1Entry['active_schedules_count'])->toBeGreaterThanOrEqual(1);

    // Technician views dashboard
    $resTech = $this->actingAs($tech1)->get('/dashboard');
    $resTech->assertOk();
    $mySchedules = $resTech->inertiaProps('mySchedules');
    expect($mySchedules)->not->toBeEmpty()
        ->and(collect($mySchedules)->pluck('wo_number'))->toContain('WO-SCHEDULE-TEST');
});

test('dismantle completion report auto fills bts, odp, and pon from customer data', function () {
    $technician = User::factory()->create(['role' => Role::Teknisi]);
    $spv = User::factory()->create(['role' => Role::Spv]);

    $bts = \App\Models\BtsBsc::create([
        'nama' => 'BTS Mataram Central',
        'alamat' => 'Mataram',
        'status' => \App\Enums\BtsStatus::Aktif,
    ]);

    $customer = Customer::create([
        'nama_pelanggan' => 'PT Auto Dismantle Test',
        'tipe_pelanggan' => CustomerType::Broadband,
        'lastmile' => 'FO',
        'status' => \App\Enums\CustomerStatus::PendingDismantle,
        'bts_bsc_id' => $bts->id,
        'odp' => 'ODP-MTR-01',
        'pon_port' => 'PON-PORT-4',
        'jenis_router' => 'Mikrotik RB750',
        'onu_ont' => 'ZTE F609',
    ]);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-DISMANTLE-AUTONET',
        'customer_id' => $customer->id,
        'assigned_technician_id' => $technician->id,
        'status' => WorkOrderStatus::InProgress,
        'started_at' => now(),
        'type' => \App\Enums\WorkOrderType::Dismantle,
    ]);

    $item = \App\Models\Item::create([
        'sku' => 'ONT-ZTE-DISMANTLE',
        'name' => 'ONT ZTE F609',
        'type' => \App\Enums\ItemType::Serial,
        'unit' => 'Unit',
    ]);

    // Incoming stock transaction for dismantle SOP
    \App\Models\StockTransaction::create([
        'direction' => \App\Enums\TransactionDirection::In,
        'activity' => 'Dismantle',
        'customer_id' => $customer->id,
        'work_order_id' => $wo->id,
        'transaction_date' => now()->toDateString(),
        'reference' => 'IN-DISMANTLE-TEST',
        'user_id' => $technician->id,
        'status' => 'approved',
    ]);

    // Technician submits report without manually supplying bts, odp, pon
    $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'actual_finished_at' => now()->toDateTimeString(),
        'technical_summary' => 'Dismantle selesai, perangkat ditarik ke gudang',
        'attachments' => ['data:image/png;base64,iVBORw0KGgo='],
        'materials' => [
            [
                'item_id' => $item->id,
                'item_name' => 'ONT ZTE F609',
                'quantity' => 1,
            ],
        ],
        // network_details intentionally empty or minimal
        'network_details' => [],
    ])->assertRedirect();

    $report = $wo->fresh()->latestInstallationReport;
    expect($report)->not->toBeNull()
        ->and($report->network_details)->toHaveKey('bts_bsc_id', $bts->id)
        ->and($report->network_details)->toHaveKey('odp', 'ODP-MTR-01')
        ->and($report->network_details)->toHaveKey('pon_port', 'PON-PORT-4')
        ->and($report->network_details)->toHaveKey('jenis_router', 'Mikrotik RB750')
        ->and($report->network_details)->toHaveKey('onu_ont', 'ZTE F609');
});

test('pelanggan page renders properly and excludes dismantled customers', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $activeCustomer = Customer::create([
        'nama_pelanggan' => 'Pelanggan Aktif',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::Aktif,
    ]);
    $dismantledCustomer = Customer::create([
        'nama_pelanggan' => 'Pelanggan Dismantle',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::NonAktif,
    ]);
    $dismantledCustomer->delete();

    $response = $this->actingAs($admin)->get('/pelanggan');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('customers/Index')
        ->has('customers', 1)
        ->where('customers.0.nama_pelanggan', 'Pelanggan Aktif')
        ->has('options.statuses')
        ->has('options.types')
    );
});

test('customer is automatically soft-deleted from customer data when dismantle is verified and approved', function () {
    $spv = User::factory()->create(['role' => Role::Spv]);
    $technician = User::factory()->create(['role' => Role::Teknisi]);

    $customer = Customer::create([
        'nama_pelanggan' => 'Pelanggan Berhenti Langganan',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::PendingDismantle,
    ]);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-DISMANTLE-VERIFY-DEL',
        'customer_id' => $customer->id,
        'assigned_technician_id' => $technician->id,
        'status' => WorkOrderStatus::WaitingVerification,
        'type' => \App\Enums\WorkOrderType::Dismantle,
    ]);

    // SPV approves the dismantle report
    $this->actingAs($spv)->post("/work-orders/{$wo->id}/verify", [
        'approved' => true,
        'notes' => 'Disetujui dan perangkat telah masuk gudang',
    ])->assertRedirect();

    // Work order is completed
    expect($wo->fresh()->status)->toBe(WorkOrderStatus::Completed);

    // Customer is soft-deleted from active customers list
    expect(Customer::find($customer->id))->toBeNull()
        ->and(Customer::withTrashed()->find($customer->id))->not->toBeNull()
        ->and(Customer::withTrashed()->find($customer->id)->status)->toBe(\App\Enums\CustomerStatus::NonAktif);

    // Work order relationship with trashed customer remains intact
    expect($wo->fresh()->customer)->not->toBeNull()
        ->and($wo->fresh()->customer->nama_pelanggan)->toBe('Pelanggan Berhenti Langganan');
});

test('prevent duplicate work order creation for the same customer and type', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $customer = Customer::create([
        'nama_pelanggan' => 'Pelanggan Duplikasi Test',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::PendingInstalasi,
    ]);

    // 1. Create first work order
    $firstResponse = $this->actingAs($admin)->post('/work-orders', [
        'customer_id' => $customer->id,
        'type' => 'INSTALASI',
        'notes' => 'WO Pertama',
    ]);
    $firstResponse->assertRedirect();

    $activeWosCount = WorkOrder::where('customer_id', $customer->id)->where('type', \App\Enums\WorkOrderType::Instalasi)->count();
    expect($activeWosCount)->toBe(1);

    // 2. Attempt to create second work order of same type for the same customer
    $secondResponse = $this->actingAs($admin)->post('/work-orders', [
        'customer_id' => $customer->id,
        'type' => 'INSTALASI',
        'notes' => 'WO Kedua Duplikat',
    ]);
    $secondResponse->assertRedirect();
    $secondResponse->assertSessionHas('toast');

    // Count must remain 1
    $finalCount = WorkOrder::where('customer_id', $customer->id)->where('type', \App\Enums\WorkOrderType::Instalasi)->count();
    expect($finalCount)->toBe(1);
});

test('technician must start execution (Mulai Eksekusi) before reporting completion or dismantle', function () {
    $technician = User::factory()->create(['role' => Role::Teknisi]);
    $customer = Customer::create([
        'nama_pelanggan' => 'Pelanggan Execution Test',
        'tipe_pelanggan' => CustomerType::Broadband,
        'status' => \App\Enums\CustomerStatus::PendingInstalasi,
    ]);

    $item = Item::create([
        'sku' => 'MAT-UTP-CAT6',
        'name' => 'Kabel UTP Cat6',
        'type' => \App\Enums\ItemType::NonSerial,
        'unit' => 'Meter',
    ]);

    $wo = WorkOrder::create([
        'wo_number' => 'WO-EXEC-TEST-001',
        'customer_id' => $customer->id,
        'assigned_technician_id' => $technician->id,
        'status' => WorkOrderStatus::Scheduled,
        'type' => \App\Enums\WorkOrderType::Instalasi,
    ]);

    // Stock transaction for instalasi SOP
    \App\Models\StockTransaction::create([
        'direction' => \App\Enums\TransactionDirection::Out,
        'activity' => 'Instalasi',
        'customer_id' => $customer->id,
        'work_order_id' => $wo->id,
        'transaction_date' => now()->toDateString(),
        'reference' => 'OUT-EXEC-TEST',
        'user_id' => $technician->id,
        'status' => 'approved',
    ]);

    // 1. Trying to submit report while status is still SCHEDULED must fail
    $failResponse = $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'actual_finished_at' => now()->toDateTimeString(),
        'technical_summary' => 'Instalasi selesai sebelum mulai eksekusi',
        'materials' => [
            [
                'item_id' => $item->id,
                'item_name' => 'Kabel UTP Cat6',
                'quantity' => 10,
            ],
        ],
    ]);
    $failResponse->assertRedirect();
    $failResponse->assertSessionHas('toast.type', 'warning');
    expect($wo->fresh()->status)->toBe(WorkOrderStatus::Scheduled);

    // 2. Technician clicks "Mulai Eksekusi" (POST /work-orders/{wo}/start)
    $this->actingAs($technician)->post("/work-orders/{$wo->id}/start")->assertRedirect();
    expect($wo->fresh()->status)->toBe(WorkOrderStatus::InProgress)
        ->and($wo->fresh()->started_at)->not->toBeNull();

    // 3. Submitting report without photo documentation (attachments) must fail validation
    $noPhotoResponse = $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'actual_finished_at' => now()->toDateTimeString(),
        'technical_summary' => 'Instalasi sukses setelah mulai eksekusi',
        'materials' => [
            [
                'item_id' => $item->id,
                'item_name' => 'Kabel UTP Cat6',
                'quantity' => 10,
            ],
        ],
    ]);
    $noPhotoResponse->assertSessionHasErrors(['attachments']);
    expect($wo->fresh()->status)->toBe(WorkOrderStatus::InProgress);

    // 4. Now technician submits the completion report WITH photo documentation
    $successResponse = $this->actingAs($technician)->post("/work-orders/{$wo->id}/report", [
        'actual_finished_at' => now()->toDateTimeString(),
        'technical_summary' => 'Instalasi sukses setelah mulai eksekusi',
        'attachments' => ['data:image/png;base64,iVBORw0KGgo='],
        'materials' => [
            [
                'item_id' => $item->id,
                'item_name' => 'Kabel UTP Cat6',
                'quantity' => 10,
            ],
        ],
    ]);
    $successResponse->assertRedirect();
    $successResponse->assertSessionHas('toast.type', 'success');
    expect($wo->fresh()->status)->toBe(WorkOrderStatus::WaitingVerification);
});
