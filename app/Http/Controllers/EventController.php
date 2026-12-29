<?php

namespace App\Http\Controllers;

use App\Models\EventCategory;
use App\Models\ExternalCities;
use App\Models\ExternalEvent;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function index(Request $request)
    {
        $query = ExternalEvent::with(['city', 'category'])
            ->orderByDesc('sponsored')
            ->orderByRaw("FIELD(status, 'ACTIVE', 'UPCOMING', 'OUT_OF_DATE')")
            ->orderByDesc('date_from');

        if ($request->filled('city')) {
            $query->whereHas('city', function ($q) use ($request) {
                $q->where('slug', $request->city)
                    ->orWhere('id', $request->city);
            });
        }

        if ($request->filled('category')) {
            $query->whereHas('category', function ($q) use ($request) {
                $q->where('slug', $request->category)
                    ->orWhere('id', $request->category);
            });
        }

        // The same field decides on berlindeyiz.de whether an event is shown as free
        if (in_array($request->price, ['paid', 'free'], true)) {
            $query->where('is_priced', $request->price === 'paid' ? 1 : 0);
        }

        $events = $query->where('type_id', 1)->approved()->paginate(9)->withQueryString();

        // Only cities and categories that have events
        $used       = fn (string $column) => ExternalEvent::approved()->where('type_id', 1)->whereNotNull($column)->distinct()->pluck($column);
        $cities     = ExternalCities::whereIn('id', $used('city_id'))->orderBy('name')->get();
        $categories = EventCategory::whereIn('id', $used('category_id'))->orderBy('name')->get();

        return view('events.index', compact('events', 'cities', 'categories'));
    }


    public function show($slug)
    {
        $event = ExternalEvent::with('city')->approved()->where('slug', $slug)->firstOrFail();

        // If this is a Berlin event and we're NOT on berlindeyiz.de, redirect to avoid duplicate content
        if (
            !str_contains(request()->getHost(), 'berlindeyiz.de')
            && !empty($event->city)
            && strtolower($event->city->slug) === 'berlin'
        ) {
            return redirect("https://berlindeyiz.de/etkinlikler/{$slug}", 301);
        }

        return view('events.show', compact('event'));
    }
}
