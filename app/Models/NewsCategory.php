<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NewsCategory extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'meta_title', 'meta_description', 'sort_order'];

    public function articles(): HasMany
    {
        return $this->hasMany(NewsArticle::class);
    }

    public function publicUrl(): string
    {
        return config('news.site_url') . '/' . config('news.path') . '/kategori/' . $this->slug;
    }
}
