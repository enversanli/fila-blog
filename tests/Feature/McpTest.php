<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Slider;
use App\Models\User;
use Firefly\FilamentBlog\Models\Category;
use Firefly\FilamentBlog\Models\NewsLetter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class McpTest extends TestCase
{
    private const KEY = 'connector-key-connector-key-connector-key';

    // A public IP as host, so that the tests need no DNS
    private const IMAGE = 'https://93.184.215.14/kapak.png';

    protected function setUp(): void
    {
        parent::setUp();

        // Always an empty database in memory, never the local one
        config([
            'database.default'              => 'mcp_test',
            'database.connections.mcp_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'services.mcp.key'              => self::KEY,
        ]);
        DB::purge('mcp_test');
        $this->artisan('migrate')->assertSuccessful();

        Storage::fake('public');
        Storage::fake('sliders');
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([self::IMAGE => Http::response($this->png(2400, 1200)), 'https://93.184.215.14/yok.png' => Http::response('', 404), 'https://93.184.215.14/sayfa' => Http::response('<html>')]);

        User::forceCreate(['name' => 'Yönetici', 'email' => 'a@example.com', 'password' => 'x']);
        User::forceCreate(['name' => 'Orhan Şanlı', 'email' => 'o@example.com', 'password' => 'x']);
        Category::create(['name' => 'Yaşam', 'slug' => 'yasam']);
    }

    private function png(int $width, int $height): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return ob_get_clean();
    }

    private function rpc(string $method, array $params = [], ?string $key = self::KEY)
    {
        return $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params], $key ? ['Authorization' => "Bearer {$key}"] : []);
    }

    private function tool(string $name, array $arguments = [], bool $fails = false): array|string
    {
        $response = $this->rpc('tools/call', ['name' => $name, 'arguments' => $arguments])->assertOk();
        $text     = (string) $response->json('result.content.0.text');
        $this->assertSame($fails, $response->json('result.isError'), $text);

        return $fails ? $text : json_decode($text, true);
    }

    private function article(array $data = []): array
    {
        return $data + [
            'title'           => 'Almanya\'da Kira Sözleşmesi',
            'sub_title'       => 'Kısa giriş',
            'body'            => '<h2>Nelere bakmalı?</h2><p>Metin <a href="/tum-icerikler">burada</a>.</p>',
            'categories'      => ['Yaşam'],
            'short_answer'    => 'Kısa cevap metni.',
            'faq'             => [['question' => 'Depozito ne kadar?', 'answer' => 'En çok üç aylık soğuk kira.']],
            'tags'            => ['Kira', 'kira', 'Ev Arama'],
            'cover_url'       => self::IMAGE,
            'cover_alt'       => 'Bir apartman',
            'seo_title'       => 'Almanya\'da Kira Sözleşmesi Rehberi',
            'seo_description' => str_repeat('a', 145),
            'seo_keywords'    => ['kira sözleşmesi'],
        ];
    }

    public function test_only_the_right_key_in_the_header_is_accepted(): void
    {
        $this->rpc('tools/list', key: null)->assertUnauthorized();
        $this->rpc('tools/list', key: 'wrong')->assertUnauthorized();
        $this->postJson('/api/mcp?token=' . self::KEY, [])->assertUnauthorized();
        $this->get('/api/mcp')->assertStatus(405);

        // Not configured never means open
        foreach ([null, '', 'short'] as $key) {
            config(['services.mcp.key' => $key]);
            $this->rpc('tools/list', key: $key)->assertStatus(503);
        }
    }

    public function test_handshake_and_tool_list(): void
    {
        $this->rpc('initialize', ['protocolVersion' => '2025-06-18'])->assertJsonPath('result.protocolVersion', '2025-06-18')->assertJsonPath('result.serverInfo.name', 'almanyadayiz');
        $this->assertStringContainsString('"result":{}', $this->rpc('ping')->getContent());
        $this->rpc('nothing')->assertJsonPath('error.code', -32601);
        $this->rpc('tools/call', ['name' => 'save'])->assertJsonPath('error.code', -32602);
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['Authorization' => 'Bearer ' . self::KEY])->assertStatus(202);

        $list = $this->rpc('tools/list');
        $this->assertStringContainsString('"properties":{}', $list->getContent());
        $tools = collect($list->json('result.tools'))->keyBy('name');
        $this->assertSame(['title', 'body'], $tools['post_create']['inputSchema']['required']);
        foreach ($tools as $name => $tool) {
            $this->assertTrue(method_exists(str_starts_with($name, 'news_') ? \App\Mcp\NewsTools::class : \App\Mcp\BlogTools::class, str($name)->camel()), $name);
        }
    }

    public function test_an_article_is_a_draft_until_it_is_published(): void
    {
        NewsLetter::create(['email' => 'abone@example.com']);
        $created = $this->tool('post_create', $this->article());
        $this->assertSame([], $created['check']['missing']);
        $this->assertSame('https://almanyadayiz.de/blog/almanyada-kira-sozlesmesi', $created['data']['url']);
        $this->assertSame(['Kira', 'Ev Arama'], $created['data']['tags']);
        $this->assertSame('Yönetici', $created['data']['author']);

        $post = Post::first();
        $this->get('/blog/almanyada-kira-sozlesmesi')->assertNotFound();
        // The panel accepts covers up to 1920 x 1004
        [$width, $height] = getimagesize(Storage::disk('public')->path($post->cover_photo_path));
        $this->assertSame([1920, 960], [$width, $height]);

        $this->tool('post_publish', ['id' => $post->id]);
        $this->get('/blog/almanyada-kira-sozlesmesi')->assertOk()
            ->assertSee('Nelere bakmalı?')->assertSee('Kira Sözleşmesi Rehberi')->assertSee('Bir apartman')
            ->assertSee('Kısa cevap metni.')->assertSee('Depozito ne kadar?')->assertSee('"@type":"FAQPage"', false);
        Mail::assertNothingOutgoing();

        $first = $post->fresh()->published_at;
        $this->tool('post_unpublish', ['id' => $post->id]);
        $this->get('/blog/almanyada-kira-sozlesmesi')->assertNotFound();
        $this->travel(3)->days();
        $this->tool('post_publish', ['id' => $post->id]);
        $this->assertEquals($first, $post->fresh()->published_at);
    }

    public function test_an_incomplete_article_is_not_published(): void
    {
        $id    = $this->tool('post_create', ['title' => 'Eksik', 'body' => '<p>Metin</p>'])['data']['id'];
        $error = $this->tool('post_publish', ['id' => $id], fails: true);
        foreach (['category', 'cover image', 'alt text', 'seo_title', 'seo_description'] as $word) {
            $this->assertStringContainsString($word, $error);
        }
        $this->assertSame('pending', Post::find($id)->status->value);
        $this->assertSame(1, $this->tool('posts_list', ['incomplete_only' => true])['meta']['total']);
    }

    public function test_the_address_of_a_public_article_cannot_change(): void
    {
        $id = $this->tool('post_create', $this->article())['data']['id'];
        $this->tool('post_update', ['id' => $id, 'slug' => 'kira-rehberi']);
        $this->tool('post_publish', ['id' => $id]);

        $this->assertStringContainsString('Google', $this->tool('post_update', ['id' => $id, 'slug' => 'yeni', 'title' => 'Yeni Başlık'], fails: true));
        $this->tool('post_unpublish', ['id' => $id]);
        $this->tool('post_update', ['id' => $id, 'slug' => 'yeni'], fails: true);
        // A new title keeps the address
        $this->tool('post_update', ['id' => $id, 'title' => 'Yeni Başlık']);
        $this->assertSame(['Yeni Başlık', 'kira-rehberi'], array_values(Post::find($id)->only(['title', 'slug'])));
    }

    public function test_an_update_changes_only_what_is_sent(): void
    {
        $id = $this->tool('post_create', $this->article())['data']['id'];
        $this->tool('post_publish', ['id' => $id]);
        $before = $this->tool('post_get', ['id' => $id])['data'];
        $after  = $this->tool('post_update', ['id' => $id, 'seo_title' => 'Kira Sözleşmesi: Dikkat Edilecekler'])['data'];
        $this->assertSame('Kira Sözleşmesi: Dikkat Edilecekler', $after['seo_title']);
        $this->assertSame(array_diff_key($before, ['seo_title' => 1, 'updated_at' => 1]), array_diff_key($after, ['seo_title' => 1, 'updated_at' => 1]));

        // A failed update changes nothing, not even the fields before the error
        $this->tool('post_update', ['id' => $id, 'title' => 'Başka', 'categories' => ['Yok']], fails: true);
        $this->tool('post_update', ['id' => $id, 'title' => 'Başka', 'categories' => []], fails: true);
        $this->assertSame($after['title'], Post::find($id)->title);
        $this->assertCount(1, Post::find($id)->categories);
    }

    public function test_wrong_input_is_explained(): void
    {
        $this->tool('post_create', $this->article());
        $this->assertStringContainsString('already used', $this->tool('post_create', $this->article(), fails: true));
        $this->assertStringContainsString('already used', $this->tool('post_create', $this->article(['title' => 'Almanyada kira sözleşmesi!']), fails: true));
        $this->assertStringContainsString('body', $this->tool('post_create', ['title' => 'X'], fails: true));
        $this->tool('post_create', $this->article(['title' => 'A', 'author' => 'Kimse']), fails: true);
        $this->tool('post_create', $this->article(['title' => 'A', 'redirect_url' => 'https://example.com']), fails: true);
        $this->tool('post_get', ['id' => 99], fails: true);
        $this->tool('post_create', $this->article(['title' => 'A', 'faq' => [['question' => 'Yalnızca soru']]]), fails: true);
        foreach (['https://93.184.215.14/yok.png', 'https://93.184.215.14/sayfa', 'http://93.184.215.14/a.png', 'https://127.0.0.1/a.png', 'https://10.0.0.5/a.png', 'https://169.254.169.254/a', 'https://localhost/a.png'] as $url) {
            $this->tool('post_create', $this->article(['title' => 'A', 'cover_url' => $url]), fails: true);
        }
        $this->assertSame(1, Post::count());
    }

    public function test_redirects_into_the_internal_network_are_not_followed(): void
    {
        Http::fake(['https://93.184.215.15/a.png' => Http::response('', 302, ['Location' => 'https://127.0.0.1/a.png']), 'https://93.184.215.15/b.png' => Http::response('', 302, ['Location' => self::IMAGE])]);
        $this->assertStringContainsString('not allowed', $this->tool('post_create', $this->article(['cover_url' => 'https://93.184.215.15/a.png']), fails: true));
        $this->tool('post_create', $this->article(['cover_url' => 'https://93.184.215.15/b.png']));
    }

    public function test_scripts_never_reach_the_page(): void
    {
        $id   = $this->tool('post_create', $this->article(['body' => '<h1>Başlık</h1><script>alert(1)</script><p onclick="x()">Metin</p><img src="https://a.de/x.png" alt="x" onerror="alert(2)"><table><tbody><tr><td>Hücre</td></tr></tbody></table><iframe src="https://evil.example"></iframe><p><a href="javascript:alert(3)">kötü</a></p>']))['data']['id'];
        $body = Post::find($id)->body;
        $this->assertStringNotContainsString('alert(1)', $body);
        $this->assertStringNotContainsString('<h1', $body);
        $this->tool('post_publish', ['id' => $id]);
        $page = $this->get('/blog/almanyada-kira-sozlesmesi')->assertOk()->assertSee('Hücre')->getContent();
        foreach (['alert(1)', 'alert(2)', 'alert(3)', 'onclick="x()"', 'evil.example'] as $bad) {
            $this->assertStringNotContainsString($bad, $page);
        }
    }

    public function test_lists_search_and_categories(): void
    {
        $this->tool('post_create', $this->article());
        $this->assertSame(1, $this->tool('posts_list', ['search' => 'kira apartman'])['meta']['total'] + $this->tool('posts_list', ['search' => 'kira metin'])['meta']['total']);
        $this->assertSame(0, $this->tool('posts_list', ['status' => 'published'])['meta']['total']);
        $this->assertSame(1, $this->tool('posts_list', ['category' => 'yasam'])['meta']['total']);
        $lookup = $this->tool('blog_lookup');
        $this->assertSame([['name' => 'Yaşam', 'slug' => 'yasam', 'posts' => 1]], $lookup['categories']);
        $this->tool('category_create', ['name' => 'Yaşam']);
        $this->tool('category_create', ['name' => 'Sağlık']);
        $this->assertSame(2, Category::count());
    }

    public function test_sliders(): void
    {
        $this->tool('slider_save', ['title' => 'Mero'], fails: true);
        $this->tool('slider_save', ['image_url' => self::IMAGE], fails: true);
        $slide = $this->tool('slider_save', ['title' => 'Mero', 'image_url' => self::IMAGE, 'alt_text' => 'Sahne', 'link' => 'https://berlindeyiz.de/etkinlikler/mero', 'end_date' => '2027-06-20'])['data'];
        $this->assertTrue($slide['visible']);
        Storage::disk('sliders')->assertExists(Slider::first()->image);

        $this->tool('slider_save', ['id' => $slide['id'], 'start_date' => '2028-01-01'], fails: true);
        $changed = $this->tool('slider_save', ['id' => $slide['id'], 'end_date' => '2020-01-01'])['data'];
        $this->assertFalse($changed['visible']);
        $this->assertSame('Sahne', $changed['alt_text']);
        $this->assertCount(1, $this->tool('sliders_list')['data']);
    }
}
