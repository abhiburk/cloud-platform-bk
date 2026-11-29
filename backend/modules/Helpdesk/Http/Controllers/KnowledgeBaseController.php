<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Helpdesk\Application\KnowledgeBase;
use Modules\Helpdesk\Domain\Models\KbArticle;
use Modules\Helpdesk\Domain\Models\KbCategory;

/** Knowledge base: public articles for everyone, customers-only articles for signed-in portal users. */
final class KnowledgeBaseController
{
    /**
     * Search help articles.
     *
     * `q` searches title and text (full-text); `category` filters. Without sign-in only public articles.
     *
     * @unauthenticated
     *
     * @response array{data: array{categories: list<array{id: string, name: string, slug: string}>, articles: list<array{id: string, slug: string, title: string, category_id: string|null, excerpt: string, updated_at: string}>}}
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:200'], 'category' => ['nullable', 'uuid']]);
        $articles = KnowledgeBase::visible(self::customer($request), $request->string('q')->toString(), $request->filled('category') ? $request->string('category')->toString() : null)->limit(50)->get();

        return new JsonResponse(['data' => [
            'categories' => array_values(KbCategory::query()->orderBy('sort')->orderBy('name')->get()->map(static fn (KbCategory $c): array => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug])->all()),
            'articles' => array_values($articles->map(static fn (KbArticle $a): array => ['id' => $a->id, 'slug' => $a->slug, 'title' => $a->title, 'category_id' => $a->category_id,
                'excerpt' => mb_substr(trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($a->body)))), 0, 200), 'updated_at' => $a->updated_at->toIso8601ZuluString()])->all()),
        ]]);
    }

    /**
     * Get a help article.
     *
     * @unauthenticated
     *
     * @response array{data: array{id: string, slug: string, title: string, body: string, category_id: string|null, updated_at: string}}
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $article = KnowledgeBase::visible(self::customer($request))->where('slug', $slug)->first() ?? abort(404);

        return new JsonResponse(['data' => ['id' => $article->id, 'slug' => $article->slug, 'title' => $article->title,
            'body' => KnowledgeBase::sanitize($article->body), 'category_id' => $article->category_id, 'updated_at' => $article->updated_at->toIso8601ZuluString()]]);
    }

    private static function customer(Request $request): bool
    {
        $user = $request->user('sanctum');

        return $user instanceof Model && $user->getTable() === 'portal_users';
    }
}
