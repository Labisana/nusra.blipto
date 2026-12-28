<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $telegram
 * @property Role $role
 * @property string|null $division
 * @property string|null $sub_division
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, StockTransaction> $stockTransactions
 */
#[Fillable(['name', 'email', 'phone', 'telegram', 'password', 'role', 'division', 'sub_division', 'last_read_notification_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'role' => Role::class,
            'last_read_notification_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StockTransaction, $this>
     */
    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }

    public function isManager(): bool
    {
        return $this->role === Role::Manager;
    }

    public function isSpv(): bool
    {
        return $this->role === Role::Spv;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isCoordinatorTs(): bool
    {
        return $this->role->isCoordinatorTs();
    }

    public function isTeknisi(): bool
    {
        return $this->role->isTeknisi();
    }

    public function isTsRepresentative(): bool
    {
        return $this->role === Role::TsRepresentative;
    }

    public function isTsArea(): bool
    {
        return $this->role === Role::TsArea;
    }

    /**
     * Manager, SPV, dan Admin dapat mengelola data master serta mengubah/menyetujui transaksi.
     */
    public function canManage(): bool
    {
        return $this->role->canManage();
    }

    public function canViewReports(): bool
    {
        return $this->role->canViewReports();
    }

    public function canManageUsers(): bool
    {
        return $this->role->canManageUsers();
    }

    public function canApprove(): bool
    {
        return $this->role->canApprove();
    }

    public function canSchedule(): bool
    {
        return $this->role->canSchedule();
    }

    public function canViewRecap(): bool
    {
        return $this->role->canViewRecap();
    }

    public function canViewActivityLogs(): bool
    {
        return $this->role->canViewActivityLogs();
    }

    public function assignedWorkOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkOrder::class, 'assigned_technician_id');
    }

    /**
     * Daftar personel yang dapat dipilih saat menjadwalkan tugas:
     * - SPV / Manager: seluruh teknisi + Coordinator Technical Support.
     * - Coordinator Technical Support: dirinya sendiri + teknisi pada departemen / sub bagian yang sama.
     * - Role lain: seluruh teknisi.
     *
     * @return Builder<self>
     */
    public static function techniciansForScheduler(?self $scheduler): Builder
    {
        if ($scheduler && $scheduler->isCoordinatorTs()) {
            return static::query()->where(function (Builder $q) use ($scheduler): void {
                // Coordinator selalu dapat memilih dirinya sendiri untuk penjadwalan
                $q->where('id', $scheduler->id);

                if (filled($scheduler->sub_division)) {
                    $q->orWhere(function (Builder $sub) use ($scheduler): void {
                        $sub->whereIn('role', Role::technicianRoles())
                            ->where('sub_division', $scheduler->sub_division);
                        if (filled($scheduler->division)) {
                            $sub->where('division', $scheduler->division);
                        }
                    });
                } elseif (filled($scheduler->division)) {
                    $q->orWhere(function (Builder $sub) use ($scheduler): void {
                        $sub->whereIn('role', Role::technicianRoles())
                            ->where('division', $scheduler->division);
                    });
                }
            });
        }

        $roles = Role::technicianRoles();
        if ($scheduler && ($scheduler->isSpv() || $scheduler->isManager())) {
            $roles[] = Role::CoordinatorTs;
        }

        return static::query()->whereIn('role', $roles);
    }

    /**
     * Validasi bahwa seluruh teknisi yang ditugaskan berada pada departemen Coordinator.
     *
     * @param  array<int, int|string>  $teamIds
     */
    public function assertCanAssignTechnicians(int $leadTechnicianId, array $teamIds = []): void
    {
        if (! $this->isCoordinatorTs()) {
            return;
        }

        $targetIds = array_values(array_unique(array_filter(
            array_merge([$leadTechnicianId], array_map('intval', $teamIds)),
            fn (int $id) => $id > 0,
        )));

        if ($targetIds === []) {
            return;
        }

        $allowedCount = static::techniciansForScheduler($this)
            ->whereIn('id', $targetIds)
            ->count();

        abort_unless(
            $allowedCount === count($targetIds),
            403,
            'Coordinator Technical Support hanya dapat menjadwalkan teknisi yang berada pada departemen / sub bagian yang sama.',
        );
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when(
            filled($term),
            fn (Builder $query): Builder => $query->where(function (Builder $query) use ($term): void {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('telegram', 'like', "%{$term}%")
                    ->orWhere('division', 'like', "%{$term}%")
                    ->orWhere('sub_division', 'like', "%{$term}%");
            }),
        );
    }
}
