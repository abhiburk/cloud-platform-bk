<?php

declare(strict_types=1);

namespace Modules\Notifications\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Notifications\Application\Preferences;
use Modules\Shared\Domain\Scalar;

/** The signed-in portal user's notification channels per category. */
final class PreferenceController
{
    /**
     * Get my notification preferences.
     *
     * Per category: in the portal and/or by email. `account` (security) cannot be switched off.
     *
     * @response array{data: list<array{category: string, label: string, portal: bool, email: bool, mandatory: bool}>}
     */
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => Preferences::all(self::userId($request))]);
    }

    /** Change my notification preferences. */
    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'preferences' => ['required', 'array', 'max:20'],
            'preferences.*.category' => ['required', 'string', 'max:30'],
            'preferences.*.portal' => ['required', 'boolean'],
            'preferences.*.email' => ['required', 'boolean'],
        ]);
        /** @var list<array{category?: mixed, portal?: mixed, email?: mixed}> $items */
        $items = array_values(array_filter((array) $request->input('preferences'), 'is_array'));
        Preferences::save(self::userId($request), $items);

        return new JsonResponse(['data' => Preferences::all(self::userId($request))]);
    }

    private static function userId(Request $request): string
    {
        $user = $request->user();
        abort_unless($user instanceof Model && $user->getTable() === 'portal_users', 403);

        return Scalar::string($user->getKey());
    }
}
