<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use App\Models\Post;
use App\Models\User;
use App\Support\ResizedImage;
use Firefly\FilamentBlog\Models\Category;
use Firefly\FilamentBlog\Models\SeoDetail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Public pages: search engine data, feeds and news. */
class SiteTest extends TestCase
{
    private const KEY = 'connector-key-connector-key-connector-key';

    protected function setUp(): void
    {
        parent::setUp();

        // Always empty databases in memory, never the local or the events one
        $memory = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        config([
            'database.default'            => 'site_test',
            'database.connections.site_test' => $memory,
            'database.connections.events' => $memory,
            'services.mcp.key'            => self::KEY,
        ]);
        DB::purge('site_test');
        DB::purge('events');
        $this->travelTo('2026-12-27 10:00:00');
        $this->artisan('migrate')->assertSuccessful();
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake(['backend.berlindeyiz.de/*' => Http::response('', 500)]);

        $schema = Schema::connection('events');
        foreach (['cities' => 'name', 'categories' => 'name', 'types' => 'title', 'businesses' => 'title'] as $table => $column) {
            $schema->create($table, function (Blueprint $t) use ($column) {
                $t->id();
                $t->string($column);
                $t->string('slug')->nullable();
            });
        }
        $schema->create('artists', function (Blueprint $t) {
            $t->id();
            $t->string('full_name');
            $t->string('slug');
        });
        DB::connection('events')->table('artists')->insert(['id' => 1, 'full_name' => 'Madrigal', 'slug' => 'madrigal']);
        $schema->create('services', function (Blueprint $t) {
            $t->id();
            foreach (['title', 'slug', 'status', 'address', 'logo', 'date_from', 'date_to', 'start_time', 'end_time'] as $column) {
                $t->string($column)->nullable();
            }
            $t->text('text')->nullable();
            $t->json('meta')->nullable();
            foreach (['type_id', 'category_id', 'city_id', 'business_id', 'approved', 'sponsored', 'artist_id', 'is_priced'] as $column) {
                $t->integer($column)->nullable();
            }
            $t->decimal('price', 10, 2)->nullable();
            $t->timestamps();
        });
        DB::connection('events')->getPdo()->sqliteCreateFunction('FIELD', fn ($value, ...$list) => (int) array_search($value, $list, true) + 1);
        DB::connection('events')->table('cities')->insert([['id' => 1, 'name' => 'Berlin', 'slug' => 'berlin'], ['id' => 2, 'name' => 'Köln', 'slug' => 'koln'], ['id' => 3, 'name' => 'Potsdam', 'slug' => null], ['id' => 4, 'name' => 'Leer', 'slug' => 'leer']]);
        DB::connection('events')->table('types')->insert(['id' => 1, 'title' => 'Etkinlikler', 'slug' => 'etkinlikler']);
        DB::connection('events')->table('categories')->insert(['id' => 1, 'name' => 'Müzik', 'slug' => 'muzik']);
        $event = ['type_id' => 1, 'category_id' => 1, 'status' => 'ACTIVE', 'date_from' => '2027-01-08', 'date_to' => '2027-01-08', 'start_time' => '21:00:00', 'end_time' => '02:00:00', 'artist_id' => 1, 'is_priced' => 1, 'address' => 'Club Volta, Schanzenstraße 6-20, 51063', 'price' => 29.9, 'logo' => 'services/a.jpg', 'text' => '<p>T&uuml;rk&ccedil;e &#39;Metin&#39;</p>', 'updated_at' => '2026-12-01 10:00:00',
            'meta' => json_encode(['ticket_url' => 'https://tickets.example/1', 'meta_description' => 'Madrigal Köln açıklaması'])];
        foreach ([['madrigal-koln', 2, 1], ['onaysiz-koln', 2, 0], ['duman-berlin', 1, 1]] as [$slug, $city, $approved]) {
            DB::connection('events')->table('services')->insert(['title' => $slug, 'slug' => $slug, 'city_id' => $city, 'approved' => $approved] + $event);
        }

        User::forceCreate(['name' => 'Yönetici', 'email' => 'a@example.com', 'password' => 'x']);
        User::forceCreate(['name' => 'Orhan Şanlı', 'email' => 'o@example.com', 'password' => 'x']);
        $category = Category::create(['name' => 'Konserler', 'slug' => 'konserler']);
        foreach ([['Rehber </script> Yazısı', 'rehber', 'published', 1], ['Analiz', 'analiz', 'published', 2], ['Taslak', 'taslak', 'pending', 1]] as [$title, $slug, $status, $user]) {
            $post = Post::create(['title' => $title, 'slug' => $slug, 'sub_title' => 'Giriş', 'body' => '<p>Metin</p>', 'status' => $status, 'published_at' => '2026-12-01 10:00:00', 'cover_photo_path' => 'a.jpg', 'photo_alt_text' => 'Alt', 'user_id' => $user]);
            $post->categories()->sync([$category->id]);
            SeoDetail::create(['post_id' => $post->id, 'title' => "SEO {$slug}", 'description' => "Açıklama {$slug}"]);
        }
    }

