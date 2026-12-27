@props(['items'])
<section class="mt-10">
    <h2 class="mb-4 text-2xl font-bold text-gray-900">Sık sorulan sorular</h2>
    <div class="divide-y divide-gray-100 rounded-2xl border border-gray-100">
        @foreach($items as $item)
            <div class="p-5">
                <h3 class="mb-1 font-semibold text-gray-900">{{ $item['question'] }}</h3>
                <p class="leading-relaxed text-gray-700">{{ $item['answer'] }}</p>
            </div>
        @endforeach
    </div>
</section>
