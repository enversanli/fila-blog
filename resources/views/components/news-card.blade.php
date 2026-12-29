@props(['article'])
<a href="{{ route('news.show', $article->slug) }}"
   class="group flex flex-col h-full bg-white rounded-2xl border border-gray-100 shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-300 overflow-hidden">
    <div class="relative overflow-hidden aspect-[16/9] bg-orange-50">
        @if($article->image)
            <img src="{{ \App\Support\ResizedImage::url('public', $article->image, 800) }}" alt="{{ $article->image_alt }}" loading="lazy"
                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
        @endif
        @if($article->is_breaking)
            <span class="absolute top-4 left-4 bg-red-600 text-white text-xs font-bold px-3 py-1 rounded-lg">Son dakika</span>
        @endif
    </div>
    <div class="p-6 flex flex-col flex-1">
        <p class="mb-2 text-xs font-semibold text-orange-600">
            {{ $article->category?->name }}
            <span class="font-normal text-gray-500">· {{ $article->published_at->timezone(config('news.timezone'))->locale('tr')->translatedFormat('d F Y') }}</span>
        </p>
        <h3 class="mb-3 text-xl font-bold leading-tight text-gray-900 group-hover:text-orange-600 transition-colors">{{ $article->title }}</h3>
        <p class="text-sm leading-relaxed text-gray-600 line-clamp-3">{{ $article->summary }}</p>
    </div>
</a>
