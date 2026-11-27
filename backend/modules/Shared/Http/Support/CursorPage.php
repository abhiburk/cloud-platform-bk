<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Support;

use Closure;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Cursor pagination in the documented envelope (docs/API_STANDARDS.md §2; same as CloudBill):
 * { "data": [...], "meta": { "next_cursor": "...", "has_more": true } }
 */
final class CursorPage
{
    public const DEFAULT_LIMIT = 50;

    public const MAX_LIMIT = 200;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  ordered by `id` only: UUIDv7 ids are time-ordered and serialise exactly into
     *                                  the cursor (timestamps would lose microseconds through Carbon's string format)
     * @param  Closure(TModel): array<string, mixed>  $transform
     */
    public static function respond(Request $request, Builder $query, Closure $transform): JsonResponse
    {
        $limit = $request->query('limit', (string) self::DEFAULT_LIMIT);

        if (! is_string($limit) || preg_match('/^\d{1,3}$/D', $limit) !== 1 || (int) $limit < 1 || (int) $limit > self::MAX_LIMIT) {
            throw ValidationException::withMessages(['limit' => 'The limit must be an integer between 1 and '.self::MAX_LIMIT.'.']);
        }

        $cursor = $request->query('cursor');

        $orders = $query->getQuery()->orders ?? [];
        $first = $orders[0] ?? null;
        if (count($orders) !== 1 || ! is_array($first) || ($first['column'] ?? null) !== $query->getModel()->getKeyName()) {
            throw new \LogicException('Cursor pagination must order by the UUIDv7 primary key only.');
        }

        /** @var CursorPaginator<int, TModel> $page */
        $page = $query->cursorPaginate((int) $limit, ['*'], 'cursor', is_string($cursor) ? $cursor : null);

        $data = [];
        foreach ($page->items() as $item) {
            $data[] = $transform($item);
        }

        return new JsonResponse([
            'data' => $data,
            'meta' => [
                'next_cursor' => $page->nextCursor()?->encode(),
                'has_more' => $page->hasMorePages(),
            ],
        ]);
    }
}
