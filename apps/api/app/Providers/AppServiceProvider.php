<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        Gate::before(
            fn (User $user, string $ability): ?bool => $user->hasPermissionTo($ability) ? true : null,
        );

        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');
            $key = Str::transliterate(
                Str::lower(trim(is_string($email) ? $email : '')).'|'.$request->ip(),
            );

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(3)->by($request->ip()));
    }
}
