<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Shared\Application\ActorResolver;

/** HTTP platform wiring: named rate limiters (02 §6). */
final class PlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)->by($this->actorOrIp($request)));
    }

    private function actorOrIp(Request $request): string
    {
        $actor = $this->app->make(ActorResolver::class)->currentUserUlid();

        return $actor !== null ? 'user:'.$actor : 'ip:'.$request->ip();
    }
}
