<?php

namespace App\Http\Middleware;

use App\Models\BtsPreventiveSchedule;
use App\Models\CustomerVisitSchedule;
use App\Models\InfraPreventiveSchedule;
use App\Models\MaintenanceActivity;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $isPublicFoMap = $request->is('fo-map*')
            || $request->header('X-Public-Fo-Map') === '1'
            || $request->getPort() === 8082;

        if ($isPublicFoMap) {
            return [
                ...parent::share($request),
                'name' => config('app.name'),
                'csrf_token' => fn (): string => csrf_token(),
                'auth' => ['user' => null],
                'flash' => [
                    'toast' => fn (): ?array => $request->session()->get('toast'),
                    'whatsapp_report' => null,
                ],
                'notifications_data' => ['unread_count' => 0, 'activities' => [], 'action_items' => []],
                'pending_approvals_count' => 0,
                'pending_approvals' => [],
                'sidebarOpen' => false,
            ];
        }

        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'csrf_token' => fn (): string => csrf_token(),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                    'role' => $user->role->value,
                    'division' => $user->division,
                    'sub_division' => $user->sub_division,
                    'can_manage' => $user->canManage(),
                    'can_view_reports' => $user->canViewReports(),
                    'can_manage_users' => $user->canManageUsers(),
                    'can_approve' => $user->canApprove(),
                    'can_schedule' => $user->canSchedule(),
                    'can_view_recap' => $user->canViewRecap(),
                    'can_view_activity_logs' => $user->canViewActivityLogs(),
                ] : null,
            ],
            'flash' => [
                'toast' => fn (): ?array => $request->session()->get('toast'),
                'whatsapp_report' => fn (): ?array => $request->session()->get('whatsapp_report'),
            ],
            'notifications_data' => fn (): array => $user
                ? app(\App\Services\NotificationService::class)->getNotificationsForUser($user)
                : ['unread_count' => 0, 'activities' => [], 'action_items' => []],
            'pending_approvals_count' => fn (): int => $user && ($user->canApprove() || $user->canSchedule())
                ? ($user->canApprove() ? StockTransaction::query()->pending()->count() : 0)
                    + WorkOrder::query()->waitingVerification()->count()
                    + BtsPreventiveSchedule::query()->where('status', BtsPreventiveSchedule::STATUS_WAITING_VALIDATION)->count()
                    + CustomerVisitSchedule::query()->where('status', CustomerVisitSchedule::STATUS_WAITING_VALIDATION)->count()
                    + InfraPreventiveSchedule::query()->where('status', InfraPreventiveSchedule::STATUS_WAITING_VALIDATION)->count()
                    + MaintenanceActivity::query()->where('status', MaintenanceActivity::STATUS_WAITING_VALIDATION)->count()
                : 0,
            'pending_approvals' => fn (): array => $user && $user->canApprove()
                ? StockTransaction::query()
                    ->pending()
                    ->with(['user:id,name', 'customer:id,nama_pelanggan', 'items.item'])
                    ->orderByDesc('id')
                    ->limit(8)
                    ->get()
                    ->map(fn ($t) => [
                        'id' => $t->id,
                        'reference' => $t->reference,
                        'direction' => $t->direction->value,
                        'direction_label' => $t->direction->label(),
                        'activity' => $t->activity->value,
                        'date' => $t->transaction_date->format('d/m/Y'),
                        'created_at_human' => $t->created_at?->diffForHumans() ?? '',
                        'user_name' => $t->user?->name ?? 'Teknisi',
                        'customer_name' => $t->customer?->nama_pelanggan,
                        'items_count' => $t->items->count(),
                        'summary' => $t->items->map(fn ($i) => "{$i->quantity}x {$i->item->name}")->join(', '),
                    ])
                    ->toArray()
                : [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
