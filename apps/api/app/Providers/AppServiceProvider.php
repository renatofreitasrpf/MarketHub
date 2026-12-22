<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use RuntimeException;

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

        RateLimiter::for('password-reset', function (Request $request): Limit {
            $email = $request->input('email');
            $key = Str::transliterate(
                Str::lower(trim(is_string($email) ? $email : '')).'|'.$request->ip(),
            );

            return Limit::perMinute(3)->by($key);
        });

        ResetPassword::toMailUsing(function (User $user, string $token): MailMessage {
            $frontendUrl = trim((string) config('app.frontend_url'));
            $parts = parse_url($frontendUrl);

            if (
                ! is_array($parts)
                || ! isset($parts['scheme'], $parts['host'])
                || ! in_array($parts['scheme'], ['http', 'https'], true)
                || (! in_array(config('app.env'), ['local', 'testing'], true) && $parts['scheme'] !== 'https')
            ) {
                throw new RuntimeException('FRONTEND_URL must be a valid HTTPS URL in production.');
            }

            $resetUrl = rtrim($frontendUrl, '/').'/?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], '', '&', PHP_QUERY_RFC3986);
            $expiration = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

            return (new MailMessage)
                ->subject('Redefina sua senha do MarketHub')
                ->greeting('Olá!')
                ->line('Recebemos uma solicitação para redefinir a senha da sua conta MarketHub.')
                ->action('Redefinir senha', $resetUrl)
                ->line("Este link expira em {$expiration} minutos.")
                ->line('Se você não solicitou esta alteração, ignore este e-mail.');
        });
    }
}
