<?php

namespace App\View\Components;

use App\Models\NewsArticle;
use Illuminate\View\Component;

/** Latest news on the home page. Prints nothing while there are no news. */
class LatestNews extends Component
{
    public $articles;

    public function __construct(int $count = 3)
    {
        $this->articles = rescue(fn () => NewsArticle::live()->with('category')->orderByDesc('is_featured')->latest('published_at')->limit($count)->get(), collect(), report: false);
    }

    public function render()
    {
        return view('components.latest-news');
    }
}
