<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InAppNotification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = InAppNotification::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (InAppNotification $notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->title,
                'body' => $notification->body,
                'read_at' => optional($notification->read_at)?->toIso8601String(),
                'created_at' => optional($notification->created_at)?->toIso8601String(),
                'channel' => 'in_app',
                'payload' => $notification->payload,
            ])
            ->values();

        return ApiResponse::success($items);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $notification = InAppNotification::query()
            ->whereKey($id)
            ->where('user_id', $request->user()->id)
            ->first();
        if ($notification === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $notification->forceFill(['read_at' => now()])->save();

        return ApiResponse::success([
            'id' => $notification->id,
            'read_at' => optional($notification->read_at)?->toIso8601String(),
        ]);
    }
}
