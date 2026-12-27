@section('title', $category->name . ($posts->currentPage() > 1 ? ' - Sayfa ' . $posts->currentPage() : '') . ' | Almanyadayız')
@section('description', $category->name . ' kategorisindeki yazılar: Almanya\'da yaşayan Türkler için güncel içerikler ve rehberler.')
@section('json_ld'){!! json_encode([\App\Support\Seo::breadcrumb([$category->name => \App\Support\Seo::url('kategoriler/' . $category->slug)])]) !!}@endsection
<x-blog-layout>
    <section>
        <header class="container mx-auto mb-4 max-w-[800px] px-6 pb-4 mt-10 text-center">
            <h1 class="inherits-color text-balance leading-tighter relative z-10 text-3xl font-semibold tracking-tight">
                {{ $category->name }}
            </h1>
        </header>
    </section>
    <section class="pb-16 pt-8">
        <div class="container mx-auto">
            <div class="grid gap-x-14 gap-y-14 sm:grid-cols-3">
                @forelse ($posts as $post)
                   <x-blog-card :post="$post"/>
                    @empty
                    <div class="mx-auto col-span-3">
                        <div class="flex items-center justify-center">
                            <p class="text-2xl font-semibold text-gray-300">Sonuç Bulunamadı</p>
                        </div>
                    </div>
                @endforelse
            </div>
            <div class="mt-20">
                {{ $posts->links() }}
            </div>
        </div>
    </section>

</x-blog-layout>
