<?php

namespace App\View\Components;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\View\Component;
use Throwable;

class LatestEvents extends Component
{
    public array $events;

    /** The list comes from the berlindeyiz API. When it does not answer, the page is shown without the list. */
    public function __construct()
    {
        $this->events = Cache::get('latest-events') ?? $this->load();
    }

    private function load(): array
    {
        try {
            $response = Http::timeout(3)->connectTimeout(2)->get('https://backend.berlindeyiz.de/api/activities/son-eklenenler?count=3');
            $events   = $response->successful() ? $response->json('data') : null;
        } catch (Throwable $e) {
            Log::warning('Latest events could not be loaded', ['error' => $e->getMessage()]);
            $events = null;
        }
        $events = is_array($events) ? $events : [];
        Cache::put('latest-events', $events, $events ? 300 : 60);

        return $events;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render()
    {
        return view('components.latest-events');
    }
}
