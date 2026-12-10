<?php

use App\Http\Controllers\Admin\CatalogAdminController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TrackController;
use App\Http\Controllers\Api\LibraryApiController;
use App\Http\Controllers\Api\PlayerApiController;
use App\Http\Controllers\Api\PlaylistApiController;
use App\Http\Controllers\Api\YouTubeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DiscoverController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StatsController;
use Illuminate\Support\Facades\Route;

/*
| Readiness probe used by START-AFTERTONE (reveals nothing sensitive)
*/
Route::get('/aftertone/ready', function () {
    $db = true;
    try {
        \Illuminate\Support\Facades\DB::select('select 1');
    } catch (\Throwable) {
        $db = false;
    }

    return response()->json([
        'app' => 'aftertone',
        'ok' => $db && ! config('app.debug'),
        'debug' => (bool) config('app.debug'),
        'database' => $db,
        'https' => request()->isSecure(),
    ])->header('Cache-Control', 'no-store');
})->name('ready');

/*
| Guests
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:auth');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:auth');
    Route::get('/forgot-password', [PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'email'])->middleware('throttle:auth')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'update'])->middleware('throttle:auth')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/email/verify', [VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [VerificationController::class, 'send'])->middleware('throttle:6,1')->name('verification.send');
});

/*
| The app
*/
Route::middleware(['auth', 'active', 'verified.optional'])->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('/search', [SearchController::class, 'index'])->name('search');
    Route::get('/discover', [DiscoverController::class, 'index'])->name('discover');
    Route::get('/genre/{genre}', [DiscoverController::class, 'genre'])->name('genres.show');
    Route::get('/artist/{artist}', [CatalogController::class, 'artist'])->whereNumber('artist')->name('artists.show');
    Route::get('/album/{album}', [CatalogController::class, 'album'])->whereNumber('album')->name('albums.show');

    Route::get('/library', [LibraryController::class, 'index'])->name('library');
    Route::get('/library/liked', [LibraryController::class, 'liked'])->name('liked');
    Route::get('/library/recent', [LibraryController::class, 'recent'])->name('recent');

    Route::get('/playlists', [PlaylistController::class, 'index'])->name('playlists.index');
    Route::post('/playlists', [PlaylistController::class, 'store'])->name('playlists.store');
    Route::get('/playlist/{playlist}', [PlaylistController::class, 'show'])->whereNumber('playlist')->name('playlists.show');
    Route::put('/playlist/{playlist}', [PlaylistController::class, 'update'])->whereNumber('playlist')->name('playlists.update');
    Route::delete('/playlist/{playlist}', [PlaylistController::class, 'destroy'])->whereNumber('playlist')->name('playlists.destroy');
    Route::post('/playlist/{playlist}/duplicate', [PlaylistController::class, 'duplicate'])->whereNumber('playlist')->name('playlists.duplicate');

    Route::get('/stats', [StatsController::class, 'index'])->name('stats');
    Route::get('/rewind', [StatsController::class, 'rewind'])->name('rewind');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::put('/settings/profile', [SettingsController::class, 'profile'])->name('settings.profile');
    Route::put('/settings/password', [SettingsController::class, 'password'])->name('settings.password');
    Route::put('/settings/preferences', [SettingsController::class, 'preferences'])->name('settings.preferences');
    Route::post('/settings/history/clear', [SettingsController::class, 'clearHistory'])->name('settings.history.clear');
    Route::delete('/settings/account', [SettingsController::class, 'destroy'])->name('settings.destroy');

    // Protected media
    Route::get('/stream/{track}', [MediaController::class, 'stream'])->whereNumber('track')->name('stream');
    Route::get('/media/{type}/{file}', [MediaController::class, 'show'])->name('media');

    // JSON endpoints used by the player and UI
    Route::prefix('api')->middleware('throttle:api')->group(function () {
        Route::post('/tracks/{track}/like', [LibraryApiController::class, 'like'])->whereNumber('track');
        Route::get('/tracks/{track}/lyrics', [LibraryApiController::class, 'lyrics'])->whereNumber('track');
        Route::post('/albums/{album}/save', [LibraryApiController::class, 'saveAlbum'])->whereNumber('album');
        Route::post('/artists/{artist}/follow', [LibraryApiController::class, 'followArtist'])->whereNumber('artist');
        Route::get('/collections/{type}/{id}', [LibraryApiController::class, 'collection'])->where('type', '[a-z]+')->where('id', '[A-Za-z0-9\-]+');

        Route::post('/playlists/{playlist}/tracks', [PlaylistApiController::class, 'add'])->whereNumber('playlist');
        Route::delete('/playlists/{playlist}/tracks/{track}', [PlaylistApiController::class, 'remove'])->whereNumber(['playlist', 'track']);
        Route::put('/playlists/{playlist}/order', [PlaylistApiController::class, 'reorder'])->whereNumber('playlist');

        Route::post('/player/state', [PlayerApiController::class, 'state'])->name('api.player.state');
        Route::post('/listens', [PlayerApiController::class, 'listen'])->name('api.listens');
        Route::post('/prefs', [PlayerApiController::class, 'prefs'])->name('api.prefs');

        Route::get('/search', [SearchController::class, 'results'])->name('api.search');
        Route::get('/youtube/search', [YouTubeController::class, 'search'])->middleware('throttle:youtube')->name('api.youtube.search');
        Route::post('/youtube/resolve', [YouTubeController::class, 'resolve'])->middleware('throttle:youtube')->name('api.youtube.resolve');
        Route::get('/search/suggest', [SearchController::class, 'suggest'])->name('api.search.suggest');
        Route::post('/search/history', [SearchController::class, 'storeHistory'])->name('api.search.history');
        Route::delete('/search/history', [SearchController::class, 'clearHistory'])->name('api.search.history.clear');
    });

    /*
    | Administration
    */
    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/tracks', [TrackController::class, 'index'])->name('tracks.index');
        Route::get('/tracks/{track}', [TrackController::class, 'edit'])->whereNumber('track')->name('tracks.edit');
        Route::put('/tracks/{track}', [TrackController::class, 'update'])->whereNumber('track')->name('tracks.update');
        Route::delete('/tracks/{track}', [TrackController::class, 'destroy'])->whereNumber('track')->name('tracks.destroy');
        Route::post('/tracks/{track}/promote', [TrackController::class, 'promote'])->whereNumber('track')->name('tracks.promote');

        Route::get('/import', [TrackController::class, 'import'])->name('import');
        Route::post('/import/scan', [TrackController::class, 'scan'])->name('import.scan');
        Route::post('/import/upload', [TrackController::class, 'upload'])->middleware('throttle:uploads')->name('import.upload');

        Route::get('/albums', [CatalogAdminController::class, 'albums'])->name('albums');
        Route::put('/albums/{album}', [CatalogAdminController::class, 'updateAlbum'])->whereNumber('album')->name('albums.update');
        Route::get('/artists', [CatalogAdminController::class, 'artists'])->name('artists');
        Route::put('/artists/{artist}', [CatalogAdminController::class, 'updateArtist'])->whereNumber('artist')->name('artists.update');
        Route::get('/genres', [CatalogAdminController::class, 'genres'])->name('genres');
        Route::post('/genres', [CatalogAdminController::class, 'storeGenre'])->name('genres.store');
        Route::put('/genres/{genre:id}', [CatalogAdminController::class, 'updateGenre'])->name('genres.update');
        Route::delete('/genres/{genre:id}', [CatalogAdminController::class, 'destroyGenre'])->name('genres.destroy');

        Route::get('/users', [SystemController::class, 'users'])->name('users');
        Route::put('/users/{user}', [SystemController::class, 'updateUser'])->whereNumber('user')->name('users.update');

        Route::get('/media', [SystemController::class, 'media'])->name('media');
        Route::post('/media/{slot}', [SystemController::class, 'updateMedia'])->where('slot', '[a-z]+')->name('media.update');

        Route::get('/settings', [SystemController::class, 'settings'])->name('settings');
        Route::put('/settings', [SystemController::class, 'updateSettings'])->name('settings.update');

        Route::get('/logs', [SystemController::class, 'logs'])->name('logs');
        Route::get('/logs/{log}', [SystemController::class, 'showLog'])->whereNumber('log')->name('logs.show');
    });
});
