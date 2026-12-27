{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>
<title>{{ $title }}</title><link>{{ $link }}</link><description>{{ config('site.description') }}</description><language>tr</language>
<atom:link href="{{ $self }}" rel="self" type="application/rss+xml"/>
@foreach($items as $item)
<item><title>{{ $item['title'] }}</title><link>{{ $item['url'] }}</link><guid isPermaLink="true">{{ $item['url'] }}</guid><pubDate>{{ $item['date']?->toRfc2822String() }}</pubDate><description>{{ $item['text'] }}</description></item>
@endforeach
</channel></rss>
