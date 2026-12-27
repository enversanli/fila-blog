# almanyadayiz.de

Türkçe rehber ve blog sitesi. Laravel 11, Filament 3, `firefly/filament-blog`. Panel: `/admin`.

- Yazılar `App\Models\Post`, tablo `fblog_posts`. SEO alanları ayrı tabloda: `fblog_seo_details`. Taslaklar (`pending`) ziyaretçiye 404 verir.
- Etkinlikler bu projede tutulmaz: `/etkinlikler` berlindeyiz veritabanını `events` bağlantısıyla doğrudan okur, ana sayfadaki son etkinlikler `backend.berlindeyiz.de` API'sinden gelir.
- Yayınlanmış bir yazının adresi değiştirilmez, yönlendirme yoktur ve Google sırası kaybolur.

## Haberler

- `/haberler`, `/haberler/{adres}`, `/haberler/kategori/{slug}`, `/haberler/feed.xml`. Model `NewsArticle`, kurallar `app/Services/News/NewsAudit.php`, ayarlar `config/news.php`.
- Yeni haber taslaktır. Kaynak, özet, kısa cevap, görsel gibi zorunlu alanlar eksikse yayınlanamaz. Yayın saati ileri bir tarihse haber o saatte kendiliğinden görünür.
- Yayınlanmış haberin adresi değişirse eskisi 301 ile yenisine gider, arşivlenen haber 410 verir.
- Menüdeki "Haberler" bağlantısı ve ana sayfadaki haber bölümü ilk yayınlanan haberle görünür.

## SEO

- Site adı, adresi ve logosu `config/site.php`. Canonical ve JSON-LD tek yerden gelir: `app/Support/Seo.php`. Sayfa kendi verisini `json_ld` bölümüyle ekler.
- Canonical, açıklama ve robots etiketi yalnızca `layouts/app.blade.php` içinde basılır. Sayfaya ikinci kez yazılmaz.
- `/sitemap.xml`, `/news-sitemap.xml`, `/feed.xml`, `/llms.txt` (`FeedController`) veritabanından üretilir. Berlin etkinlikleri haritada yoktur, berlindeyiz.de'ye yönlenir.
- Yazılarda isteğe bağlı `short_answer` (Kısaca kutusu) ve `faq` (sık sorulan sorular) alanları vardır.

## MCP

- Uzak MCP sunucusu: `POST /api/mcp` (`McpController`). Giriş: `Authorization: Bearer <MCP_CONNECTOR_KEY>`, anahtar sunucunun `.env` dosyasındadır ve en az 32 karakterdir.
- Araçlar ve kuralları `app/Mcp/BlogTools.php` (yazılar, kategoriler, ana sayfa slaytları) ve `app/Mcp/NewsTools.php` (haberler) içindedir. Yeni araç, `definitions()` listesine ve aynı adlı `protected` metoda eklenir. Kalıcı silme yoktur, panelden yapılır.
- Yeni yazı her zaman taslaktır. Kategori, kapak, alt metin ve SEO alanları olmadan yayınlanamaz. MCP ile yayınlanınca bülten e-postası gitmez, panelden yayınlanarak oluşturulan yazıda gider.
- Kapak görseli için berlindeyiz medya havuzundaki dosyanın adresi de verilebilir.

Test: `php artisan test`. Bellekte boş bir veritabanı kullanır.
