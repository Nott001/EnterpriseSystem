<?php

declare(strict_types=1);

namespace Modules\Reporting\Application;

use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Reporting\Contracts\DashboardWidgetRegistry;

/** GET /dashboard: the widgets the user may see, in registry order, each one's data cached for 60 s per user. */
final readonly class ShowDashboard
{
    public const TTL_SECONDS = 60;

    public function __construct(private DashboardWidgetRegistry $registry, private Cache $cache) {}

    /**
     * @param  list<string>  $permissions
     * @return list<array{key: string, data: array<string, mixed>}>
     */
    public function __invoke(string $userUlid, array $permissions): array
    {
        $result = [];
        foreach ($this->registry->visibleTo($permissions) as $widget) {
            $key = $widget->key();
            /** @var array<string, mixed> $data */
            $data = $this->cache->remember("dashboard:{$userUlid}:{$key}", self::TTL_SECONDS, fn (): array => $widget->data($userUlid));
            $result[] = ['key' => $key, 'data' => $data];
        }

        return $result;
    }
}
