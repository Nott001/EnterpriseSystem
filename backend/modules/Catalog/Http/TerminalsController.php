<?php

declare(strict_types=1);

namespace Modules\Catalog\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Catalog\Application\Terminals\Terminals;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Http\Requests\TerminalProfilesRequest;
use Modules\Catalog\Http\Requests\TerminalRequest;
use Modules\Catalog\Http\Requests\TerminalUsersRequest;
use Modules\Catalog\Infrastructure\Persistence\TerminalRecord;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Terminals (spec 08 §3.5) and the cashier's layout endpoint (§5, AC-03). */
final class TerminalsController
{
    use HandlesETags;
    use Responds;

    public function __construct(private readonly Terminals $terminals, private readonly CatalogPresenter $presenter) {}

    public function index(): JsonResponse
    {
        return self::many(TerminalRecord::query()->orderBy('code')->get()->map(fn (TerminalRecord $t) => $this->presenter->terminal($t))->values()->all());
    }

    public function store(TerminalRequest $request): JsonResponse
    {
        /** @var array{code: string, name: string, location?: string|null, active?: bool} $input */
        $input = $request->validated();
        $terminal = $this->terminals->create($input);

        return self::one($this->presenter->terminal($terminal), 201, '/api/v1/catalog/terminals/'.$terminal->ulid);
    }

    public function show(string $terminal): JsonResponse
    {
        return self::one($this->presenter->terminal($this->terminals->find($terminal)));
    }

    public function update(TerminalRequest $request, string $terminal): JsonResponse
    {
        $record = $this->terminals->find($terminal);
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));
        /** @var array{name?: string, location?: string|null, active?: bool} $input */
        $input = $request->validated();

        return self::one($this->presenter->terminal($this->terminals->update($record, $input)));
    }

    public function profiles(TerminalProfilesRequest $request, string $terminal): JsonResponse
    {
        /** @var list<array{profile_id: string, is_default: bool}> $profiles */
        $profiles = $request->validated('profiles');

        return self::one($this->presenter->terminal($this->terminals->assignProfiles($this->terminals->find($terminal), $profiles)));
    }

    public function users(TerminalUsersRequest $request, string $terminal): JsonResponse
    {
        /** @var list<string> $users */
        $users = $request->validated('user_ids');

        return self::one($this->presenter->terminal($this->terminals->assignUsers($this->terminals->find($terminal), $users)));
    }

    /** Users who may be assigned: active, linked to an employee, with pos.sell or pos.authorize (ADR 029 item 4, ADR 040 item 3). */
    public function eligibleUsers(UserDirectory $users): JsonResponse
    {
        $list = [];
        foreach ($users->withAnyPermission(Terminals::OPERATOR_PERMISSIONS, linkedToEmployee: true) as $ulid => $names) {
            $list[] = ['id' => $ulid] + $names;
        }

        return self::many($list);
    }

    /**
     * GET /pos/terminals/{terminal}/layout: pos.sell and assigned to the terminal (AC-03). An unknown terminal gets the
     * same 403 as one the caller is not assigned to, so the response does not reveal which terminals exist.
     */
    public function layout(Request $request, CatalogReader $catalog, CurrentUser $current, string $terminal): JsonResponse|Response
    {
        $user = $current->identity();
        if ($user === null || ! $catalog->isAssigned($terminal, $user->ulid)) {
            throw new Forbidden('TERMINAL_NOT_ASSIGNED', 'You are not assigned to this terminal.');
        }
        $layout = $catalog->layoutForTerminal($terminal) ?? throw new Forbidden('TERMINAL_NOT_ASSIGNED', 'You are not assigned to this terminal.');
        $headers = ['ETag' => $layout->etag, 'Cache-Control' => 'no-cache, private'];
        foreach (explode(',', (string) $request->headers->get('If-None-Match')) as $tag) {
            if (trim($tag) === $layout->etag) {
                return new Response('', 304, $headers);
            }
        }
        $t = $layout->terminal;

        return new JsonResponse([
            'data' => [
                'terminal' => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'location' => $t->location, 'active' => $t->active],
                'profiles' => $layout->profiles,
            ],
            'meta' => ['etag' => $layout->etag],
        ], 200, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
