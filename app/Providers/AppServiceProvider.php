<?php

namespace App\Providers;

use App\Models\Playlist;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Short helper alias for Blade views: Html::duration(), Html::bytes()...
        \Illuminate\Foundation\AliasLoader::getInstance()->alias('Html', \App\Support\Html::class);
    }

    public function boot(): void
    {
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Blade::directive('icon', fn ($expression) => "<?php echo \\App\\Support\\Html::icon({$expression}); ?>");

        Gate::define('view-playlist', fn (User $user, Playlist $playlist) => $playlist->is_public || $playlist->user_id === $user->id || $user->isAdmin());
        Gate::define('edit-playlist', fn (User $user, Playlist $playlist) => $playlist->user_id === $user->id);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('youtube', fn (Request $request) => Limit::perMinute(40)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
    }
}
