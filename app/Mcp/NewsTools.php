<?php

namespace App\Mcp;

use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\NewsRedirect;
use App\Models\NewsTag;
use App\Services\News\NewsAudit;
use App\Services\News\NewsSeo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** News. The rules (clean HTML, no incomplete public article, redirects) are in the NewsArticle model. */
class NewsTools extends ToolSet
{
    protected const READ_ONLY = ['news_list', 'news_get', 'news_lookup'];

    protected const DESTRUCTIVE = ['news_update', 'news_unpublish', 'news_delete', 'news_category_save'];

    /** Fields that go into the table as they are */
    private const DIRECT_FIELDS = [
        'title', 'summary', 'answer', 'content', 'key_points', 'faq', 'sources', 'entities', 'author_name', 'city',
        'image_alt', 'image_caption', 'image_credit', 'focus_keyword', 'meta_title', 'meta_description',
        'correction_note', 'noindex', 'is_featured', 'is_breaking',
    ];

    public function __construct(private NewsAudit $audit, private ImageStore $images) {}

    protected function definitions(): array
    {
        $id     = $this->integer('News ID', 'required|integer|min:1');
        $fields = [
            'slug'             => $this->string('Short address without dates or filler words, up to 80 characters, with the focus keyword. After a change, the old address redirects'),
            'category'         => $this->string('Category slug from news_lookup'),
            'city'             => $this->string('City, only when the news is about one city', 'sometimes|nullable|string|max:100'),
            'summary'          => $this->string('Intro under the title, 1 or 2 sentences, plain text', 'sometimes|nullable|string|max:500'),
            'answer'           => $this->string('Direct answer in 25 to 60 words, plain text: what happened, where, when, who is affected. Must make sense on its own, AI assistants quote it', 'sometimes|nullable|string|max:1000'),
            'content'          => $this->string('Text as HTML: p, h2, h3, strong, em, ul, ol, li, a, blockquote, table, figure, img. No h1. 250 words or more, h2 subheadings, exact dates and numbers, at least one link to a page of almanyadayiz.de. In our own words, never copied from a source', 'sometimes|nullable|string|max:400000'),
            'key_points'       => $this->list('3 to 5 facts, plain text', 500),
            'faq'              => $this->rows('2 to 5 questions that readers really ask, with short plain text answers', ['question' => 'required|string|max:300', 'answer' => 'required|string|max:2000']),
            'sources'          => $this->rows('Pages that were really read: publisher, exact address, title of the page. At least one, better two. Official sources first', ['name' => 'required|string|max:255', 'url' => 'required|url:http,https|max:2000', 'title' => 'sometimes|nullable|string|max:500']),
            'entities'         => $this->rows('People, authorities, places and laws in the news. The first one is the main subject. url: Wikipedia or official page, leave out when not sure', ['name' => 'required|string|max:255', 'type' => 'sometimes|nullable|in:' . implode(',', NewsArticle::ENTITY_TYPES), 'url' => 'sometimes|nullable|url:http,https|max:2000']),
            'tags'             => $this->list('Tag names, replaces all tags. Reuse the tags of news_lookup, new names are created', 100),
            'author_name'      => $this->string('Only a real person named by the user. Empty means Almanyadayız'),
            'image_url'        => $this->string('https address of an image (jpg, png, webp, gif, up to 10 MB), 1200 px wide or more. Only images that may be used. The url of a file from the berlindeyiz media library works too. Empty text removes the image', 'sometimes|nullable|string|max:2000'),
            'image_alt'        => $this->string('What the image shows, in Turkish'),
            'image_caption'    => $this->string('Caption under the image', 'sometimes|nullable|string|max:500'),
            'image_credit'     => $this->string('Photographer or rights holder'),
            'focus_keyword'    => $this->string('The search phrase this news should rank for. Use it in title, meta_description, slug and the first 100 words'),
            'meta_title'       => $this->string('30 to 60 characters, without "| Almanyadayız"'),
            'meta_description' => $this->string('140 to 155 characters', 'sometimes|nullable|string|max:500'),
            'noindex'          => $this->boolean('true hides the news from search engines'),
            'is_featured'      => $this->boolean('Show first on the home page'),
            'is_breaking'      => $this->boolean('Breaking news'),
        ];

        return [
            'news_list' => ['List the news of almanyadayiz.de, newest first, INCLUDING drafts. Search here before creating news, so that the same news is not written twice.', [
                'state'        => $this->enum('Only this state', ['draft', 'scheduled', 'published', 'archived']),
                'category'     => $this->string('Category slug'),
                'tag'          => $this->string('Tag name'),
                'search'       => $this->string('Search in titles'),
                'deleted_only' => $this->boolean('Show the trash'),
                'per_page'     => $this->integer('Default 20, up to 100', 'sometimes|integer|between:1,100'),
                'page'         => $this->integer('Page number'),
            ]],
            'news_get'    => ['Get one news article with its full text and its SEO check (score, errors that block publishing, warnings).', ['id' => $id]],
            'news_lookup' => ['Get the news categories and tags. Use this before creating news.', []],
            'news_create' => ['Create a news article in Turkish as a DRAFT. It is not public until news_publish. Only write facts that the sources confirm. The answer contains an SEO check: fix its errors and warnings with news_update. News with a source that is already used is rejected.', [
                'title'           => $this->string('Turkish headline, up to 110 characters, factual, no clickbait', 'required|string|max:255'),
                ...$fields,
                'allow_duplicate' => $this->boolean('Create it although a source is already used in other news'),
            ]],
            'news_update' => ['Update a news article. Only the fields that are sent change, empty text empties a field, lists are replaced as a whole. Changes to public news are visible at once.', [
                'id'              => $id,
                'title'           => $this->string('Turkish headline', 'sometimes|string|max:255'),
                ...$fields,
                'correction_note' => $this->string('Note for readers when a mistake was corrected', 'sometimes|nullable|string|max:2000'),
            ]],
            'news_publish' => ['Make a news article PUBLIC, now or at a later time. Only when the user asked for it. Refused when title, category, summary, answer, content or sources are missing.', [
                'id'           => $id,
                'published_at' => $this->string('Leave out to publish now. A later time schedules it: YYYY-MM-DD HH:MM in Berlin time', 'sometimes|nullable|date'),
            ]],
            'news_unpublish' => ['Take a public or scheduled news article offline. Only when the user asked for it.', [
                'id' => $id,
                'to' => $this->enum('draft (default) to work on it again, archived to remove it for good (search engines get 410 Gone)', ['draft', 'archived']),
            ]],
            'news_delete'  => ['Move a news article to the trash. news_restore brings it back. Public news must be unpublished first.', ['id' => $id]],
            'news_restore' => ['Bring a news article back from the trash as a draft.', ['id' => $id]],
            'news_category_save' => ['Create a news category, or change it when an id is given. The address of an existing category never changes.', [
                'id'               => $this->integer('Category ID to change. Leave out to create'),
                'name'             => $this->string('Turkish name', 'required_without:id|string|max:255'),
                'description'      => $this->string('Intro of the category page', 'sometimes|nullable|string|max:1000'),
                'meta_title'       => $this->string('SEO title'),
                'meta_description' => $this->string('SEO description', 'sometimes|nullable|string|max:500'),
                'sort_order'       => [['type' => 'integer', 'minimum' => 0, 'description' => 'Lower numbers come first'], 'sometimes|integer|min:0'],
            ]],
        ];
    }

