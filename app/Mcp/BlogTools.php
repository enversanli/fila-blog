<?php

namespace App\Mcp;

use App\Models\Post;
use App\Models\Slider;
use App\Models\User;
use Firefly\FilamentBlog\Enums\PostStatus;
use Firefly\FilamentBlog\Models\Category;
use Firefly\FilamentBlog\Models\SeoDetail;
use Firefly\FilamentBlog\Models\Tag;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use stdClass;

/** The tools of the MCP server. Each tool is a method with the same name in camel case, and gets checked arguments. */
class BlogTools
{
    // The panel accepts covers up to this size
    private const COVER_FIT = [1920, 1004];

    private const READ_ONLY = ['posts_list', 'post_get', 'blog_lookup', 'sliders_list'];

    public function __construct(private ImageStore $images) {}

    public function has(string $name): bool
    {
        return isset($this->definitions()[$name]);
    }

    public function isReadOnly(string $name): bool
    {
        return in_array($name, self::READ_ONLY, true);
    }

    /** The list for "tools/list" */
    public function describe(): array
    {
        $tools = [];
        foreach ($this->definitions() as $name => [$description, $fields]) {
            $properties = $required = [];
            foreach ($fields as $field => [$schema, $rules]) {
                $properties[$field] = $schema;
                if (str_starts_with($rules, 'required|')) {
                    $required[] = $field;
                }
            }
            $tools[] = [
                'name'        => $name,
                'description' => $description,
                'inputSchema' => array_filter(['type' => 'object', 'properties' => $properties ?: new stdClass, 'required' => $required]),
                'annotations' => ['readOnlyHint' => $this->isReadOnly($name), 'destructiveHint' => in_array($name, ['post_update', 'post_unpublish', 'slider_save'], true)],
            ];
        }

        return $tools;
    }

    public function call(string $name, array $arguments): array
    {
        $rules = [];
        foreach ($this->definitions()[$name][1] as $field => [$schema, $rule]) {
            $rules[$field] = $rule;
            if (($schema['type'] ?? null) === 'array') {
                $rules["{$field}.*"] = 'required|string|max:155';
            }
        }

        return $this->{Str::camel($name)}(Validator::make($arguments, $rules)->validate());
    }

