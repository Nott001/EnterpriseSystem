<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Shared\Application\ActorResolver;

/** HTTP platform wiring: named rate limiters (02 §6), numbers from config/rate-limits.php. */
final class PlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $username = mb_strtolower(trim((string) $request->input('username', '')));

            return [
                Limit::perMinute(self::number('login.per_username_ip_per_minute'))->by('user-ip:'.$username.'|'.$request->ip()),
                Limit::perMinute(self::number('login.per_ip_per_minute'))->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('mfa', fn (Request $request): Limit => Limit::perMinute(self::number('mfa.per_minute'))->by($this->actorOrIp($request)));

        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(self::number('password-reset.per_minute'))->by('ip:'.$request->ip()));

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(self::number('api.per_minute'))->by($this->actorOrIp($request)));

        RateLimiter::for('pos-sale', function (Request $request): Limit {
            $terminal = $request->route('terminal_ulid') ?? $request->attributes->get('terminal_ulid');
            $key = is_string($terminal) && $terminal !== '' ? 'terminal:'.$terminal : $this->actorOrIp($request);

            return Limit::perMinute(self::number('pos-sale.per_minute'))->by($key);
        });

        RateLimiter::for('exports', fn (Request $request): Limit => Limit::perHour(self::number('exports.per_hour'))->by($this->actorOrIp($request)));

        RateLimiter::for('uploads', fn (Request $request): Limit => Limit::perHour(self::number('uploads.per_hour'))->by($this->actorOrIp($request)));
    }

    private static function number(string $key): int
    {
        return (int) config('rate-limits.'.$key);
    }

    private function actorOrIp(Request $request): string
    {
        $actor = $this->app->make(ActorResolver::class)->currentUserUlid();

        return $actor !== null ? 'user:'.$actor : 'ip:'.$request->ip();
    }
}
