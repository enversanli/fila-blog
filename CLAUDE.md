# almanyadayiz.de

Türkçe rehber ve blog sitesi. Laravel 11, Filament 3, `firefly/filament-blog`. Panel: `/admin`.

- Yazılar `App\Models\Post`, tablo `fblog_posts`. SEO alanları ayrı tabloda: `fblog_seo_details`. Taslaklar (`pending`) ziyaretçiye 404 verir.
- Etkinlikler bu projede tutulmaz: `/etkinlikler` berlindeyiz veritabanını `events` bağlantısıyla doğrudan okur, ana sayfadaki son etkinlikler `backend.berlindeyiz.de` API'sinden gelir.
- Yayınlanmış bir yazının adresi değiştirilmez, yönlendirme yoktur ve Google sırası kaybolur.

## MCP

- Uzak MCP sunucusu: `POST /api/mcp` (`McpController`). Giriş: `Authorization: Bearer <MCP_CONNECTOR_KEY>`, anahtar sunucunun `.env` dosyasındadır ve en az 32 karakterdir.
- Araçlar ve kuralları `app/Mcp/BlogTools.php` içindedir: yazılar, kategoriler, ana sayfa slaytları. Kalıcı silme yoktur, panelden yapılır.
- Yeni yazı her zaman taslaktır. Kategori, kapak, alt metin ve SEO alanları olmadan yayınlanamaz. MCP ile yayınlanınca bülten e-postası gitmez, panelden yayınlanarak oluşturulan yazıda gider.
- Kapak görseli için berlindeyiz medya havuzundaki dosyanın adresi de verilebilir.

Test: `php artisan test --filter=McpTest`. Bellekte boş bir veritabanı kullanır.