    /** @return array<string, array{string, array<string, array{array, string}>}> name => description, fields (JSON schema, Laravel rules) */
    private function definitions(): array
    {
        $string  = fn (string $text, string $rules = 'sometimes|nullable|string|max:255') => [['type' => 'string', 'description' => $text], $rules];
        $integer = fn (string $text, string $rules = 'sometimes|integer|min:1') => [['type' => 'integer', 'minimum' => 1, 'description' => $text], $rules];
        $list    = fn (string $text) => [['type' => 'array', 'items' => ['type' => 'string'], 'description' => $text], 'sometimes|array|max:15'];
        $id      = $integer('Post ID', 'required|integer|min:1');

        $post = [
            'slug'            => $string('Address of the article, default from the title. Cannot be changed once the article was public, because Google knows the address'),
            'sub_title'       => $string('Short intro under the title, up to 255 characters'),
            'body'            => $string('Text as HTML: p, h2, h3, strong, em, ul, ol, li, a, blockquote, table, img. No h1, the page prints the title as h1. Turkish, in our own words, only facts that were checked', 'sometimes|string|max:400000'),
            'categories'      => $list('Names or slugs of existing categories, see blog_lookup. Replaces all'),
            'tags'            => $list('Tag names. Replaces all, new names are created'),
            'cover_url'       => $string('https address of the cover image (jpg, png, webp, gif, up to 10 MB), best 1200 x 628. Only images that may be used. The url of a file from the berlindeyiz media library (media_list) works too', 'sometimes|nullable|string|max:2000'),
            'cover_alt'       => $string('What the cover image shows, in Turkish'),
            'seo_title'       => $string('30 to 60 characters. The site adds its slogan'),
            'seo_description' => $string('140 to 155 characters', 'sometimes|nullable|string|max:500'),
            'seo_keywords'    => $list('Search phrases'),
            'author'          => $string('Name of an existing author, see blog_lookup'),
            'redirect_url'    => $string('Page on berlindeyiz.de or bulurum.de for the button under the article. Empty text removes the button', 'sometimes|nullable|url:https|max:255'),
        ];

        return [
            'posts_list' => ['List the articles of almanyadayiz.de, newest first, INCLUDING drafts. Search here before writing, so that the same topic is not written twice.', [
                'search'         => $string('Words in title, intro or text. All must match'),
                'status'         => [['type' => 'string', 'enum' => ['pending', 'scheduled', 'published'], 'description' => 'pending is a draft'], 'sometimes|in:pending,scheduled,published'],
                'category'       => $string('Category name or slug'),
                'incomplete_only' => [['type' => 'boolean', 'description' => 'Only articles without SEO title or description'], 'sometimes|boolean'],
                'per_page'       => $integer('Default 30, up to 100', 'sometimes|integer|between:1,100'),
                'page'           => $integer('Page number'),
            ]],
            'post_get' => ['Get one article with text, SEO fields and a check of what is missing.', [
                'id'   => $integer('Post ID. Or send the slug'),
                'slug' => $string('Slug, the last part of the address'),
            ]],
            'blog_lookup' => ['Get all categories, tags, authors and the sites that an article button can lead to.', []],
            'post_create' => ['Create an article as a DRAFT. It is not public until post_publish. The answer contains a check: fix it with post_update.', [
                'title' => $string('Turkish title, must be new', 'required|string|max:255'),
                ...$post,
                'body'  => [$post['body'][0], 'required|string|max:400000'],
            ]],
            'post_update' => ['Change an article. Only the fields that are sent change. Changes to a public article are visible at once, so change it only when the user asked for it.', [
                'id'    => $id,
                'title' => $string('Turkish title', 'sometimes|string|max:255'),
                ...$post,
            ]],
            'post_publish' => ['Make an article PUBLIC. Only when the user asked for it. Refused when category, cover, alt text or SEO fields are missing. Newsletter subscribers get no e-mail.', ['id' => $id]],
            'post_unpublish' => ['Take a public article offline, it becomes a draft. Its address answers 404 and can lose its place on Google. Only when the user asked for it.', ['id' => $id]],
            'category_create' => ['Create a category. An existing one is returned, not created twice.', ['name' => $string('Turkish name', 'required|string|max:155')]],
            'sliders_list' => ['List the big slides of the home page, also old and planned ones.', []],
            'slider_save' => ['Create a slide of the home page, or change it when an id is given. It is visible at once, or between start_date and end_date. An end_date in the past hides a slide.', [
                'id'          => $integer('Slide ID. Leave out to create'),
                'title'       => $string('Large text on the slide, needed for a new one', 'required_without:id|string|max:255'),
                'description' => $string('Short text under the title', 'sometimes|nullable|string|max:1000'),
                'image_url'   => $string('https address of a large landscape image, 1600 px wide or more', 'sometimes|string|max:2000'),
                'alt_text'    => $string('What the image shows'),
                'link'        => $string('Address behind the button. Empty text removes the button', 'sometimes|nullable|url:https|max:255'),
                'start_date'  => $string('First day, YYYY-MM-DD', 'sometimes|nullable|date_format:Y-m-d'),
                'end_date'    => $string('Last day, YYYY-MM-DD', 'sometimes|nullable|date_format:Y-m-d'),
            ]],
        ];
    }

