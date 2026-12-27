<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class EventMeta extends Component
{
    public $keywords;
    public $ticket;
    public $phone;
    public $mail;
    public $event;

    /**
     * Create a new component instance.
     *
     * @param  $event
     */
    public function __construct($event)
    {
        $this->event = $event;

        $meta = $event->meta ?? [];

        $this->keywords = isset($meta['keywords']) ? array_map('trim', explode(',', $meta['keywords'])) : [];
        $this->ticket = $event->ticketUrl();
        $this->phone = $meta['phone'] ?? null;
        $this->mail = $meta['mail'] ?? null;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.event-meta');
    }
}