    protected function newsList(array $data): array
    {
        $query = NewsArticle::with(['category', 'tags']);
        if ($data['deleted_only'] ?? false) {
            $query->onlyTrashed();
        }
        match ($data['state'] ?? null) {
            'draft', 'archived' => $query->where('status', $data['state']),
            'published'         => $query->live(),
            'scheduled'         => $query->where('status', NewsArticle::PUBLISHED)->where('published_at', '>', now()),
            default             => null,
        };
        if (filled($data['category'] ?? null)) {
            $query->where('news_category_id', $this->category($data['category'])->id);
        }
        if (filled($data['tag'] ?? null)) {
            $query->whereHas('tags', fn ($q) => $q->where('slug', Str::slug($data['tag'])));
        }
        if (filled($data['search'] ?? null)) {
            $query->where(fn ($q) => $q
                ->where('title', 'like', '%' . $data['search'] . '%')
                ->orWhere('slug', 'like', '%' . Str::slug($data['search']) . '%'));
        }
        $articles = $query->latest()->orderByDesc('id')->paginate($data['per_page'] ?? 20, page: $data['page'] ?? 1);

        return [
            'data' => $articles->map(fn (NewsArticle $a) => $this->format($a))->all(),
            'meta' => ['total' => $articles->total(), 'current_page' => $articles->currentPage(), 'last_page' => $articles->lastPage()],
        ];
    }

