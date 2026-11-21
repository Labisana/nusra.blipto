<?php

namespace App\Http\Resources;

use App\Models\StockTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockTransaction
 */
class StockTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'direction' => $this->direction->value,
            'activity' => $this->activity->value,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'transaction_date' => $this->transaction_date->toDateString(),
            'note' => $this->note,
            'customer_id' => $this->customer_id,
            'work_order_id' => $this->work_order_id,
            'work_order' => $this->whenLoaded('workOrder', fn (): ?array => $this->workOrder ? [
                'id' => $this->workOrder->id,
                'wo_number' => $this->workOrder->wo_number,
                'status' => $this->workOrder->status->value,
            ] : null),
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer ? [
                'id' => $this->customer->id,
                'nama_pelanggan' => $this->customer->nama_pelanggan,
                'cid' => $this->customer->cid,
                'tipe_pelanggan' => $this->customer->tipe_pelanggan->value,
            ] : null),
            'user' => $this->whenLoaded('user', fn (): ?array => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ] : null),
            'approved_by' => $this->whenLoaded('approvedBy', fn (): ?array => $this->approvedBy ? [
                'id' => $this->approvedBy->id,
                'name' => $this->approvedBy->name,
            ] : null),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejection_note' => $this->rejection_note,
            'items' => $this->whenLoaded(
                'items',
                fn (): mixed => StockTransactionItemResource::collection($this->items),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
