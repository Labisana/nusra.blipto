<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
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
        $this->configureAuthentication();
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Mengizinkan login menggunakan Email, Nama Pengguna, atau Nomor HP.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $login = trim((string) $request->input(Fortify::username()));
            if ($login === '') {
                return null;
            }

            $lowerLogin = Str::lower($login);
            $cleanPhone = preg_replace('/[^0-9+]/', '', $login);

            $user = User::query()
                ->where(function ($query) use ($login, $lowerLogin, $cleanPhone) {
                    $query->whereRaw('LOWER(email) = ?', [$lowerLogin])
                        ->orWhereRaw('LOWER(name) = ?', [$lowerLogin])
                        ->when($cleanPhone, function ($sub) use ($login, $cleanPhone) {
                            $sub->orWhere('phone', $login)
                                ->orWhere('phone', $cleanPhone);
                        });
                })
                ->first();

            if ($user && Hash::check($request->password, $user->password)) {
                return $user;
            }

            return null;
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'demoAccounts' => $this->demoAccounts(),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Akun demo untuk mencoba setiap peran. Tidak ditampilkan di produksi.
     *
     * @return array<int, array{role: string, role_label: string, description: string, name: string, email: string, password: string}>
     */
    private function demoAccounts(): array
    {
        if (app()->isProduction()) {
            return [];
        }

        return [
            [
                'role' => Role::Spv->value,
                'role_label' => Role::Spv->label(),
                'description' => 'Akses penuh',
                'name' => 'Supervisor Gudang',
                'email' => 'spv@nusra.test',
                'phone' => '081234567802',
                'password' => 'password',
            ],
            [
                'role' => Role::Admin->value,
                'role_label' => Role::Admin->label(),
                'description' => 'Kelola data & transaksi',
                'name' => 'Admin Gudang',
                'email' => 'admin@nusra.test',
                'phone' => '081234567803',
                'password' => 'password',
            ],
            [
                'role' => Role::Teknisi->value,
                'role_label' => Role::Teknisi->label(),
                'description' => 'Input transaksi',
                'name' => 'Teknisi Lapangan',
                'email' => 'teknisi@nusra.test',
                'phone' => '081234567804',
                'password' => 'password',
            ],
        ];
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
