<?php

namespace App\Support;

use App\Models\ExternalEvent;
use App\Models\Post;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Canonical address and structured data (JSON-LD) of the public pages. News have their own class, NewsSeo. */
class Seo
{
    public static function url(string $path = '/'): string
    {
        return config('site.url') . ($path === '/' ? '' : '/' . ltrim($path, '/'));
    }

    /** Title of a page with the name of the site, when it still fits into a search result. */
    public static function title(string $title, ?string $site = null): string
    {
        $full = $title . ' | ' . ($site ?? config('site.name'));

        return mb_strlen($full) <= 65 ? $full : $title;
    }

    /** A full address for a file path, also when it is one already. */
    public static function absolute(?string $value): string
    {
        $value = $value ?: config('site.image');

        return preg_match('#^https?://#i', $value) ? $value : self::url($value);
    }

    /** One address for each page: without tracking parameters, and the same for pages that exist twice. */
    public static function canonical(Request $request): string
    {
        $path = $request->path();
        $path = match (true) {
            $path === 'blog/all' => 'tum-icerikler',
            default              => preg_replace(['#^blog/categories/#', '#^blog/tags/#'], ['kategoriler/', 'etiketler/'], $path),
        };
        $page = $request->integer('page');

        return self::url($path) . ($page > 1 ? "?page={$page}" : '');
    }

    public static function organization(): array
    {
        return array_filter([
            '@type'       => 'NewsMediaOrganization',
            '@id'         => self::url() . '/#organization',
            'name'        => config('site.name'),
            'url'         => self::url(),
            'description' => config('site.description'),
            'logo'        => ['@type' => 'ImageObject', 'url' => self::url(config('site.logo'))],
            'sameAs'      => config('site.same_as'),
        ]);
    }

    public static function website(): array
    {
        return [
            '@type'      => 'WebSite',
            '@id'        => self::url() . '/#website',
            'name'       => config('site.name'),
            'url'        => self::url(),
            'inLanguage' => 'tr',
            'publisher'  => ['@id' => self::url() . '/#organization'],
        ];
    }

