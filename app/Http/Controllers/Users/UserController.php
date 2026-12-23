<?php

namespace App\Http\Controllers\Users;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $search = $request->string('q')->toString();

        $users = User::query()
            ->search($search)
            ->orderBy('name')
            ->get();

        return Inertia::render('users/Index', [
            'users' => UserResource::collection($users),
            'roles' => Role::options(),
            'divisions' => [
                [
                    'name' => 'Technical Operation',
                    'sub_divisions' => [
                        'Technical Support Area',
                        'Technical Support Reps',
                    ],
                ],
            ],
            'filters' => ['q' => $search],
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'telegram' => $data['telegram'] ?? null,
            'role' => $data['role'],
            'division' => filled($data['division'] ?? null) ? $data['division'] : null,
            'sub_division' => filled($data['division'] ?? null) && filled($data['sub_division'] ?? null) ? $data['sub_division'] : null,
            'password' => $data['password'],
        ]);

        $user->markEmailAsVerified();

        ActivityLogger::log(
            'CREATE',
            'pengguna',
            "Menambahkan pengguna baru {$user->name} ({$user->email}, Role: {$user->role->value})",
            $user,
            $user->email,
            ['role' => $user->role->value],
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Pengguna {$user->name} berhasil ditambahkan.",
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();

        if ($user->is($request->user()) && $data['role'] !== $user->role->value) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'Anda tidak dapat mengubah peran akun sendiri.',
            ]);
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'telegram' => $data['telegram'] ?? null,
            'role' => $data['role'],
            'division' => filled($data['division'] ?? null) ? $data['division'] : null,
            'sub_division' => filled($data['division'] ?? null) && filled($data['sub_division'] ?? null) ? $data['sub_division'] : null,
        ]);

        if (filled($data['password'] ?? null)) {
            $user->password = $data['password'];
        }

        $user->save();

        ActivityLogger::log(
            'UPDATE',
            'pengguna',
            "Memperbarui data pengguna {$user->name} ({$user->email}, Role: {$user->role->value})",
            $user,
            $user->email,
            ['role' => $user->role->value],
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Pengguna {$user->name} berhasil diperbarui.",
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if (! $request->user()->can('delete', $user)) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => $request->user()->canManageUsers()
                    ? 'Anda tidak dapat menghapus akun sendiri.'
                    : 'Anda tidak memiliki akses untuk menghapus pengguna.',
            ]);
        }

        $deletedName = $user->name;
        $deletedEmail = $user->email;
        $user->delete();

        ActivityLogger::log(
            'DELETE',
            'pengguna',
            "Menghapus akun pengguna {$deletedName} ({$deletedEmail})",
            null,
            $deletedEmail,
            null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Pengguna {$user->name} berhasil dihapus.",
        ]);
    }
}
