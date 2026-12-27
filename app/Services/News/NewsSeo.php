<?php

namespace App\Services\News;

use App\Models\NewsArticle;
use Carbon\CarbonInterface;

/** Structured data (JSON-LD) of a news page. */
class NewsSeo
{
    /** @return list<array> the layout adds the organization and prints the tag */
    public function jsonLd(NewsArticle $a): array
    {
        $url       = $a->publicUrl();
        $site      = config('news.site_url');
        $publisher = ['@id' => $site . '/#organization'];

        // The first entity is what the news is about, the others are mentioned
        $entities = array_map(fn (array $e) => array_filter([
            '@type'  => in_array($e['type'] ?? null, NewsArticle::ENTITY_TYPES, true) ? $e['type'] : 'Thing',
            'name'   => $e['name'],
            'sameAs' => $e['url'] ?? null,
        ]), $a->entities ?? []);

        $news = array_filter([
            '@type'               => 'NewsArticle',
            '@id'                 => $url . '#article',
            'mainEntityOfPage'    => ['@type' => 'WebPage', '@id' => $url],
            'url'                 => $url,
            'headline'            => $a->title,
            'description'         => $a->meta_description ?: $a->summary,
            'abstract'            => $a->answer,
            'image'               => $a->image ? array_filter([
                '@type'      => 'ImageObject',
                'url'        => $a->imageUrl(),
                'width'      => $a->image_width,
                'height'     => $a->image_height,
                'caption'    => $a->image_caption ?: $a->image_alt,
                'creditText' => $a->image_credit,
            ]) : null,
            'datePublished'       => self::date($a->published_at),
            'dateModified'        => self::date($a->modified_at ?? $a->published_at),
            'author'              => $a->author_name
                ? ['@type' => 'Person', 'name' => $a->author_name]
                : $publisher,
            'publisher'           => $publisher,
            'articleSection'      => $a->category?->name,
            'keywords'            => $a->tags->pluck('name')->all(),
            'wordCount'           => $a->word_count,
            'inLanguage'          => 'tr',
            'isAccessibleForFree' => true,
            'contentLocation'     => $a->city ? ['@type' => 'City', 'name' => $a->city] : null,
            'about'               => array_slice($entities, 0, 1),
            'mentions'            => array_slice($entities, 1),
            'citation'            => array_map(fn (array $s) => array_filter([
                '@type'     => 'CreativeWork',
                'name'      => $s['title'] ?? $s['name'],
                'url'       => $s['url'],
                'publisher' => ['@type' => 'Organization', 'name' => $s['name']],
            ]), $a->sources ?? []),
            'correction'          => $a->correction_note,
        ]);

        $crumbs = array_values(array_filter([
            ['Ana Sayfa', $site],
            ['Haberler', $site . '/' . config('news.path')],
            $a->category ? [$a->category->name, $a->category->publicUrl()] : null,
            [$a->title, $url],
        ]));

        $graph = [$news, [
            '@type'           => 'BreadcrumbList',
            '@id'             => $url . '#breadcrumb',
            'itemListElement' => array_map(fn (array $crumb, int $i) => [
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => $crumb[0],
                'item'     => $crumb[1],
            ], $crumbs, array_keys($crumbs)),
        ]];

        if ($a->faq) {
            $graph[] = [
                '@type'      => 'FAQPage',
                '@id'        => $url . '#faq',
                'mainEntity' => array_map(fn (array $q) => [
                    '@type'          => 'Question',
                    'name'           => $q['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['answer']],
                ], $a->faq),
            ];
        }

        return $graph;
    }

    /** ISO 8601 in Berlin time */
    public static function date(?CarbonInterface $date): ?string
    {
        return $date?->copy()->setTimezone(config('news.timezone'))->toIso8601String();
    }
}
