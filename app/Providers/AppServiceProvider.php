<?php

namespace App\Providers;

use App\Models\Post;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Same rule as the blog package (only published posts), but with our model and its extra fields
        Route::bind('post', fn (string $slug) => Post::where('slug', $slug)->published()->firstOrFail());
    }
}
