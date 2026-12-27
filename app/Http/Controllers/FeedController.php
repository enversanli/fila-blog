<?php

namespace App\Http\Controllers;

use App\Models\ExternalEvent;
use App\Models\NewsArticle;
use App\Models\Post;
use App\Support\Seo;
use Carbon\Carbon;
use Firefly\FilamentBlog\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Sitemaps, RSS feeds and llms.txt. All are made from the database, nothing has to be generated. */
class FeedController extends Controller
{
    private const CACHE_SECONDS = 600;

    public function sitemap()
    {
        $urls = Cache::remember('sitemap', self::CACHE_SECONDS, function () {
            $posts = Post::published()->get(['id', 'slug', 'published_at', 'updated_at']);
            $news  = NewsArticle::live()->where('noindex', false)->with('category')->latest('published_at')->get();

            return [
                ...array_map(fn (string $path) => [Seo::url($path), null], ['/', 'blog', 'tum-icerikler', 'etkinlikler', 'iletisim', 'impressum']),
                ...$posts->map(fn (Post $p) => [Seo::url('blog/' . $p->slug), Seo::date($p->updated_at?->gt($p->published_at) ? $p->updated_at : $p->published_at)]),
                ...Category::whereHas('posts', fn ($q) => $q->where('status', 'published'))->pluck('slug')->map(fn (string $slug) => [Seo::url('kategoriler/' . $slug), null]),
                ...($news->isNotEmpty() ? [[Seo::url('haberler'), Seo::date($news->first()->published_at)]] : []),
                ...$news->pluck('category')->filter()->unique('id')->map(fn ($c) => [$c->publicUrl(), null]),
                ...$news->map(fn (NewsArticle $a) => [$a->publicUrl(), Seo::date($a->modified_at ?? $a->published_at)]),
                ...$this->eventUrls(),
            ];
        });

        return response()->view('feeds.sitemap', ['urls' => $urls])->header('Content-Type', 'application/xml');
    }

    /** Google News only wants the news of the last two days */
    public function newsSitemap()
    {
        $articles = NewsArticle::live()->where('noindex', false)->where('published_at', '>=', now()->subDays(2))->latest('published_at')->limit(1000)->get();

        return response()->view('feeds.news-sitemap', ['articles' => $articles])->header('Content-Type', 'application/xml');
    }

    public function posts()
    {
        $items = Post::published()->with('seoDetail')->limit(30)->get()->map(fn (Post $p) => [
            'title' => $p->title, 'url' => Seo::url('blog/' . $p->slug), 'text' => $p->seoDetail?->description ?: $p->sub_title, 'date' => $p->published_at,
        ]);

        return $this->rss($items, config('site.name') . ' Yazıları', route('feed.posts'), Seo::url('blog'));
    }

    public function news()
    {
        $items = NewsArticle::live()->latest('published_at')->limit(30)->get()->map(fn (NewsArticle $a) => [
            'title' => $a->title, 'url' => $a->publicUrl(), 'text' => $a->summary, 'date' => $a->published_at,
        ]);

        return $this->rss($items, config('site.name') . ' Haberler', route('feed.news'), Seo::url('haberler'));
    }

    /** Short guide to the site for AI assistants, see llmstxt.org */
    public function llms()
    {
        return response()->view('feeds.llms', [
            'posts'  => Post::published()->with('seoDetail')->limit(50)->get(),
            'news'   => NewsArticle::live()->where('noindex', false)->latest('published_at')->limit(30)->get(),
        ])->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /** Events in Berlin have their page on berlindeyiz.de. The sitemap still works when the events database does not. */
    private function eventUrls(): array
    {
        try {
            return ExternalEvent::approved()->where('type_id', 1)
                ->whereHas('city', fn ($q) => $q->where('slug', '!=', 'berlin'))
                ->whereNotNull('slug')->where('slug', '!=', '')
                ->latest('date_from')->limit(5000)->get(['slug', 'updated_at'])
                ->map(fn (ExternalEvent $e) => [Seo::url('etkinlikler/' . $e->slug), $e->updated_at ? Seo::date(Carbon::parse($e->updated_at)) : null])
                ->all();
        } catch (Throwable $e) {
            Log::warning('Sitemap without events', ['error' => $e->getMessage()]);

            return [];
        }
    }

    private function rss(Collection $items, string $title, string $self, string $link)
    {
        return response()->view('feeds.rss', compact('items', 'title', 'self', 'link'))->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }
}
