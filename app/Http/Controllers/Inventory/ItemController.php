<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\ItemType;
use App\Enums\SerialStatus;
use App\Enums\TransactionActivity;
use App\Enums\TransactionDirection;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreItemRequest;
use App\Http\Requests\Inventory\UpdateItemRequest;
use App\Http\Resources\ItemResource;
use App\Http\Resources\SerialNumberResource;
use App\Models\Item;
use App\Models\SerialNumber;
use App\Models\StockTransaction;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    public function index(Request $request): Response
    {
        $items = Item::query()
            ->withStockTotals()
            ->with(['serialNumbers.item', 'serialNumbers.customer'])
            ->search($request->string('q')->toString())
            ->ofType($request->string('type')->toString())
            ->orderBy('name')
            ->get();

        $serials = SerialNumber::query()
            ->with(['item', 'customer'])
            ->orderBy('serial_number')
            ->get();

        return Inertia::render('inventory/Stock', [
            'items' => ItemResource::collection($items),
            'serials' => SerialNumberResource::collection($serials),
            'itemTypes' => ItemType::options(),
            'filters' => [
                'q' => $request->string('q')->toString(),
                'type' => $request->string('type')->toString(),
            ],
        ]);
    }

    public function store(StoreItemRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $rows = isset($validated['items']) && is_array($validated['items'])
            ? $validated['items']
            : [$validated];

        $user = $request->user();
        $createdItems = [];

        DB::transaction(function () use ($rows, $user, &$createdItems): void {
            $initialStockRows = [];
            $existingSkus = Item::query()->pluck('sku')->map(fn ($s) => strtoupper((string) $s))->all();
            $usedSkus = array_fill_keys($existingSkus, true);

            foreach ($rows as $row) {
                $typeVal = (string) $row['type'];
                $rawSku = trim((string) ($row['sku'] ?? ''));
                if ($rawSku === '') {
                    $rawSku = $this->generateUniqueSku($typeVal, $usedSkus);
                } else {
                    $usedSkus[strtoupper($rawSku)] = true;
                }

                $initialQty = (int) ($row['initial_qty'] ?? 0);
                $serials = array_values(array_unique(array_filter(
                    array_map(fn ($s) => trim((string) $s), (array) ($row['serial_numbers'] ?? [])),
                    fn (string $s) => $s !== '',
                )));

                $item = Item::query()->create([
                    'sku' => $rawSku,
                    'name' => trim((string) $row['name']),
                    'type' => $row['type'],
                    'unit' => trim((string) ($row['unit'] ?: 'unit')),
                    'location' => isset($row['location']) && trim((string) $row['location']) !== ''
                        ? trim((string) $row['location'])
                        : null,
                    'min_stock' => (int) ($row['min_stock'] ?? 0),
                ]);

                $createdItems[] = $item;

                if ($item->isSerial() && $serials !== []) {
                    $initialStockRows[] = [
                        'item' => $item,
                        'qty' => count($serials),
                        'serials' => $serials,
                    ];
                } elseif (! $item->isSerial() && $initialQty > 0) {
                    $initialStockRows[] = [
                        'item' => $item,
                        'qty' => $initialQty,
                        'serials' => [],
                    ];
                }
            }

            if ($initialStockRows !== []) {
                $tx = StockTransaction::query()->create([
                    'reference' => 'INIT-' . now()->format('Ymd-His') . '-' . random_int(10, 99),
                    'direction' => TransactionDirection::In,
                    'activity' => TransactionActivity::Fpb,
                    'status' => TransactionStatus::Approved,
                    'transaction_date' => now()->toDateString(),
                    'note' => 'Stok awal saat penambahan master barang gudang',
                    'user_id' => $user?->id,
                    'approved_by' => $user?->id,
                    'approved_at' => now(),
                ]);

                foreach ($initialStockRows as $entry) {
                    $txItem = $tx->items()->create([
                        'item_id' => $entry['item']->id,
                        'quantity' => $entry['qty'],
                    ]);

                    foreach ($entry['serials'] as $sn) {
                        SerialNumber::query()->create([
                            'item_id' => $entry['item']->id,
                            'serial_number' => $sn,
                            'status' => SerialStatus::Available,
                            'stock_transaction_item_id' => $txItem->id,
                            'received_at' => now()->toDateString(),
                        ]);
                    }
                }
            }
        });

        $count = count($createdItems);
        $first = $createdItems[0];

        if ($count === 1) {
            ActivityLogger::log(
                'CREATE',
                'stok',
                "Menambahkan master barang {$first->name} ({$first->sku})",
                $first,
                $first->sku,
                ['type' => $first->type->value ?? (string) $first->type, 'min_stock' => $first->min_stock],
                $user,
            );

            return back()->with('toast', [
                'type' => 'success',
                'message' => "Barang {$first->name} berhasil ditambahkan.",
            ]);
        }

        $summaryNames = collect($createdItems)
            ->map(fn (Item $i) => "{$i->name} ({$i->sku})")
            ->take(4)
            ->implode(', ');

        ActivityLogger::log(
            'CREATE',
            'stok',
            "Menambahkan {$count} master barang sekaligus ({$summaryNames}" . ($count > 4 ? ', dll.' : '') . ')',
            $first,
            $first->sku,
            ['count' => $count],
            $user,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "{$count} barang berhasil ditambahkan ke gudang.",
        ]);
    }

    /**
     * @param  array<string, bool>  $usedSkus
     */
    private function generateUniqueSku(string $type, array &$usedSkus): string
    {
        $prefix = $type === ItemType::Serial->value ? 'SN' : 'MAT';
        $seq = 1;
        do {
            $candidate = sprintf('%s-%03d', $prefix, $seq);
            $seq++;
        } while (isset($usedSkus[strtoupper($candidate)]));

        $usedSkus[strtoupper($candidate)] = true;

        return $candidate;
    }

    public function update(UpdateItemRequest $request, Item $item): RedirectResponse
    {
        $item->update([
            ...$request->validated(),
            'min_stock' => $request->integer('min_stock'),
        ]);

        ActivityLogger::log(
            'UPDATE',
            'stok',
            "Memperbarui master barang {$item->name} ({$item->code})",
            $item,
            $item->code,
            null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Barang {$item->name} berhasil diperbarui.",
        ]);
    }

    public function destroy(Request $request, Item $item): RedirectResponse
    {
        if (! $request->user()->can('delete', $item)) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => $request->user()->canManage()
                    ? 'Barang tidak dapat dihapus karena sudah digunakan pada transaksi.'
                    : 'Anda tidak memiliki akses untuk menghapus barang.',
            ]);
        }

        $itemName = $item->name;
        $itemCode = $item->code;
        $item->delete();

        ActivityLogger::log(
            'DELETE',
            'stok',
            "Menghapus master barang {$itemName} ({$itemCode})",
            null,
            $itemCode,
            null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Barang {$item->name} berhasil dihapus.",
        ]);
    }
}