    protected function newsGet(array $data): array
    {
        $article = NewsArticle::withTrashed()->with(['category', 'tags', 'redirects'])->find($data['id'])
            ?? throw new ToolException("News #{$data['id']} not found.");

        return ['data' => $this->format($article, detailed: true), 'audit' => $this->audit->run($article)];
    }

    protected function newsLookup(): array
    {
        return [
            'categories' => NewsCategory::withCount('articles')->orderBy('sort_order')->get()->map->only(['id', 'name', 'slug', 'description', 'articles_count'])->all(),
            'tags'       => NewsTag::withCount('articles')->orderBy('name')->get()->map->only(['name', 'slug', 'articles_count'])->all(),
        ];
    }

    protected function newsCreate(array $data): array
    {
        if (! ($data['allow_duplicate'] ?? false) && $existing = $this->findSameSource($data['sources'] ?? [])) {
            throw new ToolException("A source of this news is already used in #{$existing->id} \"{$existing->title}\" ({$existing->state()}). Update that one, or send allow_duplicate=true if this is different news. No news was created.");
        }

        return $this->save(new NewsArticle, $data, 'News created as a draft, not public.');
    }

    protected function newsUpdate(array $data): array
    {
        return $this->save($this->find($data['id']), $data, 'News updated.');
    }

    protected function newsPublish(array $data): array
    {
        $article = $this->find($data['id']);
        $article->publish(filled($data['published_at'] ?? null)
            ? CarbonImmutable::parse($data['published_at'], config('news.timezone'))->setTimezone(config('app.timezone'))
            : null);

        return $this->saved($article, $article->isLive() ? 'News is public.' : 'News is scheduled for ' . NewsSeo::date($article->published_at) . '.');
    }

    protected function newsUnpublish(array $data): array
    {
        $article = $this->find($data['id']);
        $article->update(['status' => $data['to'] ?? NewsArticle::DRAFT]);

        return $this->saved($article, "News is no longer public ({$article->status}).");
    }

    protected function newsDelete(array $data): array
    {
        $article = $this->find($data['id']);
        if ($article->isLive()) {
            throw new ToolException("News #{$article->id} \"{$article->title}\" is public. Unpublish it first. Nothing was changed.");
        }
        $article->delete();

        return ['message' => "News #{$article->id} \"{$article->title}\" is in the trash. news_restore brings it back."];
    }

    protected function newsRestore(array $data): array
    {
        $article         = NewsArticle::onlyTrashed()->find($data['id']) ?? throw new ToolException("News #{$data['id']} is not in the trash.");
        $article->status = NewsArticle::DRAFT;
        $article->restore();

        return $this->saved($article, 'News restored as a draft.');
    }

