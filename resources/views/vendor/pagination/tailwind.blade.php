@if($paginator->hasPages())
    @php($box = 'inline-flex h-10 min-w-10 items-center justify-center rounded-xl border px-3 text-sm font-semibold')
    <nav aria-label="Sayfalar" class="flex flex-wrap items-center justify-center gap-2">
        @if(! $paginator->onFirstPage())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $box }} border-gray-200 text-gray-700 hover:bg-gray-50">Önceki</a>
        @endif
        @foreach($elements as $element)
            @if(is_string($element))
                <span class="px-1 text-gray-400" aria-hidden="true">{{ $element }}</span>
            @else
                @foreach($element as $page => $url)
                    @if($page === $paginator->currentPage())
                        <span aria-current="page" class="{{ $box }} border-orange-500 bg-orange-500 text-white">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" aria-label="Sayfa {{ $page }}" class="{{ $box }} border-gray-200 text-gray-700 hover:bg-gray-50">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $box }} border-gray-200 text-gray-700 hover:bg-gray-50">Sonraki</a>
        @endif
    </nav>
    <p class="mt-4 text-center text-sm text-gray-500">{{ $paginator->total() }} sonuçtan {{ $paginator->firstItem() }}-{{ $paginator->lastItem() }} arası gösteriliyor</p>
@endif
