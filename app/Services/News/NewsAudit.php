<?php

namespace App\Services\News;

use App\Models\NewsArticle;
use Illuminate\Support\Str;

/**
 * Checks an article for search engines (SEO), answer boxes (AEO) and AI assistants (GEO).
 * Errors block publishing. Warnings only lower the score.
 */
class NewsAudit
{
    public function run(NewsArticle $article): array
    {
        $errors   = $this->errors($article);
        $warnings = $this->warnings($article);

        return [
            'score'       => max(0, 100 - 20 * count($errors) - 4 * count($warnings)),
            'publishable' => $errors === [],
            'errors'      => $errors,
            'warnings'    => $warnings,
        ];
    }

    /** @return string[] */
    public function errors(NewsArticle $a): array
    {
        return array_keys(array_filter([
            'title is missing.'                                                      => blank($a->title),
            'slug is missing.'                                                       => blank($a->slug),
            'category is missing.'                                                   => ! $a->news_category_id,
            'summary is missing.'                                                    => blank($a->summary),
            'answer is missing (the short, direct answer that AI assistants quote).' => blank($a->answer),
            'content is missing.'                                                    => blank($a->content),
            'sources are missing. At least one source with name and URL is needed.'  => blank($a->sources),
        ]));
    }

    /** @return string[] */
    private function warnings(NewsArticle $a): array
    {
        $content     = (string) $a->content;
        $metaTitle   = $a->meta_title ?: $a->title;
        $metaLength  = mb_strlen((string) $metaTitle);
        $description = mb_strlen((string) $a->meta_description);
        $answer      = NewsHtml::wordCount($a->answer);
        $faq         = count($a->faq ?? []);
        $points      = count($a->key_points ?? []);

        $checks = [
            // SEO
            "meta_title has {$metaLength} characters, better 30 to 60."                                         => $metaLength < 30 || $metaLength > 60,
            "meta_description has {$description} characters, better 140 to 155."                                => $description < 140 || $description > 155,
            'title has more than 110 characters.'                                                               => mb_strlen((string) $a->title) > 110,
            'slug has more than 80 characters.'                                                                 => mb_strlen((string) $a->slug) > 80,
            "content has {$a->word_count} words, better 250 or more."                                           => $a->word_count < 250,
            'content has no <h2> subheadings.'                                                                  => ! str_contains($content, '<h2'),
            'content has no link to another page of almanyadayiz.de.'                                            => ! $this->hasInternalLink($content),
            'no tags.'                                                                                          => $a->exists && ! $a->tags()->exists(),
            'the article is set to noindex, search engines will not show it.'                                   => $a->noindex,
            // Image
            'no image. News results and shared links need one.'                                                 => blank($a->image),
            'image_alt is missing.'                                                                             => filled($a->image) && blank($a->image_alt),
            'image_credit is missing. Make sure that the image may be used.'                                    => filled($a->image) && blank($a->image_credit),
            "the image is {$a->image_width} px wide, better 1200 or more."                                      => $a->image_width && $a->image_width < 1200,
            // AEO
            "answer has {$answer} words, better 25 to 60."                                                      => $answer && ($answer < 25 || $answer > 60),
            "{$points} key_points, better 3 to 5."                                                              => $points < 3 || $points > 5,
            "{$faq} faq entries, better 2 to 5."                                                                => $faq < 2 || $faq > 5,
            // GEO
            'only one source. Confirm the news with a second one.'                                              => count($a->sources ?? []) === 1,
            'entities are missing (the people, authorities and places in the news, with a Wikipedia or official URL).' => blank($a->entities),
        ];

        return [...array_keys(array_filter($checks)), ...$this->keywordWarnings($a), ...$this->styleWarnings($a)];
    }

    private function keywordWarnings(NewsArticle $a): array
    {
        // Slugs make the comparison safe for Turkish letters and capitals
        $keyword = Str::slug((string) $a->focus_keyword);
        if ($keyword === '') {
            return ['focus_keyword is missing.'];
        }

        $missing = array_keys(array_filter([
            'title'                    => $a->title,
            'meta_description'         => $a->meta_description,
            'slug'                     => $a->slug,
            'first 100 words of content' => Str::words((string) NewsHtml::plain($a->content), 100, ''),
        ], fn ($text) => ! str_contains(Str::slug((string) $text), $keyword)));

        return $missing ? ['focus_keyword is not in: ' . implode(', ', $missing) . '.'] : [];
    }

    private function styleWarnings(NewsArticle $a): array
    {
        $text = implode(' ', [
            $a->title, $a->summary, $a->answer, $a->meta_title, $a->meta_description, NewsHtml::plain($a->content),
            ...($a->key_points ?? []),
            ...collect($a->faq ?? [])->flatten()->all(),
        ]);

        $warnings = [];
        if (preg_match('/[–—]/u', $text)) {
            $warnings[] = 'the text has a long dash (– or —), which the style rules do not allow.';
        }
        $lower = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $text));
        $found = array_filter(config('news.banned_phrases'), fn (string $phrase) => str_contains($lower, $phrase));
        if ($found) {
            $warnings[] = 'phrases that the style rules do not allow: ' . implode(', ', $found) . '.';
        }

        return $warnings;
    }

    private function hasInternalLink(string $content): bool
    {
        $site = preg_quote(preg_replace('#^https?://(www\.)?#', '', config('news.site_url')), '#');

        return (bool) preg_match('#href="(/(?!/)|https?://(www\.)?' . $site . ')#i', $content);
    }
}
