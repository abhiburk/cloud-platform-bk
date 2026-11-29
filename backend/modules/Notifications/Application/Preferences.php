<?php

declare(strict_types=1);

namespace Modules\Notifications\Application;

use Illuminate\Validation\ValidationException;
use Modules\Notifications\Domain\Models\NotificationPreference;
use Modules\Notifications\Domain\TemplateCatalog;

/** Per-user channels per category; everything on by default; account and security messages always arrive. */
final class Preferences
{
    /** Kind prefix → category. */
    private const CATEGORY_OF = ['account' => 'account', 'order' => 'orders', 'resource' => 'lifecycle', 'usage' => 'usage', 'ticket' => 'support', 'announcement' => 'announcements'];

    public static function categoryOf(string $kind): string
    {
        return self::CATEGORY_OF[strtok($kind, '.') ?: $kind] ?? 'announcements';
    }

    /** @return array{portal: bool, email: bool} */
    public static function for(string $portalUserId, string $category): array
    {
        if (in_array($category, TemplateCatalog::MANDATORY, true)) {
            return ['portal' => true, 'email' => true];
        }
        $row = NotificationPreference::query()->where('portal_user_id', $portalUserId)->where('category', $category)->first();

        return ['portal' => $row->portal ?? true, 'email' => $row->email ?? true];
    }

    /** @return list<array{category: string, label: string, portal: bool, email: bool, mandatory: bool}> */
    public static function all(string $portalUserId): array
    {
        $result = [];
        foreach (TemplateCatalog::CATEGORIES as $category => $label) {
            $result[] = ['category' => $category, 'label' => $label, ...self::for($portalUserId, $category), 'mandatory' => in_array($category, TemplateCatalog::MANDATORY, true)];
        }

        return $result;
    }

    /** @param  list<array{category?: mixed, portal?: mixed, email?: mixed}>  $items */
    public static function save(string $portalUserId, array $items): void
    {
        foreach ($items as $item) {
            $category = is_string($item['category'] ?? null) ? $item['category'] : '';
            if (! isset(TemplateCatalog::CATEGORIES[$category])) {
                throw ValidationException::withMessages(['preferences' => "Unknown category {$category}."]);
            }
            if (in_array($category, TemplateCatalog::MANDATORY, true)) {
                continue; // security messages cannot be switched off
            }
            NotificationPreference::query()->updateOrCreate(['portal_user_id' => $portalUserId, 'category' => $category],
                ['portal' => (bool) ($item['portal'] ?? true), 'email' => (bool) ($item['email'] ?? true)]);
        }
    }
}
