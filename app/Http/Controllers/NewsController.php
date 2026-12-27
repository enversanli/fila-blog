<?php

namespace App\Http\Controllers;

use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\NewsRedirect;
use App\Services\News\NewsSeo;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class NewsController extends Controller
{
    private const PER_PAGE = 12;

    public function index()
    {
        return view('news.index', [
            'articles'   => NewsArticle::live()->with('category')->latest('published_at')->orderByDesc('id')->paginate(self::PER_PAGE),
            'categories' => $this->categories(),
            'category'   => null,
        ]);
    }

    public function category(NewsCategory $category)
    {
        $articles = $category->articles()->live()->with('category')->latest('published_at')->orderByDesc('id')->paginate(self::PER_PAGE);
        // An empty page would only be a thin page for search engines
        abort_if($articles->isEmpty(), 404);

        return view('news.index', ['articles' => $articles, 'categories' => $this->categories(), 'category' => $category]);
    }

    /** An old slug redirects, an article that was removed answers with 410 and an unknown one with 404. */
    public function show(string $slug, NewsSeo $seo)
    {
        $article = NewsArticle::withTrashed()->with(['category', 'tags'])->where('slug', $slug)->first();

        if (! $article) {
            $target = NewsRedirect::with('article')->where('slug', $slug)->first()?->article;
            abort_unless($target?->isLive(), Response::HTTP_NOT_FOUND);

            return redirect()->route('news.show', $target->slug, Response::HTTP_MOVED_PERMANENTLY);
        }

        // Only an article that was public can be gone. A draft was never there.
        $wasPublic = $article->published_at?->lte(now()) && ($article->trashed() || $article->status === NewsArticle::ARCHIVED);
        abort_if($wasPublic, Response::HTTP_GONE);
        abort_unless(! $article->trashed() && $article->isLive(), Response::HTTP_NOT_FOUND);

        // Without touching updated_at
        DB::table('news_articles')->where('id', $article->id)->increment('read_count');

        return view('news.show', [
            'article' => $article,
            'jsonLd'  => $seo->jsonLd($article),
            'related' => $this->related($article),
        ]);
    }

    /** Categories with public news */
    private function categories()
    {
        return NewsCategory::whereHas('articles', fn ($q) => $q->live())->orderBy('sort_order')->get();
    }

    /** Shared tags first, then the same category, newest first */
    private function related(NewsArticle $article)
    {
        $tags = $article->tags->pluck('id');

        return NewsArticle::live()->with('category')
            ->whereKeyNot($article->id)
            ->where(fn ($q) => $q
                ->where('news_category_id', $article->news_category_id)
                ->orWhereHas('tags', fn ($q) => $q->whereIn('news_tags.id', $tags)))
            ->withCount(['tags as shared_tags' => fn ($q) => $q->whereIn('news_tags.id', $tags)])
            ->orderByDesc('shared_tags')
            ->latest('published_at')
            ->limit(3)
            ->get();
    }
}
