<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\TransactionActivity;
use App\Enums\TransactionDirection;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreIncomingTransactionRequest;
use App\Http\Requests\Inventory\UpdateIncomingTransactionRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\StockTransactionResource;
use App\Models\Customer;
use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use App\Services\Inventory\StockTransactionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IncomingTransactionController extends Controller
{
    public function index(Request $request): Response
    {
        $transactions = StockTransaction::query()
            ->direction(TransactionDirection::In)
            ->with(['customer', 'workOrder', 'user', 'approvedBy', 'items.item', 'items.serialNumbers'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $activeWorkOrders = WorkOrder::query()
            ->whereNotIn('status', [WorkOrderStatus::Completed, WorkOrderStatus::Cancelled])
            ->with([
                'customer:id,nama_pelanggan,cid,tipe_pelanggan,status,jenis_router,onu_ont,radio_station',
                'customer.devices' => fn ($q) => $q->where('status', '!=', 'Dismantle')->orderBy('category'),
                'customer.serialNumbers.item:id,name,sku,type,unit',
            ])
            ->orderByDesc('id')
            ->get(['id', 'wo_number', 'customer_id', 'type', 'status']);

        return Inertia::render('inventory/Incoming', [
            'transactions' => StockTransactionResource::collection($transactions),
            'customers' => CustomerResource::collection(
                Customer::query()
                    ->with([
                        'devices' => fn ($q) => $q->where('status', '!=', 'Dismantle')->orderBy('category'),
                        'serialNumbers.item:id,name,sku,type,unit',
                    ])
                    ->orderBy('nama_pelanggan')
                    ->get(),
            ),
            'items' => ItemResource::collection(
                Item::query()->withStockTotals()->orderBy('name')->get(),
            ),
            'workOrders' => $activeWorkOrders,
            'activities' => TransactionActivity::optionsFor(TransactionDirection::In),
        ]);
    }

    public function store(
        StoreIncomingTransactionRequest $request,
        StockTransactionService $service,
    ): RedirectResponse {
        $transaction = $service->create(
            TransactionDirection::In,
            $request->validated(),
            $request->user(),
        );

        $isPending = $transaction->isPending();
        $message = $isPending
            ? "Permintaan barang masuk {$transaction->reference} berhasil diajukan dan menunggu approval."
            : "Barang masuk {$transaction->reference} berhasil disimpan.";

        return to_route('inventory.incoming')
            ->with('toast', [
                'type' => 'success',
                'message' => $message,
            ])
            ->with('whatsapp_report', $transaction->toWhatsAppReport());
    }

    public function update(
        UpdateIncomingTransactionRequest $request,
        StockTransaction $transaction,
        StockTransactionService $service,
    ): RedirectResponse {
        abort_unless($transaction->direction === TransactionDirection::In, 404);

        $service->update($transaction, $request->validated());

        return to_route('inventory.incoming')->with('toast', [
            'type' => 'success',
            'message' => "Barang masuk {$transaction->reference} berhasil diperbarui.",
        ]);
    }

    public function destroy(
        StockTransaction $transaction,
        StockTransactionService $service,
    ): RedirectResponse {
        abort_unless($transaction->direction === TransactionDirection::In, 404);

        $this->authorize('delete', $transaction);

        $service->delete($transaction);

        return to_route('inventory.incoming')->with('toast', [
            'type' => 'success',
            'message' => 'Transaksi barang masuk berhasil dihapus.',
        ]);
    }
}
