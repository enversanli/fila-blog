{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">
@foreach($articles as $a)
<url><loc>{{ $a->publicUrl() }}</loc><news:news><news:publication><news:name>{{ config('site.name') }}</news:name><news:language>tr</news:language></news:publication><news:publication_date>{{ \App\Support\Seo::date($a->published_at) }}</news:publication_date><news:title>{{ $a->title }}</news:title></news:news></url>
@endforeach
</urlset>
