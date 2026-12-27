@if($articles->isNotEmpty())
    <div class="container mx-auto px-4 pt-12 md:pt-16">
        <div class="flex flex-row justify-between items-end mb-10 gap-4">
            <div>
                <h2 class="text-3xl md:text-4xl font-extrabold text-gray-900 tracking-tight">Güncel Haberler</h2>
                <div class="h-1.5 w-20 bg-orange-500 rounded-full mt-3"></div>
            </div>
            <a href="{{ route('news.index') }}" class="text-sm font-semibold text-orange-500 hover:text-orange-600 transition-colors">Tüm Haberler</a>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
            @foreach($articles as $article)<x-news-card :article="$article" />@endforeach
        </div>
    </div>
@endif
