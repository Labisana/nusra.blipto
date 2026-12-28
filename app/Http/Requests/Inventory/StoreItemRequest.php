<?php

namespace App\Http\Requests\Inventory;

use App\Enums\ItemType;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Item::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if (is_array($this->input('items'))) {
            return [
                'items' => ['required', 'array', 'min:1', 'max:50'],
                'items.*.sku' => ['required', 'string', 'max:100', 'distinct:ignore_case', Rule::unique('items', 'sku')],
                'items.*.name' => ['required', 'string', 'max:255'],
                'items.*.type' => ['required', Rule::enum(ItemType::class)],
                'items.*.unit' => ['required', 'string', 'max:50'],
                'items.*.location' => ['nullable', 'string', 'max:255'],
                'items.*.min_stock' => ['nullable', 'integer', 'min:0'],
                'items.*.initial_qty' => ['nullable', 'integer', 'min:0'],
            ];
        }

        return [
            'sku' => ['required', 'string', 'max:100', Rule::unique('items', 'sku')],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(ItemType::class)],
            'unit' => ['required', 'string', 'max:50'],
            'location' => ['nullable', 'string', 'max:255'],
            'min_stock' => ['nullable', 'integer', 'min:0'],
            'initial_qty' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.sku.distinct' => 'Kode SKU tidak boleh duplikat dalam satu kali input.',
            'items.*.sku.unique' => 'Kode SKU :input sudah terdaftar di gudang.',
            'sku.unique' => 'Kode SKU sudah terdaftar di gudang.',
        ];
    }
}