    private function news(array $data = []): NewsArticle
    {
        return NewsArticle::create($data + [
            'title' => 'Asgari Ücret Artıyor', 'slug' => 'asgari-ucret', 'news_category_id' => DB::table('news_categories')->where('slug', 'ekonomi')->value('id'),
            'summary' => 'Kısa özet.', 'answer' => 'Doğrudan cevap.', 'content' => '<h2>Ne değişiyor?</h2><p>Metin</p><script>alert(1)</script>',
            'faq' => [['question' => 'Ne zaman?', 'answer' => 'Ocakta.']], 'sources' => [['name' => 'BMAS', 'url' => 'https://www.bmas.de/a']], 'city' => 'Köln',
        ]);
    }

    /** @return array{0: string, 1: array<string, array>} page and its structured data by type */
    private function page(string $path): array
    {
        $html = $this->get($path)->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<title>'), "{$path}: title");
        foreach (['name="description"', 'rel="canonical"', 'name="robots"', 'property="og:image"', 'application/ld+json', '<!DOCTYPE'] as $once) {
            $this->assertSame(1, substr_count($html, $once), "{$path}: {$once}");
        }
        $this->assertStringStartsWith('<!DOCTYPE html>', ltrim($html), $path);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $json);

        return [$html, collect(json_decode($json[1], true, flags: JSON_THROW_ON_ERROR)['@graph'])->keyBy('@type')->all()];
    }

    private function canonical(string $html): string
    {
        preg_match('#<link rel="canonical" href="([^"]+)"#', $html, $match);

        return $match[1];
    }

    public function test_every_page_has_one_clean_head(): void
    {
        $this->news()->publish();
        foreach (['/', '/blog', '/blog/rehber', '/tum-icerikler', '/kategoriler/konserler', '/etkinlikler', '/etkinlikler/madrigal-koln', '/iletisim', '/impressum', '/haberler', '/haberler/asgari-ucret', '/haberler/kategori/ekonomi', '/ara?query=rehber'] as $path) {
            [$html, $data] = $this->page($path);
            $this->assertStringStartsWith('https://almanyadayiz.de', $this->canonical($html), $path);
            $this->assertArrayHasKey('NewsMediaOrganization', $data);
        }
    }

    public function test_pages_that_exist_twice_name_one_address(): void
    {
        foreach ([
            '/' => '', '/?utm_source=x' => '', '/blog/rehber?fbclid=1' => '/blog/rehber', '/blog/all' => '/tum-icerikler',
            '/blog/categories/konserler' => '/kategoriler/konserler', '/etkinlikler/madrigal-koln?x=1' => '/etkinlikler/madrigal-koln',
        ] as $path => $expected) {
            $this->assertSame('https://almanyadayiz.de' . $expected, $this->canonical($this->page($path)[0]), $path);
        }
        $this->assertStringContainsString('noindex, follow', $this->page('/ara?query=rehber')[0]);
        $this->assertStringContainsString('noindex, follow', $this->page('/etkinlikler?city=koln')[0]);
        $this->assertStringNotContainsString('noindex', $this->page('/etkinlikler')[0]);
    }

    public function test_titles_and_authors_of_the_articles(): void
    {
        [$html, $data] = $this->page('/blog/rehber');
        $this->assertStringContainsString("<title>SEO rehber | Almanyadayız</title>", $html);
        $this->assertStringContainsString('content="Açıklama rehber"', $html);
        $this->assertSame('Rehber </script> Yazısı', $data['BlogPosting']['headline']);
        // The house account is no person
        $this->assertSame(['@id' => 'https://almanyadayiz.de/#organization'], $data['BlogPosting']['author']);
        $this->assertSame('Orhan Şanlı', $this->page('/blog/analiz')[1]['BlogPosting']['author']['name']);
        $this->get('/blog/taslak')->assertNotFound();
    }

    public function test_event_page(): void
    {
        [$html, $data] = $this->page('/etkinlikler/madrigal-koln');
        $event = $data['Event'];
        $this->assertSame('2027-01-08T21:00:00+01:00', $event['startDate']);
        // It ends after midnight
        $this->assertSame('2027-01-09T02:00:00+01:00', $event['endDate']);
        $this->assertSame(['@type' => 'Person', 'name' => 'Madrigal'], $event['performer']);
        $this->assertStringContainsString('<title>madrigal-koln | Almanyadayız</title>', $html);
        $this->assertSame(['@type' => 'PostalAddress', 'addressLocality' => 'Köln', 'addressCountry' => 'DE', 'postalCode' => '51063', 'streetAddress' => 'Schanzenstraße 6-20'], $event['location']['address']);
        $this->assertSame(['29.90', 'EUR', 'https://tickets.example/1'], [$event['offers']['price'], $event['offers']['priceCurrency'], $event['offers']['url']]);
        $this->assertSame('https://backend.berlindeyiz.de/storage/services/a.jpg', $event['image']);
        $this->assertStringContainsString('Bilet Al', $html);
        $this->assertStringContainsString('content="Madrigal Köln açıklaması"', $html);

        $this->get('/etkinlikler/onaysiz-koln')->assertNotFound();
        $this->get('/etkinlikler/duman-berlin')->assertRedirect('https://berlindeyiz.de/etkinlikler/duman-berlin')->assertStatus(301);
    }

    public function test_the_end_of_an_event_is_only_named_when_it_is_known(): void
    {
        $end = function (array $data): ?string {
            DB::connection('events')->table('services')->where('slug', 'madrigal-koln')->update($data);

            return $this->page('/etkinlikler/madrigal-koln')[1]['Event']['endDate'] ?? null;
        };
        $this->assertSame('2027-01-08T23:00:00+01:00', $end(['end_time' => '23:00:00']));
        $this->assertNull($end(['end_time' => '21:00:00']));
        $this->assertNull($end(['end_time' => null]));
        $this->assertSame('2027-01-10', $end(['date_to' => '2027-01-10']));

        Schema::connection('events')->drop('artists');
        $this->assertArrayNotHasKey('performer', $this->page('/etkinlikler/madrigal-koln')[1]['Event']);
    }

    public function test_event_list_and_its_filters(): void
    {
        $events = DB::connection('events')->table('services');
        $row    = (array) $events->where('slug', 'madrigal-koln')->first();
        unset($row['id']);
        $rows = [['slug' => 'potsdam-ucretsiz', 'title' => 'Potsdam ücretsiz', 'city_id' => 3, 'is_priced' => 0] + $row];
        foreach (range(1, 12) as $i) {
            $rows[] = ['slug' => "koln-{$i}", 'title' => "Köln {$i}"] + $row;
        }
        DB::connection('events')->table('services')->insert($rows);

        [$html] = $this->page('/etkinlikler');
        // No filter is chosen on its own, and only cities with events are offered
        $this->assertSame(0, preg_match('/<option[^>]*selected/', $html));
        $this->assertStringNotContainsString('Leer', $html);
        $this->assertStringNotContainsString('name="type"', $html);
        $this->assertStringNotContainsString('&amp;uuml;', $html);
        $this->assertStringContainsString('Türkçe', $html);
        $this->assertStringContainsString('Sonraki', $html);
        $this->assertStringNotContainsString('Showing', $html);

        // The filters stay on the next page
        $this->assertStringContainsString('city=koln&amp;page=2', $this->page('/etkinlikler?city=koln')[0]);
        $this->get('/etkinlikler?city=3')->assertOk()->assertSee('Potsdam ücretsiz')->assertDontSee('Köln 1');
        $this->get('/etkinlikler?price=free')->assertOk()->assertSee('Potsdam ücretsiz')->assertDontSee('Köln 1');
        $this->get('/etkinlikler?price=paid')->assertOk()->assertDontSee('Potsdam ücretsiz');
    }

    public function test_every_page_has_one_main_heading_and_no_cdn(): void
    {
        $this->news()->publish();
        Post::where('slug', 'rehber')->first()->update(['body' => '<h1>Metindeki başlık</h1><p>Metin</p>']);
        foreach (['/', '/blog', '/blog/rehber', '/tum-icerikler', '/kategoriler/konserler', '/etkinlikler', '/etkinlikler/madrigal-koln', '/iletisim', '/impressum', '/haberler', '/haberler/asgari-ucret', '/ara?query=rehber'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), $path);
            $this->assertDoesNotMatchRegularExpression('#cdn\.tailwindcss|jsdelivr|fonts\.g#', $html, $path);
        }
        foreach (['site.css', 'swiper.css', 'swiper.js', 'alpine.js', 'fonts/poppins-latin-400-normal.woff2'] as $file) {
            $this->assertFileExists(public_path("assets/{$file}"));
        }
    }

    public function test_large_images_get_a_small_copy(): void
    {
        $image = imagecreatetruecolor(2000, 1000);
        for ($i = 0; $i < 3000; $i++) {
            imagefilledellipse($image, random_int(0, 2000), random_int(0, 1000), 60, 60, random_int(0, 0xFFFFFF));
        }
        ob_start();
        imagejpeg($image, null, 95);
        Storage::disk('public')->put('foto.jpg', ob_get_clean());

        $url = ResizedImage::url('public', 'foto.jpg', 800);
        $this->assertStringContainsString('/resized/foto-800-', $url);
        $this->assertSame($url, ResizedImage::url('public', 'foto.jpg', 800));
        $this->assertCount(1, Storage::disk('public')->files('resized'));
        [$width, $height, $type] = getimagesizefromstring(Storage::disk('public')->get(Storage::disk('public')->files('resized')[0]));
        $this->assertSame([800, 400, IMAGETYPE_WEBP], [$width, $height, $type]);

        // The original stays in use when a copy is not possible
        Storage::disk('public')->put('bozuk.jpg', 'kein Bild');
        $this->assertStringEndsWith('/bozuk.jpg', ResizedImage::url('public', 'bozuk.jpg', 800));
        $this->assertStringEndsWith('/yok.jpg', ResizedImage::url('public', 'yok.jpg', 800));
        $this->assertNull(ResizedImage::url('public', null, 800));
    }

    public function test_the_site_works_without_berlindeyiz(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
        $this->get('/')->assertOk()->assertDontSee('Son Eklenen Etkinlikler');

        config(['database.connections.events.database' => '/does/not/exist']);
        DB::purge('events');
        $this->get('/sitemap.xml')->assertOk()->assertSee('/blog/rehber')->assertDontSee('/etkinlikler/madrigal');
    }

    public function test_the_site_works_before_the_migration(): void
    {
        foreach (['news_redirects', 'news_article_tag', 'news_tags', 'news_articles', 'news_categories'] as $table) {
            Schema::drop($table);
        }
        Schema::table('fblog_posts', fn (Blueprint $t) => $t->dropColumn(['short_answer', 'faq']));
        $this->get('/')->assertOk();
        $this->get('/blog/rehber')->assertOk();
    }

    public function test_sitemap_feeds_and_llms(): void
    {
        $this->news()->publish();
        $this->news(['slug' => 'gizli', 'noindex' => true])->publish();
        $this->news(['slug' => 'taslak-haber']);

        $xml  = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent());
        $urls = collect(iterator_to_array($xml->url, false))->map(fn ($u) => (string) $u->loc);
        foreach (['', '/blog/rehber', '/kategoriler/konserler', '/etkinlikler/madrigal-koln', '/haberler', '/haberler/asgari-ucret', '/haberler/kategori/ekonomi'] as $path) {
            $this->assertContains('https://almanyadayiz.de' . $path, $urls->all());
        }
        foreach (['taslak', 'duman-berlin', 'onaysiz-koln', 'gizli', 'taslak-haber'] as $slug) {
            $this->assertStringNotContainsString("/{$slug}", $urls->implode(' '));
        }

        $this->assertCount(2, simplexml_load_string($this->get('/feed.xml')->assertOk()->getContent())->channel->item);
        $this->assertCount(2, simplexml_load_string($this->get('/haberler/feed.xml')->assertOk()->getContent())->channel->item);
        $this->assertStringContainsString('<news:title>Asgari Ücret Artıyor</news:title>', $this->get('/news-sitemap.xml')->assertOk()->getContent());
        $this->travel(3)->days();
        $this->assertStringNotContainsString('<news:title>', $this->get('/news-sitemap.xml')->getContent());
        $this->get('/llms.txt')->assertOk()->assertSee('(https://almanyadayiz.de/haberler/asgari-ucret): Doğrudan cevap.', false);
    }

    public function test_news_appear_with_the_first_public_article(): void
    {
        $news = $this->news();
        $this->get('/')->assertOk()->assertDontSee('Güncel Haberler</h2>', false)->assertDontSee('href="' . route('news.index') . '"', false);
        $this->get('/haberler/asgari-ucret')->assertNotFound();
        $this->get('/haberler/kategori/ekonomi')->assertNotFound();

        $news->publish();
        $this->get('/')->assertSee('Asgari Ücret Artıyor')->assertSee('href="' . route('news.index') . '"', false);
        [$html, $data] = $this->page('/haberler/asgari-ucret');
        foreach (['Doğrudan cevap.', 'Ne zaman?', 'BMAS', '27 Aralık 2026, 11:00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertSame('2026-12-27T11:00:00+01:00', $data['NewsArticle']['datePublished']);
        $this->assertSame('Ne zaman?', $data['FAQPage']['mainEntity'][0]['name']);

        // A new address redirects, an archived article is gone
        $news->update(['slug' => 'yeni-adres']);
        $this->get('/haberler/asgari-ucret')->assertStatus(301)->assertRedirect('/haberler/yeni-adres');
        $news->update(['status' => NewsArticle::ARCHIVED]);
        $this->get('/haberler/yeni-adres')->assertStatus(410);
    }

    private function tool(string $name, array $arguments = [], bool $fails = false): array|string
    {
        $response = $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]], ['Authorization' => 'Bearer ' . self::KEY])->assertOk();
        $text     = (string) $response->json('result.content.0.text');
        $this->assertSame($fails, $response->json('result.isError'), $text);

        return $fails ? $text : json_decode($text, true);
    }

    public function test_news_through_mcp(): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(1200, 675));
        Http::fake(['https://93.184.215.14/a.png' => Http::response(ob_get_clean())]);

        $news = ['title' => 'Kira Desteği Artıyor', 'category' => 'konut', 'summary' => 'Özet', 'answer' => 'Cevap', 'content' => '<p>Metin <a href="/etkinlikler">link</a></p>', 'key_points' => ['Bir', 'İki'],
            'sources' => [['name' => 'BMWSB', 'url' => 'https://www.bmwsb.bund.de/a?x=1']], 'entities' => [['name' => 'Wohngeld', 'type' => 'Legislation']], 'tags' => ['Kira', 'kira'], 'image_url' => 'https://93.184.215.14/a.png', 'image_alt' => 'Ev', 'image_credit' => 'Foto'];
        $created = $this->tool('news_create', $news);
        $id      = $created['data']['id'];
        $this->assertSame(['draft', ['Kira'], true], [$created['data']['state'], $created['data']['tags'], $created['audit']['publishable']]);
        $this->assertStringContainsString('already used', $this->tool('news_create', ['title' => 'Aynı', 'sources' => [['name' => 'x', 'url' => 'https://bmwsb.bund.de/a']]], fails: true));

        $this->tool('news_publish', ['id' => $id, 'published_at' => '2026-12-28 09:00']);
        $this->get('/haberler/kira-destegi-artiyor')->assertNotFound();
        $this->travelTo('2026-12-28 08:01:00');
        $this->get('/haberler/kira-destegi-artiyor')->assertOk();

        // A public article cannot lose its sources, and is not deleted by mistake
        $this->assertStringContainsString('sources', $this->tool('news_update', ['id' => $id, 'sources' => []], fails: true));
        $this->tool('news_delete', ['id' => $id], fails: true);
        $this->tool('news_unpublish', ['id' => $id]);
        $this->tool('news_delete', ['id' => $id]);
        $this->assertSame(1, $this->tool('news_list', ['deleted_only' => true])['meta']['total']);
        $this->tool('news_restore', ['id' => $id]);
        $this->assertSame('draft', $this->tool('news_get', ['id' => $id])['data']['state']);

        $empty = $this->tool('news_create', ['title' => 'Eksik']);
        $this->assertStringContainsString('sources are missing', $this->tool('news_publish', ['id' => $empty['data']['id']], fails: true));
        $this->tool('news_create', ['title' => 'A', 'entities' => [['name' => 'x', 'type' => 'Yok']]], fails: true);
        $this->tool('news_create', ['title' => 'A', 'category' => 'yok'], fails: true);
        $this->tool('news_create', ['title' => 'Kategori', 'slug' => 'kategori'], fails: true);
        $this->tool('news_category_save', ['name' => 'Teknoloji']);
        $this->assertContains('teknoloji', array_column($this->tool('news_lookup')['categories'], 'slug'));
    }

    public function test_panel_pages_open(): void
    {
        $this->actingAs(User::first());
        Livewire::test(\App\Filament\Resources\NewsArticleResource\Pages\CreateNewsArticle::class)
            ->fillForm(['title' => 'Panel Haberi', 'slug' => 'panel-haberi', 'city' => 'Köln'])->call('create')->assertHasNoFormErrors();
        Livewire::test(\App\Filament\Resources\NewsArticleResource\Pages\EditNewsArticle::class, ['record' => NewsArticle::first()->id])
            ->assertActionExists('publish')->callAction('publish')->assertNotified('The news is not complete');
        Livewire::test(\App\Filament\Resources\NewsArticleResource\Pages\ListNewsArticles::class)->assertCanSeeTableRecords(NewsArticle::all());
        Livewire::test(\App\Filament\Resources\NewsCategoryResource\Pages\ManageNewsCategories::class)->assertSee('Ekonomi');

        $post = Post::where('slug', 'rehber')->first();
        Livewire::test(\App\Filament\Resources\PostResource\Pages\EditPost::class, ['record' => $post->id])
            ->assertFormSet(['title' => $post->title, 'short_answer' => null])
            ->fillForm(['short_answer' => 'Panelden cevap', 'faq' => [['question' => 'S', 'answer' => 'C']]])
            ->call('save')->assertHasNoFormErrors(['short_answer', 'faq']);
    }
}
