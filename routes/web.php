<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\FiberOpticController;
use App\Http\Controllers\FiberOpticPublicMapController;
use App\Http\Controllers\Inventory\BtsBscController;
use App\Http\Controllers\Inventory\CustomerController;
use App\Http\Controllers\Inventory\CustomerDeviceController;
use App\Http\Controllers\Inventory\IncomingTransactionController;
use App\Http\Controllers\Inventory\ItemController;
use App\Http\Controllers\Inventory\OutgoingTransactionController;
use App\Http\Controllers\Inventory\ReportController;
use App\Http\Controllers\Inventory\TransactionApprovalController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Controllers\WorkOrders\CustomerVisitController;
use App\Http\Controllers\WorkOrders\InfraPreventiveController;
use App\Http\Controllers\WorkOrders\MaintenanceActivityController;
use App\Http\Controllers\WorkOrders\RegularActivityController;
use App\Http\Controllers\WorkOrders\TechnicianActivityController;
use Illuminate\Support\Facades\Route;

Route::get('/', function (\Illuminate\Http\Request $request) {
    if ($request->getPort() === 8082 || $request->header('X-Public-Fo-Map') === '1') {
        return app(FiberOpticPublicMapController::class)->index($request);
    }

    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

// Public View-Only Fiber Optic Map & Mapping Calon Pelanggan (khusus akses publik / port 8082)
Route::get('fo-map', [FiberOpticPublicMapController::class, 'index'])
    ->name('fiber-optic.public-map');
Route::get('fo-map/route-estimate', [FiberOpticPublicMapController::class, 'routeEstimate'])
    ->middleware('throttle:120,1')
    ->name('fiber-optic.public-map.route-estimate');
Route::post('fo-map/prospects', [FiberOpticPublicMapController::class, 'storeProspect'])
    ->middleware('throttle:30,1')
    ->name('fiber-optic.public-map.store-prospect');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Barang masuk
    Route::get('barang-masuk', [IncomingTransactionController::class, 'index'])
        ->name('inventory.incoming');
    Route::post('barang-masuk', [IncomingTransactionController::class, 'store'])
        ->name('inventory.incoming.store');
    Route::put('barang-masuk/{transaction}', [IncomingTransactionController::class, 'update'])
        ->name('inventory.incoming.update');
    Route::delete('barang-masuk/{transaction}', [IncomingTransactionController::class, 'destroy'])
        ->name('inventory.incoming.destroy');

    // Barang keluar
    Route::get('barang-keluar', [OutgoingTransactionController::class, 'index'])
        ->name('inventory.outgoing');
    Route::post('barang-keluar', [OutgoingTransactionController::class, 'store'])
        ->name('inventory.outgoing.store');
    Route::put('barang-keluar/{transaction}', [OutgoingTransactionController::class, 'update'])
        ->name('inventory.outgoing.update');
    Route::delete('barang-keluar/{transaction}', [OutgoingTransactionController::class, 'destroy'])
        ->name('inventory.outgoing.destroy');

    // Approval Hub (Manager, SPV, & Coordinator TS untuk validasi kegiatan / WO)
    Route::get('persetujuan', [TransactionApprovalController::class, 'index'])
        ->middleware('can:access-approval-hub')
        ->name('inventory.approvals');
    Route::post('transaksi/{transaction}/setujui', [TransactionApprovalController::class, 'approve'])
        ->middleware('can:approve-transactions')
        ->name('inventory.transactions.approve');
    Route::post('transaksi/{transaction}/tolak', [TransactionApprovalController::class, 'reject'])
        ->middleware('can:approve-transactions')
        ->name('inventory.transactions.reject');

    // Stock / master barang
    Route::get('gudang', fn () => redirect()->route('inventory.stock'))->name('inventory.gudang');
    Route::get('stok', [ItemController::class, 'index'])->name('inventory.stock');
    Route::post('stok', [ItemController::class, 'store'])->name('inventory.stock.store');
    Route::put('stok/{item}', [ItemController::class, 'update'])->name('inventory.stock.update');
    Route::delete('stok/{item}', [ItemController::class, 'destroy'])->name('inventory.stock.destroy');

    // Laporan (Teknisi tidak memiliki akses)
    Route::get('laporan', [ReportController::class, 'index'])
        ->middleware('can:view-reports')
        ->name('inventory.reports');
    Route::get('laporan/export', [ReportController::class, 'export'])
        ->middleware('can:view-reports')
        ->name('inventory.reports.export');

    // Rekap Tahunan Perangkat Pelanggan (Aktif & Pasif - Dikecualikan untuk Teknisi)
    Route::middleware('can:view-device-recap')->group(function () {
        Route::get('pelanggan/rekap-perangkat', [CustomerDeviceController::class, 'rekap'])->name('customers.devices.rekap');
        Route::get('pelanggan/rekap-perangkat/export', [CustomerDeviceController::class, 'export'])->name('customers.devices.export');
    });
    Route::post('pelanggan/{customer}/perangkat', [CustomerDeviceController::class, 'store'])->name('customers.devices.store');
    Route::put('pelanggan/{customer}/perangkat/{device}', [CustomerDeviceController::class, 'update'])->name('customers.devices.update');
    Route::delete('pelanggan/{customer}/perangkat/{device}', [CustomerDeviceController::class, 'destroy'])->name('customers.devices.destroy');

    // Data master
    Route::post('pelanggan/{customer}/dismantle', [CustomerController::class, 'requestDismantle'])->name('customers.dismantle');
    Route::resource('pelanggan', CustomerController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['pelanggan' => 'customer'])
        ->names('customers');

    // Work Orders (Alur Instalasi Pelanggan Baru & Lapangan)
    Route::get('work-orders', [WorkOrderController::class, 'index'])->name('work-orders.index');
    Route::get('work-orders/reguler-activity', [RegularActivityController::class, 'index'])->name('work-orders.reguler-activity');
    Route::post('work-orders/customer-visits/{schedule}/schedule', [CustomerVisitController::class, 'schedule'])->name('work-orders.customer-visits.schedule');
    Route::post('work-orders/customer-visits/{schedule}/start', [CustomerVisitController::class, 'start'])->name('work-orders.customer-visits.start');
    Route::post('work-orders/customer-visits/{schedule}/complete', [CustomerVisitController::class, 'complete'])->name('work-orders.customer-visits.complete');
    Route::post('work-orders/customer-visits/{schedule}/validate', [CustomerVisitController::class, 'validateReport'])->name('work-orders.customer-visits.validate');
    Route::get('work-orders/customer-visits/{schedule}/docx', [CustomerVisitController::class, 'downloadDocx'])->name('work-orders.customer-visits.docx');
    Route::post('work-orders/infra-preventive/{schedule}/schedule', [InfraPreventiveController::class, 'schedule'])->name('work-orders.infra-preventive.schedule');
    Route::post('work-orders/infra-preventive/{schedule}/start', [InfraPreventiveController::class, 'start'])->name('work-orders.infra-preventive.start');
    Route::post('work-orders/infra-preventive/{schedule}/complete', [InfraPreventiveController::class, 'complete'])->name('work-orders.infra-preventive.complete');
    Route::post('work-orders/infra-preventive/{schedule}/validate', [InfraPreventiveController::class, 'validateReport'])->name('work-orders.infra-preventive.validate');
    Route::get('work-orders/infra-preventive/{schedule}/docx', [InfraPreventiveController::class, 'downloadDocx'])->name('work-orders.infra-preventive.docx');
    Route::post('work-orders/maintenance/schedule', [MaintenanceActivityController::class, 'schedule'])->name('work-orders.maintenance.schedule');
    Route::post('work-orders/maintenance/{maintenance}/start', [MaintenanceActivityController::class, 'start'])->name('work-orders.maintenance.start');
    Route::post('work-orders/maintenance/{maintenance}/complete', [MaintenanceActivityController::class, 'complete'])->name('work-orders.maintenance.complete');
    Route::post('work-orders/maintenance/{maintenance}/validate', [MaintenanceActivityController::class, 'validateReport'])->name('work-orders.maintenance.validate');
    Route::get('work-orders/maintenance/{maintenance}/docx', [MaintenanceActivityController::class, 'downloadDocx'])->name('work-orders.maintenance.docx');
    Route::post('work-orders', [WorkOrderController::class, 'store'])->name('work-orders.store');
    Route::post('work-orders/{workOrder}/schedule', [WorkOrderController::class, 'schedule'])->name('work-orders.schedule');
    Route::post('work-orders/{workOrder}/start', [WorkOrderController::class, 'start'])->name('work-orders.start');
    Route::post('work-orders/{workOrder}/postpone', [WorkOrderController::class, 'postpone'])->name('work-orders.postpone');
    Route::post('work-orders/{workOrder}/acknowledge-continuation', [WorkOrderController::class, 'acknowledgeContinuation'])->name('work-orders.acknowledge-continuation');
    Route::post('work-orders/{workOrder}/resume', [WorkOrderController::class, 'resume'])->name('work-orders.resume');
    Route::post('work-orders/{workOrder}/report', [WorkOrderController::class, 'report'])->name('work-orders.report');
    Route::get('work-orders/{workOrder}/docx', [WorkOrderController::class, 'downloadDocx'])->name('work-orders.docx');
    Route::post('work-orders/{workOrder}/verify', [WorkOrderController::class, 'verify'])->name('work-orders.verify');

    // Rekap Kegiatan Teknisi (Khusus Supervisor / SPV)
    Route::middleware('can:view-spv-recap')->group(function () {
        Route::get('work-orders/rekap-kegiatan', [TechnicianActivityController::class, 'index'])->name('work-orders.rekap-kegiatan');
        Route::get('work-orders/rekap-kegiatan/export', [TechnicianActivityController::class, 'export'])->name('work-orders.rekap-kegiatan.export');
    });

    // Log Aktivitas (Hanya SPV & Manager)
    Route::get('log-aktivitas', [ActivityLogController::class, 'index'])
        ->middleware('can:view-activity-logs')
        ->name('activity-logs.index');

    Route::post('bts-bsc/preventive/{schedule}/schedule', [BtsBscController::class, 'schedulePreventive'])
        ->name('bts.preventive.schedule');
    Route::post('bts-bsc/preventive/{schedule}/start', [BtsBscController::class, 'startPreventive'])
        ->name('bts.preventive.start');
    Route::post('bts-bsc/preventive/{schedule}/complete', [BtsBscController::class, 'completePreventive'])
        ->name('bts.preventive.complete');
    Route::post('bts-bsc/preventive/{schedule}/validate', [BtsBscController::class, 'validatePreventive'])
        ->name('bts.preventive.validate');
    Route::get('bts-bsc/preventive/{schedule}/docx', [BtsBscController::class, 'downloadPreventiveDocx'])
        ->name('bts.preventive.docx');

    Route::resource('bts-bsc', BtsBscController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['bts-bsc' => 'bts_bsc'])
        ->names('bts');

    // Infrastruktur Fiber Optik & Peta (KMZ Import / Export)
    Route::get('infrastruktur-fo', [FiberOpticController::class, 'index'])->name('fiber-optic.index');
    Route::post('infrastruktur-fo', [FiberOpticController::class, 'store'])->name('fiber-optic.store');
    Route::put('infrastruktur-fo/{fiberOptic}', [FiberOpticController::class, 'update'])->name('fiber-optic.update');
    Route::post('infrastruktur-fo/{fiberOptic}/nodes', [FiberOpticController::class, 'addNode'])->name('fiber-optic.add-node');
    Route::delete('infrastruktur-fo/{fiberOptic}', [FiberOpticController::class, 'destroy'])->name('fiber-optic.destroy');
    Route::get('infrastruktur-fo/export-kmz', [FiberOpticController::class, 'exportKmz'])->name('fiber-optic.export-kmz');
    Route::post('infrastruktur-fo/import-kmz', [FiberOpticController::class, 'importKmz'])->name('fiber-optic.import-kmz');

    // Notifikasi Aktivitas Sistem
    Route::get('notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifikasi/mark-read', [NotificationController::class, 'markAsRead'])->name('notifications.markRead');

    // Pengelolaan pengguna (khusus SPV)
    Route::middleware('can:manage-users')->group(function () {
        Route::resource('pengguna', UserController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['pengguna' => 'user'])
            ->names('users');
    });
});

require __DIR__.'/settings.php';
