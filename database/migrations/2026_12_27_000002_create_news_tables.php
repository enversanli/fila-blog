<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CATEGORIES = [
        ['almanya', 'Almanya', 'Almanya genelinden, günlük hayatı etkileyen haberler.'],
        ['avrupa', 'Avrupa', 'Avrupa Birliği ve komşu ülkelerden, Almanya\'da yaşayanları ilgilendiren haberler.'],
        ['goc-ve-vatandaslik', 'Göç ve Vatandaşlık', 'Oturum, vize, vatandaşlık ve resmi işlemlerle ilgili gelişmeler.'],
        ['siyaset', 'Siyaset', 'Almanya ve eyalet siyasetinden gelişmeler.'],
        ['ekonomi', 'Ekonomi', 'Ücretler, fiyatlar, vergiler ve iş hayatı.'],
        ['konut', 'Konut', 'Kira, konut piyasası ve kiracı hakları.'],
        ['egitim', 'Eğitim', 'Okul, üniversite, kreş ve dil kursu haberleri.'],
        ['saglik', 'Sağlık', 'Sağlık sistemi ve sigorta ile ilgili haberler.'],
        ['ulasim', 'Ulaşım', 'Tren, toplu taşıma, uçuş ve yol haberleri.'],
        ['guvenlik', 'Güvenlik', 'Polis, itfaiye ve güvenlik haberleri.'],
        ['kultur-sanat', 'Kültür ve Sanat', 'Kültür, sanat ve topluluk haberleri.'],
        ['spor', 'Spor', 'Almanya spor gündemi ve Türk sporcular.'],
    ];

    public function up(): void
    {
        Schema::create('news_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('news_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('news_category_id')->nullable()->constrained('news_categories')->restrictOnDelete();
            $table->string('city', 100)->nullable();
            $table->string('author_name')->nullable();

            $table->string('title');
            $table->string('slug')->unique();
            $table->text('summary')->nullable();
            $table->text('answer')->nullable();
            $table->longText('content')->nullable();
            $table->json('key_points')->nullable();
            $table->json('faq')->nullable();
            $table->json('sources')->nullable();
            $table->json('entities')->nullable();

            $table->string('image')->nullable();
            $table->unsignedInteger('image_width')->nullable();
            $table->unsignedInteger('image_height')->nullable();
            $table->string('image_alt')->nullable();
            $table->string('image_caption', 500)->nullable();
            $table->string('image_credit')->nullable();

            $table->string('focus_keyword')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->boolean('noindex')->default(false);

            $table->string('status', 20)->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_breaking')->default(false);
            $table->dateTime('published_at')->nullable();
            $table->dateTime('modified_at')->nullable();
            $table->text('correction_note')->nullable();

            $table->unsignedInteger('word_count')->default(0);
            $table->unsignedInteger('read_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'published_at']);
        });

        Schema::create('news_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('news_article_tag', function (Blueprint $table) {
            $table->foreignId('news_article_id')->constrained('news_articles')->cascadeOnDelete();
            $table->foreignId('news_tag_id')->constrained('news_tags')->cascadeOnDelete();
            $table->primary(['news_article_id', 'news_tag_id']);
        });

        // Old slugs of articles, so that a changed address can answer with a 301
        Schema::create('news_redirects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('news_article_id')->constrained('news_articles')->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->timestamps();
        });

        // Deploys only run migrations, so the first categories are created here
        DB::table('news_categories')->insert(array_map(fn (array $c, int $i) => [
            'slug'        => $c[0],
            'name'        => $c[1],
            'description' => $c[2],
            'sort_order'  => ($i + 1) * 10,
            'created_at'  => now(),
            'updated_at'  => now(),
        ], self::CATEGORIES, array_keys(self::CATEGORIES)));
    }

    public function down(): void
    {
        Schema::dropIfExists('news_redirects');
        Schema::dropIfExists('news_article_tag');
        Schema::dropIfExists('news_tags');
        Schema::dropIfExists('news_articles');
        Schema::dropIfExists('news_categories');
    }
};
