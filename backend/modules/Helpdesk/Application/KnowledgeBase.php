<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Helpdesk\Domain\Models\KbArticle;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Knowledge base: sanitised articles, visibility (public / customers), PostgreSQL full-text search. */
final class KnowledgeBase
{
    public static function sanitize(string $html): string
    {
        $config = (new HtmlSanitizerConfig)->allowSafeElements()->allowLinkSchemes(['https', 'http', 'mailto'])->allowMediaSchemes(['https'])
            ->allowRelativeLinks()->allowAttribute('href', ['a'])->allowAttribute('src', ['img'])->allowAttribute('alt', ['img'])->withMaxInputLength(200_000);

        return (new HtmlSanitizer($config))->sanitize($html);
    }

    public static function slug(string $title, ?string $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($title) ?: 'article', 200, '');
        $slug = $base;
        for ($i = 2; KbArticle::query()->where('slug', $slug)->when($ignoreId, static fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** @return Builder<KbArticle> published articles the reader may see, best matches first when searching */
    public static function visible(bool $customer, ?string $search = null, ?string $categoryId = null): Builder
    {
        $query = KbArticle::query()->where('published', true)->whereIn('visibility', $customer ? ['public', 'customers'] : ['public'])
            ->when($categoryId, static fn ($q) => $q->where('category_id', $categoryId));
        $search = trim((string) $search);
        if ($search !== '') {
            $query->whereRaw("search @@ plainto_tsquery('simple', ?)", [$search])
                ->orderByRaw("ts_rank(search, plainto_tsquery('simple', ?)) DESC", [$search]);
        }

        return $query->orderBy('title');
    }
}
