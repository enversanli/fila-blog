@php $date = fn ($d) => $d->copy()->timezone(config('news.timezone'))->locale('tr')->translatedFormat('d F Y, H:i'); @endphp
@section('title', ($article->meta_title ?: $article->title) . ' | Almanyadayız')
@section('description', $article->meta_description ?: $article->summary)
@section('keywords', $article->tags->pluck('name')->implode(', '))
@if($article->image)
    @section('og_image', $article->imageUrl())
@endif
@if($article->noindex)
    @section('robots', 'noindex, follow')
@endif
@section('json_ld'){!! json_encode($jsonLd) !!}@endsection

<x-blog-layout>
    <div class="max-w-3xl mx-auto px-4 py-8">
        <nav aria-label="Sayfa yolu" class="mb-6 flex flex-wrap gap-2 text-sm font-semibold text-gray-500">
            <a href="/" class="hover:text-orange-600">Anasayfa</a><span>/</span>
            <a href="{{ route('news.index') }}" class="hover:text-orange-600">Haberler</a>
            @if($article->category)
                <span>/</span><a href="{{ route('news.category', $article->category->slug) }}" class="hover:text-orange-600">{{ $article->category->name }}</a>
            @endif
        </nav>

        <h1 class="mb-4 text-3xl md:text-4xl font-extrabold leading-tight tracking-tight text-gray-900">{{ $article->title }}</h1>
        <p class="mb-4 text-lg leading-relaxed text-gray-600">{{ $article->summary }}</p>
        <p class="mb-6 text-sm text-gray-500">
            {{ $article->author_name ?: 'Almanyadayız' }}
            · <time datetime="{{ \App\Support\Seo::date($article->published_at) }}">{{ $date($article->published_at) }}</time>
            @if($article->modified_at)
                · Güncelleme: <time datetime="{{ \App\Support\Seo::date($article->modified_at) }}">{{ $date($article->modified_at) }}</time>
            @endif
            · {{ $article->readingMinutes() }} dk okuma
        </p>

        @if($article->image)
            <figure class="mb-8">
                <img src="{{ \App\Support\ResizedImage::url('public', $article->image, 1200) }}" alt="{{ $article->image_alt }}" fetchpriority="high"
                     @if($article->image_width) width="{{ $article->image_width }}" height="{{ $article->image_height }}" @endif
                     class="w-full h-auto rounded-2xl">
                @if($article->image_caption || $article->image_credit)
                    <figcaption class="mt-2 text-xs text-gray-500">{{ implode(' ', array_filter([$article->image_caption, $article->image_credit ? "Fotoğraf: {$article->image_credit}" : null])) }}</figcaption>
                @endif
            </figure>
        @endif

        @if($article->correction_note)
            <p class="mb-8 rounded-2xl border border-gray-200 bg-gray-50 p-5 text-sm text-gray-700"><strong>Düzeltme:</strong> {{ $article->correction_note }}</p>
        @endif

        <x-short-answer :text="$article->answer" />

        @if($article->key_points)
            <div class="mb-8">
                <h2 class="mb-3 text-xl font-bold text-gray-900">Öne çıkanlar</h2>
                <ul class="list-disc space-y-2 pl-6 leading-relaxed text-gray-700">
                    @foreach($article->key_points as $point)<li>{{ $point }}</li>@endforeach
                </ul>
            </div>
        @endif

        <article class="news-text">{!! $article->content !!}</article>

        @if($article->faq)
            <x-faq :items="$article->faq" />
        @endif

        <section class="mt-10">
            <h2 class="mb-3 text-xl font-bold text-gray-900">Kaynaklar</h2>
            <ul class="list-disc space-y-1 pl-6 text-sm text-gray-700">
                @foreach($article->sources ?? [] as $source)
                    <li><a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="text-orange-600 underline">{{ $source['name'] }}{{ isset($source['title']) ? ': ' . $source['title'] : '' }}</a></li>
                @endforeach
            </ul>
        </section>
    </div>

    @if($related->isNotEmpty())
        <section class="max-w-7xl mx-auto px-4 pb-12 pt-6">
            <h2 class="mb-6 text-2xl font-bold text-gray-900">İlgili haberler</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
                @foreach($related as $item)<x-news-card :article="$item" />@endforeach
            </div>
        </section>
    @endif

    <style>
        .news-text ul { list-style: disc; padding-left: 1.5rem; margin-bottom: 1rem; }
        .news-text ol { list-style: decimal; padding-left: 1.5rem; margin-bottom: 1rem; }
        .news-text h2, .news-text h3 { margin-top: 1.5rem; }
        .news-text a { color: #ea580c; text-decoration: underline; }
        .news-text blockquote { border-left: 4px solid #fdba74; padding-left: 1rem; margin-bottom: 1rem; }
        .news-text table { display: block; overflow-x: auto; }
        .news-text img { max-width: 100%; height: auto; border-radius: 1rem; }
    </style>
</x-blog-layout>
