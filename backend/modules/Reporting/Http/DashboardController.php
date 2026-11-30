<?php

declare(strict_types=1);

namespace Modules\Reporting\Http;

use Illuminate\Http\JsonResponse;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Reporting\Application\ShowDashboard;
use Modules\Shared\Application\Exceptions\Unauthenticated;

final readonly class DashboardController
{
    public function __invoke(CurrentUser $current, ShowDashboard $dashboard): JsonResponse
    {
        $user = $current->identity() ?? throw new Unauthenticated;

        return new JsonResponse(['data' => $dashboard($user->ulid, $user->permissions)], 200, [], JSON_UNESCAPED_SLASHES);
    }
}
