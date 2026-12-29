<x-blog-layout>
    <x-slider-carousel />

    @php($isBerlin = str_contains(request()->getHost(), 'berlindeyiz.de'))
    <div class="container mx-auto px-4 pt-12 text-center">
        <h1 class="text-3xl md:text-4xl font-extrabold tracking-tight text-gray-900">
            {{ $isBerlin ? "Berlin'deki Türkler için etkinlikler, haberler ve rehberler" : "Almanya'daki Türkler için etkinlikler, haberler ve rehberler" }}
        </h1>
    </div>

    <x-latest-news />
    <x-recent-blogs :count="5" />
    <x-sections.description />
    <x-latest-events />
</x-blog-layout>
