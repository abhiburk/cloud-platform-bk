<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Modules\Identity\Domain\Models\PortalNotification;
use Modules\Identity\Domain\Models\PortalUser;

/** The signed-in user's own notifications (Phase 16). */
final class NotificationController
{
    /**
     * List my notifications.
     *
     * The 50 newest, with the number unread.
     *
     * @response array{data: list<array{id: string, object: 'notification', customer_id: string, kind: string, title: string, body: string|null, link: string|null, read: bool, created_at: string}>, meta: array{unread: int}}
     */
    public function index(Request $request): JsonResponse
    {
        $user = self::user($request);
        $items = PortalNotification::query()->where('portal_user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get();

        return new JsonResponse([
            'data' => array_values($items->map(static fn (PortalNotification $n): array => [
                'id' => $n->id, 'object' => 'notification', 'customer_id' => $n->customer_id, 'kind' => $n->kind, 'title' => $n->title,
                'body' => $n->body, 'link' => $n->link, 'read' => $n->read_at !== null, 'created_at' => $n->created_at->toIso8601ZuluString(),
            ])->all()),
            'meta' => ['unread' => PortalNotification::query()->where('portal_user_id', $user->id)->whereNull('read_at')->count()],
        ]);
    }

    /** Mark a notification read. */
    public function read(Request $request, string $notification): JsonResponse
    {
        $updated = PortalNotification::query()->whereKey($notification)->where('portal_user_id', self::user($request)->id)->update(['read_at' => Date::now()]);
        abort_if($updated === 0, 404);

        return new JsonResponse(['data' => ['id' => $notification, 'read' => true]]);
    }

    /** Mark all my notifications read. */
    public function readAll(Request $request): JsonResponse
    {
        PortalNotification::query()->where('portal_user_id', self::user($request)->id)->whereNull('read_at')->update(['read_at' => Date::now()]);

        return new JsonResponse(['data' => ['unread' => 0]]);
    }

    private static function user(Request $request): PortalUser
    {
        $user = $request->user();
        abort_unless($user instanceof PortalUser, 403);

        return $user;
    }
}