    private function postsList(array $data): array
    {
        $posts = Post::with(['categories', 'seoDetail'])
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['category'] ?? null, fn ($q, $value) => $q->whereHas('categories', fn ($q) => $q->where('name', $value)->orWhere('slug', Str::slug($value))))
            ->when($data['incomplete_only'] ?? false, fn ($q) => $q->where(fn ($q) => $q->doesntHave('seoDetail')->orWhereHas('seoDetail', fn ($q) => $q->where('title', '')->orWhere('description', ''))));
        foreach (preg_split('/\s+/u', trim($data['search'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $posts->whereAny(['title', 'sub_title', 'body'], 'like', '%' . addcslashes($word, '%_\\') . '%');
        }
        $posts = $posts->orderByRaw('coalesce(published_at, created_at) desc')->orderByDesc('id')->paginate($data['per_page'] ?? 30, page: $data['page'] ?? 1);

        return [
            'data' => $posts->map(fn (Post $post) => $this->summary($post))->all(),
            'meta' => ['total' => $posts->total(), 'current_page' => $posts->currentPage(), 'last_page' => $posts->lastPage()],
        ];
    }

    private function postGet(array $data): array
    {
        $post = isset($data['id']) ? Post::find($data['id']) : Post::where('slug', $data['slug'] ?? '')->first();

        return $post ? $this->details($post) : throw new ToolException('Article not found. See posts_list.');
    }

    private function blogLookup(): array
    {
        $names = fn ($model) => $model::withCount('posts')->orderBy('name')->get()->map(fn ($row) => ['name' => $row->name, 'slug' => $row->slug, 'posts' => $row->posts_count])->all();

        return [
            'categories'   => $names(Category::class),
            'tags'         => $names(Tag::class),
            'authors'      => User::orderBy('id')->pluck('name')->all(),
            'button_sites' => array_column(config('filamentblog.redirect_platforms', []), 'base_url'),
        ];
    }

    private function postCreate(array $data): array
    {
        $author = User::orderBy('id')->first() ?? throw new ToolException('There is no user who could be the author.');
        // The table does not allow empty values here. An empty cover or alt text blocks publishing
        $post = new Post(['status' => PostStatus::PENDING, 'user_id' => $author->id, 'cover_photo_path' => '', 'photo_alt_text' => '']);

        return ['message' => 'Draft created, not public.'] + $this->save($post, $data);
    }

    private function postUpdate(array $data): array
    {
        $post = $this->find($data['id']);

        return ['message' => $post->isStatusPublished() ? 'Article updated. It is public, the change is visible now.' : 'Draft updated.'] + $this->save($post, $data);
    }

    private function postPublish(array $data): array
    {
        $post = $this->find($data['id']);
        if ($missing = $this->check($post)['missing']) {
            throw new ToolException('Not published. ' . implode(' ', $missing));
        }
        // An article that goes back online keeps its first date
        $post->forceFill(['status' => PostStatus::PUBLISHED, 'published_at' => $post->published_at ?? now(), 'scheduled_for' => null])->save();

        return ['message' => 'The article is public.'] + $this->details($post);
    }

    private function postUnpublish(array $data): array
    {
        $post = $this->find($data['id']);
        $post->forceFill(['status' => PostStatus::PENDING, 'scheduled_for' => null])->save();

        return ['message' => 'The article is offline and a draft again.', 'data' => $this->summary($post)];
    }

    private function categoryCreate(array $data): array
    {
        $name     = trim($data['name']);
        $slug     = Str::slug($name) ?: throw new ToolException('The name does not give a valid address.');
        $category = Category::where('slug', $slug)->orWhere('name', $name)->first() ?? Category::create(['name' => $name, 'slug' => $slug]);

        return ['message' => $category->wasRecentlyCreated ? 'Category created.' : 'This category exists already.', 'data' => $category->only(['id', 'name', 'slug'])];
    }

    private function slidersList(): array
    {
        return ['data' => Slider::orderByDesc('created_at')->get()->map(fn (Slider $slider) => $this->slide($slider))->all()];
    }

    private function sliderSave(array $data): array
    {
        $slider = isset($data['id']) ? (Slider::find($data['id']) ?? throw new ToolException("Slide #{$data['id']} not found.")) : new Slider;
        $slider->fill(array_intersect_key($data, array_flip(['title', 'description', 'alt_text', 'start_date', 'end_date'])));
        if (array_key_exists('link', $data)) {
            $slider->button = $data['link'] ?: null;
        }
        if ($slider->start_date && $slider->end_date && substr($slider->end_date, 0, 10) < substr($slider->start_date, 0, 10)) {
            throw new ToolException('end_date is before start_date. Nothing was changed.');
        }
        if (filled($data['image_url'] ?? null)) {
            $slider->image = $this->images->fromUrl($data['image_url'], 'sliders', '', $slider->title ?: 'slider', [2400, 1600])['path'];
        }
        if (blank($slider->image)) {
            throw new ToolException('A new slide needs image_url. Nothing was changed.');
        }
        $isNew = ! $slider->exists;
        $slider->save();

        return ['message' => $isNew ? 'Slide created.' : 'Slide updated.', 'data' => $this->slide($slider)];
    }

    private function find(int $id): Post
    {
        return Post::find($id) ?? throw new ToolException("Article #{$id} not found. See posts_list.");
    }

    private function save(Post $post, array $data): array
    {
        if (array_key_exists('title', $data)) {
            $post->title = trim($data['title']);
            if ($other = Post::where('title', $post->title)->whereKeyNot($post->id ?? 0)->first()) {
                throw new ToolException("The title is already used by #{$other->id}. Nothing was changed.");
            }
        }
        $this->setSlug($post, $data);
        if (array_key_exists('sub_title', $data)) {
            $post->sub_title = $data['sub_title'];
        }
        if (isset($data['body'])) {
            $post->body = $this->cleanHtml($data['body']);
        }
        if (filled($data['author'] ?? null)) {
            $post->user_id = User::where('name', $data['author'])->value('id') ?? throw new ToolException("Author '{$data['author']}' not found, see blog_lookup. Nothing was changed.");
        }
        if (array_key_exists('redirect_url', $data)) {
            $this->setButton($post, $data['redirect_url']);
        }
        $categories = isset($data['categories']) ? array_map($this->categoryId(...), $data['categories']) : null;

        // Last, so that a wrong field does not leave an unused file
        if (filled($data['cover_url'] ?? null)) {
            $old   = $post->cover_photo_path;
            $cover = $this->images->fromUrl($data['cover_url'], 'public', 'blog-feature-images', $post->title, self::COVER_FIT);
            $post->cover_photo_path = $cover['path'];
            // The old alt text is wrong for another image
            if ($old !== $cover['path'] && ! array_key_exists('cover_alt', $data)) {
                $post->photo_alt_text = '';
            }
        }
        if (array_key_exists('cover_alt', $data)) {
            $post->photo_alt_text = (string) $data['cover_alt'];
        }

        if ($post->isStatusPublished() && blank($post->photo_alt_text)) {
            throw new ToolException('The article is public: send cover_alt together with cover_url. Nothing was changed.');
        }
        $post->save();

        if ($categories !== null) {
            if (! $categories && $post->isStatusPublished()) {
                throw new ToolException('A public article needs a category. Nothing was changed.');
            }
            $post->categories()->sync($categories);
        }
        if (isset($data['tags'])) {
            $post->tags()->sync(array_values(array_unique(array_filter(array_map($this->tagId(...), $data['tags'])))));
        }
        $this->saveSeo($post, $data);

        return $this->details($post);
    }

    private function setSlug(Post $post, array $data): void
    {
        if ($post->exists && blank($data['slug'] ?? null)) {
            return;
        }
        $slug = Str::slug(($data['slug'] ?? '') ?: $post->title);
        if ($slug === '') {
            throw new ToolException('The slug is not valid. Nothing was changed.');
        }
        if ($slug === $post->slug) {
            return;
        }
        if ($post->published_at) {
            throw new ToolException("The article is or was public as /blog/{$post->slug}. A new address would lose its place on Google, there are no redirects. Nothing was changed.");
        }
        if ($other = Post::where('slug', $slug)->whereKeyNot($post->id ?? 0)->first()) {
            throw new ToolException("The slug '{$slug}' is already used by #{$other->id} \"{$other->title}\". Nothing was changed.");
        }
        $post->slug = $slug;
    }

    private function setButton(Post $post, ?string $url): void
    {
        $platform = null;
        if (filled($url)) {
            $host     = preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
            $platform = isset(config('filamentblog.redirect_platforms', [])[$host]) ? $host : throw new ToolException('redirect_url must lead to one of: ' . implode(', ', array_keys(config('filamentblog.redirect_platforms', []))) . '. Nothing was changed.');
        }
        $post->redirect_url      = $url ?: null;
        $post->redirect_platform = $platform;
    }

    private function categoryId(string $value): int
    {
        return Category::where('slug', Str::slug($value))->orWhere('name', $value)->value('id')
            ?? throw new ToolException("Category '{$value}' not found, see blog_lookup. Nothing was changed.");
    }

    private function tagId(string $name): ?int
    {
        $name = Str::limit(trim($name), 50, '');
        $slug = Str::slug($name);

        return $slug === '' ? null : (Tag::where('slug', $slug)->orWhere('name', $name)->first() ?? Tag::create(['name' => $name, 'slug' => $slug]))->id;
    }

    private function saveSeo(Post $post, array $data): void
    {
        $fields = array_intersect_key(['seo_title' => 'title', 'seo_description' => 'description', 'seo_keywords' => 'keywords'], $data);
        if (! $fields) {
            return;
        }
        $seo = SeoDetail::firstOrNew(['post_id' => $post->id], ['title' => '', 'description' => '']);
        foreach ($fields as $from => $to) {
            $seo->{$to} = $to === 'keywords' ? array_values($data[$from]) : trim((string) $data[$from]);
        }
        $seo->save();
    }

    /** The page drops unknown HTML when it prints the text. Here only what must not even be stored, and the second h1. */
    private function cleanHtml(string $html): string
    {
        $html = preg_replace('#<(script|style|template|noscript)\b.*?(</\1\s*>|$)#is', '', $html);
        $html = preg_replace('#<(/?)h1\b#i', '<$1h2', $html);
        $html = trim(preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html));

        return trim(strip_tags($html)) !== '' ? $html : throw new ToolException('The text is empty. Nothing was changed.');
    }

    /** "missing" blocks publishing, "hints" do not. */
    private function check(Post $post): array
    {
        $post->load(['categories', 'seoDetail']);
        $seo   = $post->seoDetail;
        $text  = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $post->body)))));
        $words = $text === '' ? 0 : count(explode(' ', $text));
        $title = mb_strlen((string) $seo?->title);
        $desc  = mb_strlen((string) $seo?->description);

        return [
            'missing' => array_keys(array_filter([
                'A category is missing.'                 => $post->categories->isEmpty(),
                'The cover image is missing.'            => blank($post->cover_photo_path),
                'The alt text of the cover is missing.'  => blank($post->photo_alt_text),
                'seo_title is missing.'                  => $title === 0,
                'seo_description is missing.'            => $desc === 0,
            ])),
            'hints' => array_keys(array_filter([
                "seo_title has {$title} characters, better 30 to 60."          => $title && ($title < 30 || $title > 60),
                "seo_description has {$desc} characters, better 140 to 155."   => $desc && ($desc < 140 || $desc > 155),
                "The text has {$words} words, better 300 or more."             => $words < 300,
                'No h2 subheadings.'                                           => ! preg_match('/<h2\b/i', $post->body),
                'No link to another page of almanyadayiz.de.'                  => ! preg_match('#href=["\'](https://(www\.)?almanyadayiz\.de|/(?!/))#i', $post->body),
                'An image in the text has no alt text.'                        => (bool) preg_match('/<img(?![^>]*\balt=["\'][^"\']+["\'])[^>]*>/i', $post->body),
            ])),
        ];
    }

    private function summary(Post $post): array
    {
        return [
            'id'           => $post->id,
            'title'        => $post->title,
            'status'       => $post->status->value,
            'url'          => $this->url($post),
            'categories'   => $post->categories->pluck('name')->all(),
            'published_at' => $post->published_at?->toIso8601String(),
            'updated_at'   => $post->updated_at?->toIso8601String(),
            'has_seo'      => filled($post->seoDetail?->title) && filled($post->seoDetail?->description),
        ];
    }

    private function details(Post $post): array
    {
        $check = $this->check($post);
        $post->load(['tags', 'user']);

        return [
            'data' => $this->summary($post) + [
                'slug'            => $post->slug,
                'sub_title'       => $post->sub_title,
                'body'            => $post->body,
                'tags'            => $post->tags->pluck('name')->all(),
                'author'          => $post->user?->name,
                'cover'           => filled($post->cover_photo_path) ? Storage::disk('public')->url($post->cover_photo_path) : null,
                'cover_alt'       => $post->photo_alt_text,
                'seo_title'       => $post->seoDetail?->title,
                'seo_description' => $post->seoDetail?->description,
                'seo_keywords'    => $post->seoDetail?->keywords,
                'redirect_url'    => $post->redirect_url,
            ],
            'check' => $check,
        ];
    }

    private function url(Post $post): string
    {
        return rtrim(config('services.mcp.site_url'), '/') . '/blog/' . $post->slug;
    }

    private function slide(Slider $slider): array
    {
        $today = now()->toDateString();
        $start = $slider->start_date ? substr($slider->start_date, 0, 10) : null;
        $end   = $slider->end_date ? substr($slider->end_date, 0, 10) : null;

        return [
            'id'          => $slider->id,
            'title'       => $slider->title,
            'description' => $slider->description,
            'alt_text'    => $slider->alt_text,
            'image'       => $slider->image ? Storage::disk('sliders')->url($slider->image) : null,
            'link'        => $slider->button,
            'start_date'  => $start,
            'end_date'    => $end,
            'visible'     => (! $start || $start <= $today) && (! $end || $end >= $today),
        ];
    }
}
