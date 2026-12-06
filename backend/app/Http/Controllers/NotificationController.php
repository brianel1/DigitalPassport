<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(['filter' => ['nullable', 'in:all,unread'], 'page' => ['nullable', 'integer', 'min:1']]);
        $user = $request->user();
        $page = ($validated['filter'] ?? 'all') === 'unread' ? $user->unreadNotifications()->paginate(15) : $user->notifications()->paginate(15);
        return response()->json([
            'data' => collect($page->items())->map(fn (DatabaseNotification $n) => $this->data($n)),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total(), 'unread' => $user->unreadNotifications()->count()],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'latest' => $user->notifications()->limit(8)->get()->map(fn (DatabaseNotification $n) => $this->data($n)),
            'emailNotifications' => (bool) $user->email_notifications,
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();
        return response()->json(['unread' => $request->user()->unreadNotifications()->count()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);
        return response()->json(['unread' => 0]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->delete();
        return response()->json(['unread' => $request->user()->unreadNotifications()->count()]);
    }

    public function preferences(Request $request): JsonResponse
    {
        $validated = $request->validate(['email_notifications' => ['required', 'boolean']]);
        $request->user()->update(['email_notifications' => $validated['email_notifications']]);
        return response()->json(['emailNotifications' => (bool) $validated['email_notifications']]);
    }

    /** Public connection details for the browser (the app key is not a secret). */
    public function realtime(): JsonResponse
    {
        $enabled = config('broadcasting.default') === 'reverb' && filled(config('broadcasting.connections.reverb.key'));
        return response()->json($enabled ? [
            'enabled' => true,
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => config('broadcasting.connections.reverb.options.host') ?: 'localhost',
            'port' => (int) config('broadcasting.connections.reverb.options.port'),
            'scheme' => config('broadcasting.connections.reverb.options.scheme'),
        ] : ['enabled' => false]);
    }

    private function data(DatabaseNotification $n): array
    {
        return [...$n->data, 'id' => $n->id, 'readAt' => $n->read_at?->toISOString(), 'createdAt' => $n->created_at?->toISOString()];
    }
}
