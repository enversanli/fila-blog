@php $seo = \App\Support\Seo::class; @endphp
# {{ config('site.name') }}

> {!! config('site.description') !!}

Site Türkçedir. Berlin etkinlikleri kardeş sitemiz https://berlindeyiz.de üzerindedir.

## Ana sayfalar

- [Etkinlikler]({{ $seo::url('etkinlikler') }}): Almanya'daki Türk konserleri ve etkinlikleri
- [Yazılar]({{ $seo::url('tum-icerikler') }}): Rehberler ve analizler
@if($news->isNotEmpty())
- [Haberler]({{ $seo::url('haberler') }}): Almanya'da yaşayan Türkleri ilgilendiren haberler

## Son haberler

@foreach($news as $a)
- [{!! $a->title !!}]({{ $a->publicUrl() }}): {!! $a->answer !!}
@endforeach
@endif

## Yazılar

@foreach($posts as $p)
- [{!! $p->title !!}]({{ $seo::url('blog/' . $p->slug) }}): {!! $p->short_answer ?: $seo::text($p->seoDetail?->description ?: $p->sub_title, 300) !!}
@endforeach
