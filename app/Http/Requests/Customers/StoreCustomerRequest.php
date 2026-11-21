<?php

namespace App\Http\Requests\Customers;

use App\Models\Customer;

class StoreCustomerRequest extends CustomerRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Customer::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'auto_create_wo' => ['nullable', 'boolean'],
            'wo_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