    /** @param  array<string, string>  $items  name => address */
    public static function breadcrumb(array $items): array
    {
        $items = ['Ana Sayfa' => self::url()] + $items;

        return [
            '@type'           => 'BreadcrumbList',
            'itemListElement' => array_map(fn (string $name, string $url, int $i) => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $url,
            ], array_keys($items), $items, array_keys(array_keys($items))),
        ];
    }

    /** @param  list<array{question: string, answer: string}>  $faq */
    public static function faq(array $faq): ?array
    {
        return $faq ? [
            '@type'      => 'FAQPage',
            'mainEntity' => array_map(fn (array $q) => [
                '@type'          => 'Question',
                'name'           => $q['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['answer']],
            ], $faq),
        ] : null;
    }

    /** @return list<array> */
    public static function post(Post $post): array
    {
        $url    = self::url('blog/' . $post->slug);
        $author = $post->user?->name;
        $image  = $post->cover_photo_path ? self::url('storage/' . $post->cover_photo_path) : null;

        return array_values(array_filter([
            array_filter([
                '@type'            => 'BlogPosting',
                '@id'              => $url . '#article',
                'mainEntityOfPage' => $url,
                'headline'         => $post->title,
                'description'      => $post->seoDetail?->description ?: $post->sub_title,
                'abstract'         => $post->short_answer,
                'image'            => $image,
                'datePublished'    => self::date($post->published_at),
                'dateModified'     => self::date($post->updated_at?->gt($post->published_at) ? $post->updated_at : $post->published_at),
                'author'           => $author && $author !== config('site.house_author')
                    ? ['@type' => 'Person', 'name' => $author]
                    : ['@id' => self::url() . '/#organization'],
                'publisher'        => ['@id' => self::url() . '/#organization'],
                'articleSection'   => $post->categories->pluck('name')->all(),
                'keywords'         => $post->tags->pluck('name')->all(),
                'inLanguage'       => 'tr',
            ]),
            self::breadcrumb(['Blog' => self::url('blog'), $post->title => $url]),
            self::faq($post->faq ?? []),
        ]));
    }

    /** @return list<array> */
    public static function event(ExternalEvent $event): array
    {
        $url  = self::url('etkinlikler/' . $event->slug);
        $list = [self::breadcrumb(['Etkinlikler' => self::url('etkinlikler'), $event->title => $url])];
        // Google rejects events without a date or a place, and unknown facts are not invented
        if (! $event->date_from || ! $event->city || blank($event->address)) {
            return $list;
        }

        // "Venue, street and number, postal code"
        $parts   = array_map('trim', explode(',', $event->address));
        $address = ['@type' => 'PostalAddress', 'addressLocality' => $event->city->name, 'addressCountry' => 'DE'];
        if (preg_match('/\b(\d{5})\b/', $event->address, $zip)) {
            $address['postalCode'] = $zip[1];
        }
        if (count($parts) > 2) {
            $address['streetAddress'] = $parts[1];
        }

        $ticket = $event->ticketUrl();
        // The page also works when the artists cannot be read
        $artist = rescue(fn () => $event->artist?->full_name);
        $offer  = $ticket ? array_filter([
            '@type'         => 'Offer',
            'url'           => $ticket,
            'price'         => $event->price > 0 ? number_format((float) $event->price, 2, '.', '') : null,
            'priceCurrency' => $event->price > 0 ? 'EUR' : null,
        ]) : null;

        return [array_filter([
            '@type'               => 'Event',
            '@id'                 => $url . '#event',
            'name'                => $event->title,
            'description'         => $event->metaDescription(),
            'url'                 => $url,
            'image'               => $event->logo ? $event->image_path() : null,
            'startDate'           => self::eventDate($event->date_from, $event->start_time),
            'endDate'             => self::eventEnd($event),
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'eventStatus'         => 'https://schema.org/' . match ($event->status) {
                'CANCELED'    => 'EventCancelled',
                'RESCHEDULED' => 'EventRescheduled',
                default       => 'EventScheduled',
            },
            'location'            => ['@type' => 'Place', 'name' => $parts[0], 'address' => $address],
            'performer'           => $artist ? ['@type' => 'Person', 'name' => $artist] : null,
            'offers'              => $offer,
        ]), ...$list];
    }

    public static function date(?CarbonInterface $date): ?string
    {
        return $date?->copy()->setTimezone(config('site.timezone'))->toIso8601String();
    }

    /** With the Berlin time offset, only the day when the time is not known. */
    private static function eventDate(string $date, ?string $time): string
    {
        $day = substr($date, 0, 10);

        return $time ? Carbon::parse("{$day} {$time}", config('site.timezone'))->toIso8601String() : $day;
    }

    /** Only when it is known: a later last day, or an end time. A party that ends at 02:00 ends on the next day. */
    private static function eventEnd(ExternalEvent $event): ?string
    {
        $first = substr($event->date_from, 0, 10);
        $last  = substr((string) $event->date_to, 0, 10);
        if ($last > $first) {
            return self::eventDate($last, $event->end_time);
        }
        if (! $event->start_time || ! $event->end_time || $event->end_time === $event->start_time) {
            return null;
        }
        $day = $event->end_time > $event->start_time ? $first : Carbon::parse($first)->addDay()->toDateString();

        return self::eventDate($day, $event->end_time);
    }

    /** For a script tag: "<" is escaped, so no text can close the tag. */
    public static function json(array $graph): string
    {
        return json_encode(
            ['@context' => 'https://schema.org', '@graph' => array_values(array_filter($graph))],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR
        );
    }

    /** Plain text for a meta description. */
    public static function text(?string $html, int $limit = 155): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<(?=[a-z\/])/i', ' <', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text)), $limit, '…');
    }
}
