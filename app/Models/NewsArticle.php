<?php

namespace App\Models;

use App\Services\News\NewsAudit;
use App\Services\News\NewsHtml;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * A news article. The panel and MCP both write through this model, so the rules live here:
 * the HTML is sanitized, an incomplete article cannot be published and an old slug is kept as a redirect.
 */
class NewsArticle extends Model
{
    use SoftDeletes;

    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const ARCHIVED = 'archived';
    public const STATUSES = [self::DRAFT, self::PUBLISHED, self::ARCHIVED];

    public const ENTITY_TYPES = ['Person', 'Organization', 'GovernmentOrganization', 'Place', 'Event', 'Legislation', 'Thing'];

    /** A change in one of these is a new version of a published article (dateModified). */
    private const EDITORIAL_FIELDS = ['title', 'summary', 'answer', 'content', 'key_points', 'faq', 'sources', 'image', 'correction_note'];

    protected $guarded = ['id', 'read_count'];

    protected $attributes = ['status' => self::DRAFT];

    protected $casts = [
        'key_points'   => 'array',
        'faq'          => 'array',
        'sources'      => 'array',
        'entities'     => 'array',
        'noindex'      => 'boolean',
        'is_featured'  => 'boolean',
        'is_breaking'  => 'boolean',
        'published_at' => 'datetime',
        'modified_at'  => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (NewsArticle $article) {
            $article->normalize();

            if ($article->status === self::PUBLISHED) {
                $article->published_at ??= now();
                $errors = app(NewsAudit::class)->errors($article);
                if ($errors) {
                    throw ValidationException::withMessages(['status' => $errors]);
                }
                if ($article->exists && $article->wasLive() && $article->isDirty(self::EDITORIAL_FIELDS)) {
                    $article->modified_at = now();
                }
            }
        });

        static::saved(function (NewsArticle $article) {
            // The address in use is never a redirect
            NewsRedirect::where('slug', $article->slug)->delete();
        });

        static::updated(function (NewsArticle $article) {
            if ($article->wasChanged('slug') && $article->published_at) {
                NewsRedirect::updateOrCreate(['slug' => $article->getOriginal('slug')], ['news_article_id' => $article->id]);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(NewsCategory::class, 'news_category_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(NewsTag::class, 'news_article_tag');
    }

    public function redirects(): HasMany
    {
        return $this->hasMany(NewsRedirect::class);
    }

    /** Public right now: published and not scheduled for later. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', self::PUBLISHED)->where('published_at', '<=', now());
    }

    /** For the menu of every page, so a missing table (deploy before migrate) must not break the site. */
    public static function anyLive(): bool
    {
        return (bool) rescue(fn () => static::live()->exists(), false, report: false);
    }

    public function isLive(): bool
    {
        return $this->status === self::PUBLISHED && $this->published_at && $this->published_at->lte(now());
    }

    /** draft, scheduled, published or archived */
    public function state(): string
    {
        return $this->status === self::PUBLISHED && ! $this->isLive() ? 'scheduled' : $this->status;
    }

    /** Publishes now, or schedules for a later time. Throws a ValidationException when the article is incomplete. */
    public function publish(?CarbonInterface $at = null): void
    {
        $this->status = self::PUBLISHED;
        // An article that goes back online keeps its first date
        if ($at) {
            $this->published_at = $at;
        } elseif (! $this->published_at || $this->published_at->isFuture()) {
            $this->published_at = now();
        }
        $this->save();
    }

    public function publicUrl(): string
    {
        return config('news.site_url') . '/' . config('news.path') . '/' . $this->slug;
    }

    public function imageUrl(): ?string
    {
        return $this->image ? config('news.site_url') . '/storage/' . $this->image : null;
    }

    public function readingMinutes(): int
    {
        return max(1, (int) ceil($this->word_count / 200));
    }

    private function wasLive(): bool
    {
        $date = $this->getOriginal('published_at');

        return $this->getOriginal('status') === self::PUBLISHED && $date && $date->lte(now());
    }

    private function normalize(): void
    {
        if ($this->isDirty('content')) {
            $this->content    = NewsHtml::sanitize($this->content);
            $this->word_count = NewsHtml::wordCount($this->content);
        }

        foreach (['title', 'summary', 'answer', 'image_alt', 'image_caption', 'image_credit', 'meta_title', 'meta_description', 'correction_note', 'author_name', 'focus_keyword', 'city'] as $field) {
            if ($this->isDirty($field)) {
                $this->{$field} = NewsHtml::plain($this->{$field});
            }
        }
        if ($this->isDirty('meta_title') && $this->meta_title) {
            // The site adds "| Almanyadayız" to every title
            $this->meta_title = trim(preg_replace('/\s*\|\s*almanyadayı?i?z(\.de)?\s*$/iu', '', $this->meta_title)) ?: null;
        }

        $this->normalizeRows('faq', ['question', 'answer'], ['question', 'answer']);
        $this->normalizeRows('sources', ['name', 'url', 'title'], ['name', 'url']);
        $this->normalizeRows('entities', ['name', 'type', 'url'], ['name']);
        if ($this->isDirty('key_points')) {
            $this->key_points = array_values(array_filter(array_map(fn ($p) => NewsHtml::plain($p), $this->key_points ?? []))) ?: null;
        }

        if ($this->isDirty('image')) {
            $path = $this->image ? Storage::disk('public')->path($this->image) : null;
            $size = $path && is_file($path) ? @getimagesize($path) : null;
            $this->image_width  = $size[0] ?? null;
            $this->image_height = $size[1] ?? null;
        }
    }

    /** Keeps the known keys as plain text and drops rows without the required ones. */
    private function normalizeRows(string $field, array $keys, array $required): void
    {
        if (! $this->isDirty($field)) {
            return;
        }
        $this->{$field} = collect($this->{$field} ?? [])
            ->map(fn ($row) => array_filter(array_map(
                fn ($value) => NewsHtml::plain($value),
                array_intersect_key((array) $row, array_flip($keys))
            )))
            ->filter(fn (array $row) => count(array_intersect_key($row, array_flip($required))) === count($required))
            ->values()
            ->all() ?: null;
    }
}
