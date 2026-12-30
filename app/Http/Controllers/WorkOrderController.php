<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Models\BtsBsc;
use App\Models\Customer;
use App\Models\Item;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use App\Support\ActivityDocxStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $type = $request->string('type')->toString();
        $status = $request->string('status')->toString();
        $technicianId = $request->integer('technician_id');
        $search = $request->string('q')->toString();
        $myTasksOnly = $request->boolean('my_tasks', $user->isTeknisi());

        $query = WorkOrder::query()
            ->with([
                'customer:id,nama_pelanggan,cid,tipe_pelanggan,lastmile,alamat,koordinat,kontak,status,bts_bsc_id,odp,pon_port,radio_station,ap_sektor,jenis_router,onu_ont',
                'assignedTechnician:id,name,email',
                'creator:id,name',
                'continuationAcknowledgedBy:id,name',
                'latestInstallationReport.submitter:id,name',
                'latestInstallationReport.verifier:id,name',
                'stockTransactions.items.item',
            ])
            ->when($type, fn ($q) => $q->where('type', strtoupper($type)))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($technicianId, fn ($q) => $q->forTechnician($technicianId))
            ->when($myTasksOnly && $user->isTeknisi(), fn ($q) => $q->forTechnician($user->id))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('wo_number', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('nama_pelanggan', 'like', "%{$search}%")->orWhere('cid', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('id');

        $workOrders = $query->paginate(30)->withQueryString();

        $statsBase = WorkOrder::query()->when($type, fn ($q) => $q->where('type', strtoupper($type)));

        $stats = [
            'total' => (clone $statsBase)->count(),
            'pending_schedule' => (clone $statsBase)->pendingSchedule()->count(),
            'scheduled' => (clone $statsBase)->scheduled()->count(),
            'in_progress' => (clone $statsBase)->inProgress()->count(),
            'pending_continuation' => (clone $statsBase)->pendingContinuation()->count(),
            'waiting_verification' => (clone $statsBase)->waitingVerification()->count(),
            'completed' => (clone $statsBase)->completed()->count(),
            'instalasi_count' => WorkOrder::query()->instalasi()->count(),
            'dismantle_count' => WorkOrder::query()->dismantle()->count(),
            'request_visit_count' => WorkOrder::query()->requestVisit()->count(),
            'my_tasks_count' => $user->isTeknisi()
                ? (clone $statsBase)->forTechnician($user->id)->whereNotIn('status', [WorkOrderStatus::Completed, WorkOrderStatus::Cancelled])->count()
                : 0,
        ];

        $technicians = User::techniciansForScheduler($user)
            ->withCount([
                'assignedWorkOrders as active_tasks_count' => fn ($q) => $q->whereIn('status', [
                    WorkOrderStatus::Scheduled,
                    WorkOrderStatus::InProgress,
                    WorkOrderStatus::PendingContinuation,
                    WorkOrderStatus::WaitingVerification,
                    WorkOrderStatus::RevisionNeeded,
                ]),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $customers = Customer::query()
            ->where('status', '!=', \App\Enums\CustomerStatus::NonAktif)
            ->with(['workOrders' => fn ($q) => $q->whereNotIn('status', [WorkOrderStatus::Completed, WorkOrderStatus::Cancelled])])
            ->orderBy('nama_pelanggan')
            ->get(['id', 'nama_pelanggan', 'cid', 'tipe_pelanggan', 'status'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'nama_pelanggan' => $c->nama_pelanggan,
                'cid' => $c->cid,
                'tipe_pelanggan' => $c->tipe_pelanggan?->value ?? (string) $c->tipe_pelanggan,
                'status' => $c->status?->value ?? (string) $c->status,
                'has_active_instalasi_wo' => $c->workOrders->contains(fn ($w) => $w->type === WorkOrderType::Instalasi),
                'has_active_dismantle_wo' => $c->workOrders->contains(fn ($w) => $w->type === WorkOrderType::Dismantle),
                'has_active_request_visit_wo' => $c->workOrders->contains(fn ($w) => $w->type === WorkOrderType::RequestVisit),
            ]);

        $items = Item::query()
            ->withStockTotals()
            ->with(['availableSerialNumbers' => fn ($q) => $q->orderBy('serial_number')])
            ->orderBy('name')
            ->get();

        return Inertia::render('work-orders/Index', [
            'workOrders' => $workOrders,
            'stats' => $stats,
            'technicians' => $technicians,
            'customers' => $customers,
            'items' => $items,
            'btsOptions' => BtsBsc::query()->orderBy('nama')->get(['id', 'nama', 'status']),
            'statuses' => WorkOrderStatus::options(),
            'types' => WorkOrderType::options(),
            'currentType' => $type ?: null,
            'filters' => [
                'type' => $type ?: null,
                'status' => $status,
                'technician_id' => $technicianId ?: null,
                'q' => $search,
                'my_tasks' => $myTasksOnly,
            ],
        ]);
    }

    public function store(Request $request, WorkOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'type' => ['nullable', 'string', 'in:INSTALASI,DISMANTLE,REQUEST_VISIT'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $customer = Customer::query()->findOrFail($validated['customer_id']);
        $woType = WorkOrderType::tryFrom($request->string('type')->upper()->toString()) ?? WorkOrderType::Instalasi;

        $existing = WorkOrder::query()
            ->where('customer_id', $customer->id)
            ->where('type', $woType)
            ->whereNotIn('status', [WorkOrderStatus::Completed, WorkOrderStatus::Cancelled])
            ->first();

        if ($existing) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => "Pelanggan {$customer->nama_pelanggan} sudah memiliki Work Order ({$existing->type->label()}) aktif {$existing->wo_number} (Status: {$existing->status->label()}).",
            ]);
        }

        $wo = $service->createForCustomer($customer, $validated['notes'] ?? null, $request->user(), $woType);

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Work Order ({$wo->type->label()}) {$wo->wo_number} berhasil dibuat.",
        ]);
    }

    public function schedule(WorkOrder $workOrder, Request $request, WorkOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'assigned_technician_id' => ['required', 'integer', 'exists:users,id'],
            'team_technician_ids' => ['nullable', 'array'],
            'team_technician_ids.*' => ['integer', 'exists:users,id'],
            'scheduled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $service->schedule(
            $workOrder,
            (int) $validated['assigned_technician_id'],
            $validated['scheduled_at'],
            $validated['notes'] ?? null,
            $request->user(),
            $validated['team_technician_ids'] ?? null,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Jadwal dan penugasan teknisi untuk Work Order {$workOrder->wo_number} berhasil disimpan.",
        ]);
    }

    public function start(WorkOrder $workOrder, Request $request, WorkOrderService $service): RedirectResponse
    {
        $service->startWork($workOrder, $request->user());

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Work Order {$workOrder->wo_number} dimulai (Status: Sedang Dikerjakan).",
        ]);
    }

    public function report(WorkOrder $workOrder, Request $request, WorkOrderService $service): RedirectResponse
    {
        if (! in_array($workOrder->status, [WorkOrderStatus::InProgress, WorkOrderStatus::RevisionNeeded], true)) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => "Work Order {$workOrder->wo_number} harus dimulai terlebih dahulu (Mulai Eksekusi) sebelum mengirim laporan penyelesaian.",
            ]);
        }

        if ($workOrder->isDismantle()) {
            if (! $workOrder->hasIncomingStock()) {
                return back()->with('toast', [
                    'type' => 'warning',
                    'message' => "Work Order Dismantle {$workOrder->wo_number} belum memiliki proses barang masuk. Silakan lakukan penerimaan barang retur/dismantle ke gudang terlebih dahulu.",
                ]);
            }
        } elseif (! $workOrder->isRequestVisit()) {
            if (! $workOrder->hasOutgoingStock()) {
                return back()->with('toast', [
                    'type' => 'warning',
                    'message' => "Work Order {$workOrder->wo_number} belum memiliki proses barang keluar. Silakan lakukan proses pengeluaran barang dari gudang terlebih dahulu.",
                ]);
            }
        }

        $validated = $request->validate([
            'actual_finished_at' => ['nullable', 'date'],
            'technical_summary' => ['required', 'string', 'max:2000'],
            'attachments' => $workOrder->isRequestVisit() ? ['nullable', 'array'] : ['required', 'array', 'min:1'],
            'attachments.*' => ['required', 'string'],
            'materials' => $workOrder->isRequestVisit() ? ['nullable', 'array'] : ['required', 'array', 'min:1'],
            'materials.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'materials.*.item_name' => ['required', 'string'],
            'materials.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'materials.*.serial_numbers' => ['nullable', 'array'],
            'network_details' => ['nullable', 'array'],
            'network_details.bts_bsc_id' => ['nullable', 'integer', 'exists:bts_bsc,id'],
            'network_details.jenis_router' => ['nullable', 'string', 'max:100'],
            'network_details.onu_ont' => ['nullable', 'string', 'max:100'],
            'network_details.odp' => ['nullable', 'string', 'max:100'],
            'network_details.pon_port' => ['nullable', 'string', 'max:100'],
            'network_details.radio_station' => ['nullable', 'string', 'max:100'],
            'network_details.ap_sektor' => ['nullable', 'string', 'max:100'],
            'network_details.jumlah_ap' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'network_details.merk_ap' => ['nullable', 'string', 'max:100'],
            'network_details.tipe_ap' => ['nullable', 'string', 'max:100'],
            'network_details.request_visit' => ['nullable', 'array'],
            'docx_file' => ['nullable', 'file', 'max:35840'],
        ], [
            'attachments.required' => 'Dokumentasi foto wajib diunggah minimal 1 foto.',
            'attachments.min' => 'Dokumentasi foto wajib diunggah minimal 1 foto.',
            'materials.required' => 'Minimal 1 perangkat atau material terpasang wajib diisi.',
        ]);

        $docxPath = ActivityDocxStorage::store(
            $request,
            'work-orders',
            'Berita_Acara_' . ($workOrder->customer?->nama_pelanggan ?? 'Pelanggan') . '_' . $workOrder->wo_number,
            $workOrder->latestInstallationReport?->docx_path,
        );
        if ($docxPath) {
            $validated['docx_path'] = $docxPath;
        }

        $service->submitInstallationReport($workOrder, $validated, $request->user());

        $typeLabel = $workOrder->isDismantle()
            ? 'dismantle'
            : ($workOrder->isRequestVisit() ? 'request visit' : 'instalasi');

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Laporan penyelesaian {$typeLabel} {$workOrder->wo_number} berhasil dikirim dan menunggu verifikasi SPV/Manager.",
        ]);
    }

    public function verify(WorkOrder $workOrder, Request $request, WorkOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'approved' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $service->verifyReport(
            $workOrder,
            $validated['approved'],
            $validated['notes'] ?? null,
            $request->user(),
        );

        $msg = $validated['approved']
            ? ($workOrder->isRequestVisit()
                ? "Work Order Request Visit {$workOrder->wo_number} berhasil diverifikasi & disetujui."
                : "Work Order {$workOrder->wo_number} berhasil diverifikasi & disetujui. Status pelanggan kini " . ($workOrder->isDismantle() ? 'Non Aktif' : 'Aktif') . '.')
            : "Work Order {$workOrder->wo_number} ditolak dan status dikembalikan ke Perlu Revisi.";

        return back()->with('toast', [
            'type' => $validated['approved'] ? 'success' : 'warning',
            'message' => $msg,
        ]);
    }

    public function postpone(WorkOrder $workOrder, Request $request, WorkOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'continuation_scheduled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $service->postponeToTomorrow(
            $workOrder,
            $validated['reason'],
            $validated['continuation_scheduled_at'],
            $validated['notes'] ?? null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'warning',
            'message' => "Work Order {$workOrder->wo_number} ditunda untuk dilanjutkan pada {$validated['continuation_scheduled_at']}.",
        ]);
    }

    public function acknowledgeContinuation(WorkOrder $workOrder, Request $request, WorkOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $service->acknowledgeContinuation(
            $workOrder,
            $validated['notes'] ?? null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Kelanjutan Work Order {$workOrder->wo_number} telah dikonfirmasi dan diketahui oleh SPV/Manager.",
        ]);
    }

    public function resume(WorkOrder $workOrder, Request $request, WorkOrderService $service): RedirectResponse
    {
        $service->resumeWork($workOrder, $request->user());

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Pelaksanaan Work Order {$workOrder->wo_number} dilanjutkan kembali (Status: Sedang Dikerjakan).",
        ]);
    }

    public function downloadDocx(WorkOrder $workOrder)
    {
        $report = $workOrder->latestInstallationReport;

        return ActivityDocxStorage::download(
            $report?->docx_path,
            'Berita_Acara_' . ($workOrder->customer?->nama_pelanggan ?? 'Pelanggan') . '_' . $workOrder->wo_number,
        );
    }
}
