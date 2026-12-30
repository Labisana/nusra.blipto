<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        JsonResource::withoutWrapping();

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );

        Gate::define('view-reports', fn (User $user): bool => $user->canViewReports());

        Gate::define('manage-users', fn (User $user): bool => $user->canManageUsers());

        Gate::define('approve-transactions', fn (User $user): bool => $user->canApprove());

        Gate::define('access-approval-hub', fn (User $user): bool => $user->canApprove() || $user->canSchedule());

        Gate::define('view-activity-logs', fn (User $user): bool => $user->canViewActivityLogs());

        Gate::define('view-spv-recap', fn (User $user): bool => $user->canViewRecap());

        Gate::define('view-device-recap', fn (User $user): bool => ! $user->isTeknisi());
    }
}
