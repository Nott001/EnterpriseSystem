<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Users;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Application\Auth\ViewAs;
use Modules\Identity\Infrastructure\Auth\SessionCurrentUser;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\Exceptions\NotFound;

/** POST /users/{id}/view-as and DELETE /auth/view-as (ADR 040 item 6). */
final class ViewAsController
{
    public function start(Request $request, ViewAs $viewAs, UserRepository $users, string $id): JsonResponse
    {
        $admin = $request->user('web');
        $target = $users->findByUlid($id) ?? throw new NotFound;
        /** @var UserRecord $admin */
        $until = $viewAs->start($request->session(), $admin, $target);

        return new JsonResponse(['data' => [
            'user' => ['id' => $target->ulid, 'display_name' => $target->display_name],
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $until),
        ]]);
    }

    public function stop(Request $request, ViewAs $viewAs, SessionCurrentUser $current): Response
    {
        $viewAs->stop($request->session());
        $current->refresh();

        return response()->noContent();
    }
}
