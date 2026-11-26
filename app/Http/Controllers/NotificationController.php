<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationService $notificationService): JsonResponse
    {
        $data = $notificationService->getNotificationsForUser($request->user());

        return response()->json($data);
    }

    public function markAsRead(Request $request, NotificationService $notificationService): RedirectResponse|JsonResponse
    {
        $notificationService->markAsRead($request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back();
    }
}
