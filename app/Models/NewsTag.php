<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class NewsTag extends Model
{
    protected $fillable = ['name', 'slug'];

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(NewsArticle::class, 'news_article_tag');
    }

    /** Finds or creates the tags and returns their IDs. "BVG" and "bvg" are the same tag. */
    public static function idsFor(array $names): array
    {
        return collect($names)
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn (string $name) => Str::slug($name) !== '')
            ->map(fn (string $name) => static::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id)
            ->unique()
            ->values()
            ->all();
    }
}