    protected function newsCategorySave(array $data): array
    {
        $category = isset($data['id']) ? (NewsCategory::find($data['id']) ?? throw new ToolException("Category #{$data['id']} not found.")) : new NewsCategory;
        $category->fill(array_diff_key($data, ['id' => 1]));
        if (! $category->exists) {
            $category->slug = Str::slug($data['name']);
            if ($category->slug === '' || NewsCategory::where('slug', $category->slug)->exists()) {
                throw new ToolException("Category '{$data['name']}' exists already or its name is not valid. Nothing was changed.");
            }
        }
        $category->save();

        return ['message' => $category->wasRecentlyCreated ? 'Category created.' : 'Category updated.', 'data' => $category->fresh()->only(['id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'sort_order'])];
    }

    protected function find(int $id): NewsArticle
    {
        return NewsArticle::find($id) ?? throw new ToolException("News #{$id} not found. See news_list.");
    }

    protected function category(string $value): NewsCategory
    {
        return NewsCategory::where('slug', Str::slug($value))->orWhere('name', $value)->first()
            ?? throw new ToolException("Category '{$value}' not found, see news_lookup. Nothing was changed.");
    }

    protected function save(NewsArticle $article, array $data, string $message): array
    {
        $article->fill(array_intersect_key($data, array_flip(self::DIRECT_FIELDS)));
        if (array_key_exists('category', $data)) {
            $article->news_category_id = filled($data['category']) ? $this->category($data['category'])->id : null;
        }

        if (! $article->exists || filled($data['slug'] ?? null)) {
            $slug = Str::slug(($data['slug'] ?? '') ?: $data['title']);
            // "feed.xml" and "kategori" are addresses of the site itself
            if ($slug === '' || $slug === 'kategori') {
                throw new ToolException('The slug is not valid. Nothing was changed.');
            }
            $owner = NewsArticle::withTrashed()->where('slug', $slug)->whereKeyNot($article->id ?? 0)->first()
                ?? NewsRedirect::where('slug', $slug)->where('news_article_id', '!=', $article->id ?? 0)->first()?->article()->withTrashed()->first();
            if ($owner) {
                throw new ToolException("Slug '{$slug}' is or was the address of #{$owner->id} \"{$owner->title}\"" . ($owner->trashed() ? ', in the trash' : '') . '. Nothing was changed.');
            }
            $article->slug = $slug;
        }

        if (filled($data['image_url'] ?? null)) {
            $old            = $article->image;
            $article->image = $this->images->fromUrl($data['image_url'], 'public', 'news', $article->title, [1920, 1920])['path'];
            // The alt text and credit of the old image are wrong for the new one
            if ($old && $old !== $article->image) {
                foreach (['image_alt', 'image_caption', 'image_credit'] as $field) {
                    $article->{$field} = $data[$field] ?? null;
                }
            }
        } elseif (array_key_exists('image_url', $data)) {
            $article->image = null;
        }

        $article->save();
        if (array_key_exists('tags', $data)) {
            $article->tags()->sync(NewsTag::idsFor($data['tags']));
        }

        return $this->saved($article, $message);
    }

    /** The same source link in the last 90 days most likely means the same news. */
    protected function findSameSource(array $sources): ?NewsArticle
    {
        $key  = fn (?string $url) => rtrim(preg_replace('#^https?://(www\.)?|[?\#].*$#i', '', (string) $url), '/');
        $urls = array_filter(array_map(fn ($s) => $key($s['url'] ?? null), $sources));

        return $urls ? NewsArticle::where('created_at', '>=', now()->subDays(90))
            ->get(['id', 'title', 'status', 'published_at', 'sources'])
            ->first(fn (NewsArticle $a) => array_intersect($urls, array_map(fn ($s) => $key($s['url'] ?? null), $a->sources ?? []))) : null;
    }

    protected function saved(NewsArticle $article, string $message): array
    {
        $article = $article->fresh(['category', 'tags']);

        return ['message' => $message, 'data' => $this->format($article), 'audit' => $this->audit->run($article)];
    }

    protected function format(NewsArticle $a, bool $detailed = false): array
    {
        $data = [
            'id'           => $a->id,
            'title'        => $a->title,
            'url'          => $a->publicUrl(),
            'state'        => $a->trashed() ? 'deleted' : $a->state(),
            'category'     => $a->category?->name,
            'city'         => $a->city,
            'tags'         => $a->tags->pluck('name')->all(),
            'has_image'    => filled($a->image),
            'word_count'   => $a->word_count,
            'read_count'   => $a->read_count,
            'published_at' => NewsSeo::date($a->published_at),
            'modified_at'  => NewsSeo::date($a->modified_at),
        ];

        return $detailed ? $data + $a->only([
            'slug', 'summary', 'answer', 'content', 'key_points', 'faq', 'sources', 'entities', 'author_name',
            'image_width', 'image_height', 'image_alt', 'image_caption', 'image_credit',
            'focus_keyword', 'meta_title', 'meta_description', 'noindex', 'is_featured', 'is_breaking', 'correction_note',
        ]) + ['image' => $a->imageUrl(), 'old_slugs' => $a->redirects->pluck('slug')->all()] : $data;
    }
}
