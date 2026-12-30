<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\TransactionDirection;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StockTransactionResource;
use App\Models\BtsPreventiveSchedule;
use App\Models\CustomerVisitSchedule;
use App\Models\InfraPreventiveSchedule;
use App\Models\MaintenanceActivity;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use App\Services\Inventory\StockTransactionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TransactionApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $user->canApprove() || $user->canSchedule(),
            403,
            'Hanya Coordinator TS, SPV, atau Manager yang dapat mengakses Approval Hub.',
        );

        $canApproveTransactions = $user->canApprove();

        $pending = $canApproveTransactions
            ? StockTransaction::query()
                ->pending()
                ->with(['customer', 'user', 'approvedBy', 'items.item', 'items.serialNumbers'])
                ->orderByDesc('id')
                ->get()
            : collect();

        $history = $canApproveTransactions
            ? StockTransaction::query()
                ->whereIn('status', [TransactionStatus::Approved, TransactionStatus::Rejected])
                ->whereNotNull('approved_at')
                ->with(['customer', 'user', 'approvedBy', 'items.item', 'items.serialNumbers'])
                ->orderByDesc('approved_at')
                ->limit(50)
                ->get()
            : collect();

        $pendingWorkOrders = WorkOrder::query()
            ->waitingVerification()
            ->with(['customer', 'assignedTechnician', 'latestInstallationReport.submitter'])
            ->orderByDesc('id')
            ->get()
            ->map(function (WorkOrder $wo): array {
                $report = $wo->latestInstallationReport;
                $typeLabel = $wo->isDismantle()
                    ? 'Dismantle'
                    : ($wo->isRequestVisit() ? 'Request Visit' : 'Instalasi Baru');

                return [
                    'id' => $wo->id,
                    'wo_number' => $wo->wo_number,
                    'type' => $wo->type,
                    'type_label' => $typeLabel,
                    'customer_name' => $wo->customer?->nama_pelanggan ?? 'Pelanggan',
                    'customer_alamat' => $wo->customer?->alamat ?? '-',
                    'technician_name' => $report?->submitter?->name ?? $wo->assignedTechnician?->name ?? 'Teknisi',
                    'submitted_at' => $report?->submitted_at?->format('d/m/Y H:i') ?? $wo->updated_at?->format('d/m/Y H:i'),
                    'technical_summary' => $report?->technical_summary ?? $wo->notes,
                    'docx_url' => $report?->docx_path ? "/work-orders/{$wo->id}/docx" : null,
                    'verify_endpoint' => "/work-orders/{$wo->id}/verify",
                ];
            })
            ->values();

        // Semua Reguler Activity yang menunggu validasi (termasuk yang membutuhkan TTD Atasan)
        $pendingRegular = collect();

        $btsWaiting = BtsPreventiveSchedule::query()
            ->where('status', BtsPreventiveSchedule::STATUS_WAITING_VALIDATION)
            ->with(['btsBsc:id,nama,alamat', 'assignedTechnician:id,name', 'completer:id,name'])
            ->orderByDesc('completed_at')
            ->get();

        foreach ($btsWaiting as $s) {
            $pendingRegular->push([
                'uid' => 'bts-' . $s->id,
                'id' => $s->id,
                'kind' => 'bts',
                'type_label' => 'Preventive BTS/BSC',
                'reference_code' => $s->reference_code,
                'title' => $s->btsBsc?->nama ?? 'Site BTS/BSC',
                'subtitle' => $s->btsBsc?->alamat ?? '-',
                'technician_name' => $s->completer?->name ?? $s->assignedTechnician?->name ?? 'Teknisi',
                'submitted_at' => $s->completed_at?->format('d/m/Y H:i') ?? '-',
                'submitted_ts' => $s->completed_at?->timestamp ?? 0,
                'result_summary' => $s->result_summary,
                'docx_url' => $s->docx_path ? "/bts-bsc/preventive/{$s->id}/docx" : null,
                'needs_supervisor_signature' => true,
                'validate_endpoint' => "/bts-bsc/preventive/{$s->id}/validate",
                'source_url' => '/work-orders/reguler-activity?tab=bts',
            ]);
        }

        $infraWaiting = InfraPreventiveSchedule::query()
            ->where('status', InfraPreventiveSchedule::STATUS_WAITING_VALIDATION)
            ->with(['segment:id,segmen_id,nama_segmen,area_kota', 'assignedTechnician:id,name', 'completer:id,name'])
            ->orderByDesc('completed_at')
            ->get();

        foreach ($infraWaiting as $inf) {
            $pendingRegular->push([
                'uid' => 'infra-' . $inf->id,
                'id' => $inf->id,
                'kind' => 'infra',
                'type_label' => 'Preventive Infra FO',
                'reference_code' => $inf->reference_code,
                'title' => ($inf->segment?->segmen_id ? $inf->segment->segmen_id . ' — ' : '') . ($inf->segment?->nama_segmen ?? 'Segmen FO'),
                'subtitle' => $inf->segment?->area_kota ?? '-',
                'technician_name' => $inf->completer?->name ?? $inf->assignedTechnician?->name ?? 'Teknisi',
                'submitted_at' => $inf->completed_at?->format('d/m/Y H:i') ?? '-',
                'submitted_ts' => $inf->completed_at?->timestamp ?? 0,
                'result_summary' => $inf->result_summary,
                'docx_url' => $inf->docx_path ? "/work-orders/infra-preventive/{$inf->id}/docx" : null,
                'needs_supervisor_signature' => true,
                'validate_endpoint' => "/work-orders/infra-preventive/{$inf->id}/validate",
                'source_url' => '/work-orders/reguler-activity?tab=infra',
            ]);
        }

        $visitWaiting = CustomerVisitSchedule::query()
            ->where('status', CustomerVisitSchedule::STATUS_WAITING_VALIDATION)
            ->with(['customer:id,nama_pelanggan,alamat', 'assignedTechnician:id,name', 'completer:id,name'])
            ->orderByDesc('completed_at')
            ->get();

        foreach ($visitWaiting as $cv) {
            $pendingRegular->push([
                'uid' => 'customers-' . $cv->id,
                'id' => $cv->id,
                'kind' => 'customers',
                'type_label' => 'Reguler Visit Pelanggan',
                'reference_code' => $cv->reference_code,
                'title' => $cv->customer?->nama_pelanggan ?? 'Pelanggan',
                'subtitle' => $cv->customer?->alamat ?? '-',
                'technician_name' => $cv->completer?->name ?? $cv->assignedTechnician?->name ?? 'Teknisi',
                'submitted_at' => $cv->completed_at?->format('d/m/Y H:i') ?? '-',
                'submitted_ts' => $cv->completed_at?->timestamp ?? 0,
                'result_summary' => $cv->result_summary,
                'docx_url' => $cv->docx_path ? "/work-orders/customer-visits/{$cv->id}/docx" : null,
                'needs_supervisor_signature' => false,
                'validate_endpoint' => "/work-orders/customer-visits/{$cv->id}/validate",
                'source_url' => '/work-orders/reguler-activity?tab=customers',
            ]);
        }

        $maintWaiting = MaintenanceActivity::query()
            ->where('status', MaintenanceActivity::STATUS_WAITING_VALIDATION)
            ->with(['assignedTechnician:id,name', 'completer:id,name'])
            ->orderByDesc('completed_at')
            ->get();

        foreach ($maintWaiting as $m) {
            $pendingRegular->push([
                'uid' => 'maintenance-' . $m->id,
                'id' => $m->id,
                'kind' => 'maintenance',
                'type_label' => 'Maintenance',
                'reference_code' => $m->ticket_number,
                'title' => $m->customer_name ?? 'Pelanggan Maintenance',
                'subtitle' => $m->subject ?? '-',
                'technician_name' => $m->completer?->name ?? $m->assignedTechnician?->name ?? 'Teknisi',
                'submitted_at' => $m->completed_at?->format('d/m/Y H:i') ?? '-',
                'submitted_ts' => $m->completed_at?->timestamp ?? 0,
                'result_summary' => $m->result_summary,
                'docx_url' => $m->docx_path ? "/work-orders/maintenance/{$m->id}/docx" : null,
                'needs_supervisor_signature' => false,
                'validate_endpoint' => "/work-orders/maintenance/{$m->id}/validate",
                'source_url' => '/work-orders/reguler-activity?tab=maintenance',
            ]);
        }

        $pendingRegularActivities = $pendingRegular
            ->sortByDesc('submitted_ts')
            ->values();

        $pendingTotal = $pending->count();
        $pendingWoTotal = $pendingWorkOrders->count();
        $pendingRegularTotal = $pendingRegularActivities->count();

        $stats = [
            'pending_all' => $pendingTotal + $pendingWoTotal + $pendingRegularTotal,
            'pending_total' => $pendingTotal,
            'pending_wo_total' => $pendingWoTotal,
            'pending_regular_total' => $pendingRegularTotal,
            'pending_in' => $pending->where('direction', TransactionDirection::In)->count(),
            'pending_out' => $pending->where('direction', TransactionDirection::Out)->count(),
            'approved_today' => $canApproveTransactions
                ? StockTransaction::query()
                    ->where('status', TransactionStatus::Approved)
                    ->whereDate('approved_at', today())
                    ->count()
                : 0,
            'rejected_today' => $canApproveTransactions
                ? StockTransaction::query()
                    ->where('status', TransactionStatus::Rejected)
                    ->whereDate('approved_at', today())
                    ->count()
                : 0,
        ];

        $requestedTab = (string) $request->query('tab', 'all');
        $allowedTabs = ['all', 'regular', 'work_orders', 'transactions', 'history'];
        if (! in_array($requestedTab, $allowedTabs, true)) {
            $requestedTab = 'all';
        }
        if (! $canApproveTransactions && in_array($requestedTab, ['transactions', 'history'], true)) {
            $requestedTab = 'all';
        }

        return Inertia::render('inventory/Approvals', [
            'pending' => StockTransactionResource::collection($pending),
            'pendingWorkOrders' => $pendingWorkOrders,
            'pendingRegularActivities' => $pendingRegularActivities,
            'history' => StockTransactionResource::collection($history),
            'stats' => $stats,
            'initialTab' => $requestedTab,
        ]);
    }

    public function approve(
        StockTransaction $transaction,
        StockTransactionService $service,
        Request $request,
    ): RedirectResponse {
        abort_unless($request->user()->canApprove(), 403, 'Hanya Manager dan SPV yang dapat menyetujui permintaan.');

        $service->approve($transaction, $request->user());

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Permintaan transaksi {$transaction->reference} berhasil disetujui.",
        ]);
    }

    public function reject(
        StockTransaction $transaction,
        StockTransactionService $service,
        Request $request,
    ): RedirectResponse {
        abort_unless($request->user()->canApprove(), 403, 'Hanya Manager dan SPV yang dapat menolak permintaan.');

        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $service->reject($transaction, $request->user(), $request->input('reason'));

        return back()->with('toast', [
            'type' => 'warning',
            'message' => "Permintaan transaksi {$transaction->reference} telah ditolak.",
        ]);
    }
}
