@section('title', 'Tüm İçerikler' . ($posts->currentPage() > 1 ? ' - Sayfa ' . $posts->currentPage() : '') . ' | Almanyadayız')
@section('description', "Almanyadayız'daki tüm yazılar: Almanya'da konserler, etkinlikler, yaşam, iş dünyası ve ekonomi üzerine rehberler.")
<x-blog-layout>
    <section class="py-10">
        <header class="container mx-auto px-6">
            <h1 class="inherits-color text-balance leading-tighter relative z-10 text-3xl font-semibold tracking-tight">
                Son Gönderiler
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
