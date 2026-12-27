{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach($urls as [$url, $date])
<url><loc>{{ $url }}</loc>@if($date)<lastmod>{{ $date }}</lastmod>@endif</url>
@endforeach
</urlset>
