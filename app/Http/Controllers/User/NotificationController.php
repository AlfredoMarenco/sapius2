<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Support\NotificationFormatter;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function getNotifications(Request $request)
    {
        $user = $request->user();

        $notifications = $user->notifications()->take(50)->get()->map(function ($notif) {
            return NotificationFormatter::format($notif);
        });

        return response()->json([
            'success' => true,
            'data' => $notifications,
            'unread_count' => $user->unreadNotifications->count(),
        ]);
    }

    public function markAsRead(Request $request, $id)
    {
        $user = $request->user();
        $notification = $user->notifications()->find($id);

        if ($notification) {
            $notification->markAsRead();

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false], 404);
    }

    public function markAllAsRead(Request $request)
    {
        $user = $request->user();
        $user->unreadNotifications->markAsRead();

        return response()->json(['success' => true]);
    }

    public function deleteNotification(Request $request, $id)
    {
        $user = $request->user();
        $notification = $user->notifications()->find($id);

        if ($notification) {
            $notification->delete();

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false], 404);
    }

    public function deleteAllNotifications(Request $request)
    {
        $user = $request->user();
        $user->notifications()->delete();

        return response()->json(['success' => true]);
    }
}
