@php
    $page = $articles->currentPage() > 1 ? ' - Sayfa ' . $articles->currentPage() : '';
    $heading = $category ? $category->name . ' Haberleri' : 'Almanya Haberleri';
    $intro = $category?->description ?: "Almanya'da yaşayan Türkleri ilgilendiren güncel haberler: oturum, iş, konut, eğitim, sağlık ve daha fazlası.";
@endphp
@section('title', ($category?->meta_title ?: $heading) . $page . ' | Almanyadayız')
@section('description', $category?->meta_description ?: $intro)
@section('json_ld'){!! json_encode([\App\Support\Seo::breadcrumb(['Haberler' => \App\Support\Seo::url('haberler')] + ($category ? [$category->name => $category->publicUrl()] : []))]) !!}@endsection

<x-blog-layout>
    <div class="bg-gradient-to-br from-orange-50 via-white to-amber-50 border-b border-orange-100">
        <div class="max-w-7xl mx-auto px-4 py-12 text-center">
            <h1 class="text-4xl md:text-5xl font-extrabold text-gray-900 tracking-tight mb-4">{{ $heading }}</h1>
            <p class="text-gray-600 text-lg max-w-2xl mx-auto">{{ $intro }}</p>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 py-12">
        @if($categories->count() > 1)
            <nav aria-label="Haber kategorileri" class="flex flex-wrap justify-center gap-2 mb-10">
                <a href="{{ route('news.index') }}" class="rounded-full border px-4 py-2 text-sm font-semibold transition {{ $category ? 'border-gray-200 text-gray-700 hover:bg-gray-50' : 'border-orange-500 bg-orange-500 text-white' }}">Tümü</a>
                @foreach($categories as $c)
                    <a href="{{ route('news.category', $c->slug) }}" class="rounded-full border px-4 py-2 text-sm font-semibold transition {{ $category?->is($c) ? 'border-orange-500 bg-orange-500 text-white' : 'border-gray-200 text-gray-700 hover:bg-gray-50' }}">{{ $c->name }}</a>
                @endforeach
            </nav>
        @endif

        @if($articles->isEmpty())
            <p class="py-16 text-center text-lg text-gray-500">Yakında burada haberler olacak.</p>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
                @foreach($articles as $article)
                    <x-news-card :article="$article" />
                @endforeach
            </div>
            <div class="mt-12">{{ $articles->links() }}</div>
        @endif
    </div>
</x-blog-layout>
