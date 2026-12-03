<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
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
        FilamentTimezone::set('Asia/Shanghai');

        RateLimiter::for('internal-bot-high', function (Request $request): Limit {
            return Limit::perMinute(1200)->by($request->ip() ?: 'discord-bot');
        });

        RateLimiter::for('internal-bot-standard', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->ip() ?: 'discord-bot');
        });

        Event::listen(Login::class, function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $event->user->forceFill(['last_login_at' => now()->utc()])->saveQuietly();

            app(AuditLogger::class)->record(
                action: 'auth.login',
                resourceType: User::class,
                resourceId: (string) $event->user->getKey(),
                actor: $event->user,
            );
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            app(AuditLogger::class)->record(
                action: 'auth.logout',
                resourceType: User::class,
                resourceId: (string) $event->user->getKey(),
                actor: $event->user,
            );
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $email = is_array($event->credentials) ? ($event->credentials['email'] ?? null) : null;

            app(AuditLogger::class)->record(
                action: 'auth.login_failed',
                resourceType: User::class,
                resourceId: $event->user instanceof User ? (string) $event->user->getKey() : null,
                after: ['email' => $email],
                result: 'failure',
                actor: $event->user instanceof User ? $event->user : null,
                actorType: 'user',
                actorName: is_string($email) ? $email : 'unknown',
            );
        });
    }
}
