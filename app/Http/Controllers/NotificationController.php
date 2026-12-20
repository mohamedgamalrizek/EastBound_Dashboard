<?php

namespace App\Http\Controllers;

use App\Actions\NotificationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public const CATEGORIES = ['leads', 'sales', 'finance', 'operations', 'b2b', 'access', 'system'];

    public function index(Request $request): Response
    {
        abort_if($request->user()->usesB2bStaffPortal(), 403);

        return Inertia::render('Notifications');
    }

    public function feed(Request $request, NotificationAccess $access): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['all', 'unread', 'read'])],
            'category' => ['sometimes', 'nullable', Rule::in(self::CATEGORIES)],
            'page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:30',
        ]);
        $visible = $access->visible($request->user());
        $unread = (clone $visible)->whereNull('read_at')->count();
        $total = (clone $visible)->count();
        if (($data['status'] ?? 'all') === 'unread') {
            $visible->whereNull('read_at');
        } elseif (($data['status'] ?? 'all') === 'read') {
            $visible->whereNotNull('read_at');
        }
        if (! empty($data['category'])) {
            $visible->where('data->category', $data['category']);
        }
        $items = $visible->reorder()->orderByDesc('created_at')->orderByDesc('id')->paginate($data['per_page'] ?? 20)
            ->through(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id, 'title' => $notification->data['title'], 'body' => $notification->data['body'],
                'category' => $notification->data['category'], 'tone' => $notification->data['tone'], 'actor' => $notification->data['actor'],
                'created_at' => $notification->created_at->toIso8601String(), 'read_at' => $notification->read_at?->toIso8601String(),
                'url' => route('notifications.open', $notification->id, false),
            ]);

        return response()->json(['items' => $items, 'unread' => $unread, 'total' => $total])->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $request, string $notification, NotificationAccess $access): JsonResponse
    {
        $data = $request->validate(['read' => 'required|boolean']);
        $record = $access->visible($request->user())->whereKey($notification)->firstOrFail();
        if ($data['read']) {
            $record->markAsRead();
        } else {
            $record->markAsUnread();
        }

        return response()->json(['message' => $data['read'] ? 'Marked as read.' : 'Marked as unread.'])->header('Cache-Control', 'no-store, private');
    }

    public function readAll(Request $request, NotificationAccess $access): JsonResponse
    {
        $access->visible($request->user())->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'All visible notifications marked as read.'])->header('Cache-Control', 'no-store, private');
    }

    public function open(Request $request, string $notification, NotificationAccess $access): RedirectResponse
    {
        $record = $access->visible($request->user())->whereKey($notification)->firstOrFail();

        return redirect()->to($access->url($request->user(), $record->data));
    }
}
