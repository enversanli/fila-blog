<?php

namespace App\Models;

use App\Support\Seo;
use Illuminate\Database\Eloquent\Model;

class ExternalEvent extends Model
{
    protected $connection = 'events';
    protected $table = 'services';
    protected $guarded = [];
    protected $casts = [
        'meta' => 'array'
    ];

    public function city()
    {
        return $this->belongsTo(ExternalCities::class, 'city_id', 'id');
    }

    public function category()
    {
        return $this->belongsTo(EventCategory::class, 'category_id', 'id');
    }

    public function business()
    {
        return $this->belongsTo(EventBusiness::class, 'business_id', 'id');
    }

    public function artist()
    {
        return $this->belongsTo(EventArtist::class, 'artist_id', 'id');
    }

    public function type()
    {
        return $this->belongsTo(EventType::class, 'type_id', 'id');
    }

    public function scopeApproved($query)
    {
        return $query->where('approved', 1);
    }

    public function scopeSponsored($query)
    {
        return $query->where('sponsored', 1);
    }

    public function image_path()
    {
        if (! $this->logo) {
            return '/images/default.png';
        }

        return preg_match('#^https?://#i', $this->logo) ? $this->logo : config('site.events_storage') . $this->logo;
    }

    /** The panel writes "ticket", imports write "ticket_url". */
    public function ticketUrl(): ?string
    {
        return ($this->meta['ticket'] ?? null) ?: ($this->meta['ticket_url'] ?? null) ?: null;
    }

    public function metaDescription(): string
    {
        return ($this->meta['seo_description'] ?? null) ?: ($this->meta['meta_description'] ?? null) ?: Seo::text($this->text);
    }
}
