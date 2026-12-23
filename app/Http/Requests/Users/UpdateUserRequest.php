<?php

namespace App\Http\Requests\Users;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User && $this->user()->can('update', $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user instanceof User ? $user->id : null),
            ],
            'phone' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('users', 'phone')->ignore($user instanceof User ? $user->id : null),
            ],
            'telegram' => ['nullable', 'string', 'max:100'],
            'role' => ['required', Rule::enum(Role::class)],
            'division' => ['nullable', 'string', 'max:100'],
            'sub_division' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', Password::defaults()],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('email')) {
            $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
        }

        if ($this->has('telegram')) {
            $tg = trim((string) $this->input('telegram'));
            $tg = ltrim($tg, '@');
            $this->merge(['telegram' => $tg !== '' ? '@' . $tg : null]);
        }
    }
}
