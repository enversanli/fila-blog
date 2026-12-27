<?php

use App\Http\Controllers\FeedController;
use App\Http\Controllers\NewsController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});


Route::view('/impressum', 'impressum');
Route::view('/iletisim', 'contact')->name('contact');
Route::get('/kategoriler/{category:slug}', [\Firefly\FilamentBlog\Http\Controllers\CategoryController::class, 'posts'])->name('filamentblog.category.post');
Route::get('/etiketler/{tag:slug}', [\Firefly\FilamentBlog\Http\Controllers\TagController::class, 'posts'])->name('filamentblog.tag.post');
Route::get('/tum-icerikler', [\Firefly\FilamentBlog\Http\Controllers\PostController::class, 'allPosts'])->name('filamentblog.post.all');
Route::get('/ara', [\Firefly\FilamentBlog\Http\Controllers\PostController::class, 'search'])->name('filamentblog.post.search');
Route::post('/blog/{post:slug}/yorum', [\Firefly\FilamentBlog\Http\Controllers\CommentController::class, 'store'])->middleware('auth')->name('filamentblog.comment.store');


Route::prefix('etkinlikler')->group(function () {
    Route::get('/', [\App\Http\Controllers\EventController::class, 'index'])->name('events.index');
    Route::get('/{slug}', [\App\Http\Controllers\EventController::class, 'show'])->name('events.show');
});

Route::prefix('haberler')->group(function () {
    Route::get('/', [NewsController::class, 'index'])->name('news.index');
    Route::get('/feed.xml', [FeedController::class, 'news'])->name('feed.news');
    Route::get('/kategori/{category:slug}', [NewsController::class, 'category'])->name('news.category');
    Route::get('/{slug}', [NewsController::class, 'show'])->name('news.show');
});

Route::get('/sitemap.xml', [FeedController::class, 'sitemap']);
Route::get('/news-sitemap.xml', [FeedController::class, 'newsSitemap']);
Route::get('/feed.xml', [FeedController::class, 'posts'])->name('feed.posts');
Route::get('/llms.txt', [FeedController::class, 'llms']);
