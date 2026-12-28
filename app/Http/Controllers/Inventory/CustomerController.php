<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Http\Resources\BtsBscResource;
use App\Http\Resources\CustomerResource;
use App\Models\BtsBsc;
use App\Models\Customer;
use App\Services\WorkOrderService;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('q')->toString();

        $customers = Customer::query()
            ->where('status', '!=', CustomerStatus::NonAktif)
            ->with(['btsBsc', 'latestWorkOrder', 'devices'])
            ->search($search)
            ->orderBy('nama_pelanggan')
            ->get();

        return Inertia::render('customers/Index', [
            'customers' => array_values(CustomerResource::collection($customers)->resolve($request)),
            'btsOptions' => array_values(BtsBscResource::collection(
                BtsBsc::query()->orderBy('nama')->get(),
            )->resolve($request)),
            'filters' => ['q' => $search],
            'options' => [
                'statuses' => CustomerStatus::values(),
                'types' => array_map(fn (CustomerType $type): string => $type->value, CustomerType::cases()),
            ],
        ]);
    }

    public function store(StoreCustomerRequest $request, WorkOrderService $workOrderService): RedirectResponse
    {
        $data = $request->validated();
        $autoCreateWo = $request->boolean('auto_create_wo', true);
        $woNotes = $request->input('wo_notes');

        // Hilangkan kolom non-customer dari array
        unset($data['auto_create_wo'], $data['wo_notes']);

        // Data teknis perangkat & jaringan dikunci saat pendaftaran awal (diisi oleh teknisi saat instalasi WO)
        $networkFields = [
            'bts_bsc_id', 'jenis_router', 'onu_ont', 'odp', 'pon_port',
            'radio_station', 'ap_sektor',
        ];
        foreach ($networkFields as $field) {
            unset($data[$field]);
        }

        $result = DB::transaction(function () use ($data, $autoCreateWo, $woNotes, $request, $workOrderService) {
            $customer = Customer::query()->create($data);

            $wo = null;
            if ($autoCreateWo || $customer->status === CustomerStatus::PendingInstalasi) {
                $wo = $workOrderService->createForCustomer($customer, $woNotes, $request->user());
            }

            return ['customer' => $customer, 'wo' => $wo];
        });

        $customer = $result['customer'];
        $wo = $result['wo'];

        ActivityLogger::log(
            'CREATE',
            'pelanggan',
            "Menambahkan pelanggan baru {$customer->nama_pelanggan} ({$customer->customer_id})",
            $customer,
            $customer->customer_id,
            [
                'status' => $customer->status->value ?? (string) $customer->status,
                'paket' => $customer->paket_layanan,
                'wo_number' => $wo?->wo_number,
            ],
            $request->user(),
        );

        $message = $wo
            ? "Pelanggan {$customer->nama_pelanggan} berhasil ditambahkan dan Work Order {$wo->wo_number} telah dibuat."
            : "Pelanggan {$customer->nama_pelanggan} berhasil ditambahkan.";

        return back()->with('toast', [
            'type' => 'success',
            'message' => $message,
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer, WorkOrderService $workOrderService): RedirectResponse
    {
        $oldStatus = $customer->status;
        $customer->update($request->validated());

        if ($customer->status === CustomerStatus::PendingDismantle && $oldStatus !== CustomerStatus::PendingDismantle) {
            $hasActiveWo = $customer->workOrders()
                ->where('type', WorkOrderType::Dismantle)
                ->whereNotIn('status', [WorkOrderStatus::Completed, WorkOrderStatus::Cancelled])
                ->exists();

            if (! $hasActiveWo) {
                $workOrderService->createForCustomer(
                    $customer,
                    'Pengajuan Berhenti Berlangganan (Dismantle) via Update Status Pelanggan',
                    $request->user(),
                    WorkOrderType::Dismantle,
                );
            }
        }

        ActivityLogger::log(
            'UPDATE',
            'pelanggan',
            "Memperbarui data pelanggan {$customer->nama_pelanggan} ({$customer->customer_id})",
            $customer,
            $customer->customer_id,
            null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Pelanggan {$customer->nama_pelanggan} berhasil diperbarui.",
        ]);
    }

    public function requestDismantle(Request $request, Customer $customer, WorkOrderService $workOrderService): RedirectResponse
    {
        abort_if(
            $request->user()->isCoordinatorTs(),
            403,
            'Coordinator tidak memiliki akses pengajuan berhenti / dismantle pelanggan.',
        );

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $wo = $workOrderService->createForCustomer(
            $customer,
            $validated['notes'] ?? 'Pengajuan Berhenti Berlangganan (Dismantle)',
            $request->user(),
            WorkOrderType::Dismantle,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Pengajuan dismantle untuk {$customer->nama_pelanggan} berhasil dibuat. Work Order {$wo->wo_number} telah diterbitkan.",
        ]);
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        if (! $request->user()->can('delete', $customer)) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => $request->user()->canManage() && ! $request->user()->isCoordinatorTs()
                    ? 'Pelanggan tidak dapat dihapus karena sudah memiliki transaksi.'
                    : 'Anda tidak memiliki akses untuk menghapus pelanggan.',
            ]);
        }

        $customerName = $customer->nama_pelanggan;
        $customerId = $customer->customer_id;
        $customer->delete();

        ActivityLogger::log(
            'DELETE',
            'pelanggan',
            "Menghapus data pelanggan {$customerName} ({$customerId})",
            null,
            $customerId,
            null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Pelanggan {$customer->nama_pelanggan} berhasil dihapus.",
        ]);
    }
}
