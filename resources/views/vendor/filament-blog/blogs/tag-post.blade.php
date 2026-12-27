@section('title', $tag->name . ($posts->currentPage() > 1 ? ' - Sayfa ' . $posts->currentPage() : '') . ' | Almanyadayız')
@section('description', $tag->name . ' ile ilgili yazılar: Almanya\'da yaşayan Türkler için güncel içerikler ve rehberler.')
@section('json_ld'){!! json_encode([\App\Support\Seo::breadcrumb([$tag->name => \App\Support\Seo::url('etiketler/' . $tag->slug)])]) !!}@endsection
<x-blog-layout>
    <section>
        <header class="container mx-auto mb-4 max-w-[800px] px-6 pb-4 mt-10 text-center">
            <h1 class="inherits-color text-balance leading-tighter relative z-10 text-3xl font-semibold tracking-tight">
                {{ $tag->name }}
            </h1>
        </header>
    </section>
    <section class="pb-16 pt-8">
        <div class="container mx-auto">
            <div class="grid gap-x-14 gap-y-14 sm:grid-cols-3">
                @forelse ($posts as $post)
                    <x-blog-card :post="$post"/>
                @empty
                    <div class="flex justify-center w-full">
                        <h2 class="text-2xl font-semibold">Sonuç Bulunamadı</h2>
                    </div>
                @endforelse
            </div>
            <div class="mt-20">
                {{ $posts->links() }}
            </div>
        </div>
    </section>

</x-blog-layout>
