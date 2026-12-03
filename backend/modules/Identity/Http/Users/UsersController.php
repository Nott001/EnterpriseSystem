<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Users;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Application\Users\UserAdministration;
use Modules\Identity\Application\Users\UserList;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Contracts\UserAccountExtensionSlot;
use Modules\Identity\Contracts\UserIdentity;
use Modules\Identity\Http\Account\EmptyRequest;
use Modules\Identity\Http\UserPresenter;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Http\Concerns\HandlesETags;

/** User administration (spec 05 §5). ETag is "<ulid>:<version>" (spec 05 plan, Task 3 contract). */
final class UsersController
{
    use HandlesETags;

    public function __construct(
        private readonly UserRepository $users,
        private readonly UserPresenter $presenter,
        private readonly CurrentUser $current,
    ) {}

    public function index(Request $request, UserList $list): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $list->page(ListQuery::fromArray($query, UserList::spec()));
        $link = function (int $number) use ($request, $query, $page): string {
            $params = array_merge($query, ['page' => ['number' => $number, 'size' => $page->size]]);

            return '/'.$request->path().'?'.str_replace(['%5B', '%5D'], ['[', ']'], http_build_query($params));
        };

        return new JsonResponse([
            'data' => array_map(fn (UserRecord $u) => $this->presenter->present($u), $page->items),
            'meta' => $page->meta(),
            'links' => [
                'next' => $page->number < $page->totalPages() ? $link($page->number + 1) : null,
                'prev' => $page->number > 1 ? $link(min($page->number - 1, max(1, $page->totalPages()))) : null,
            ],
        ], 200, [], JSON_UNESCAPED_SLASHES);
    }

    public function store(CreateUserRequest $request, UserAdministration $admin): JsonResponse
    {
        /** @var array{username: string, display_name: string, email?: string|null, roles: list<string>, status?: string, must_change_password?: bool, initial_password?: string, reason?: string|null} $input */
        $input = $request->validated();
        [$user, $oneTimePassword] = $admin->create($input, $this->actor());

        $response = $this->userResponse($user, 201);
        if ($oneTimePassword !== null) {
            // Shown once; never stored in clear, logged or audited (ADR 024).
            $body = $response->getData(true);
            $body['meta']['one_time_password'] = $oneTimePassword;
            $response->setData($body);
            $response->headers->set('Cache-Control', 'no-store');
        }
        $response->headers->set('Location', '/api/v1/users/'.$user->ulid);

        return $response;
    }

    public function show(string $id, UserAccountExtensionSlot $slot): JsonResponse
    {
        $record = $this->find($id);
        $extensions = [];
        foreach ($slot->all() as $extension) {
            if ($this->current->can($extension->permission())) {
                $extensions[$extension->key()] = ['title' => $extension->title(), 'data' => $extension->data($record->ulid)];
            }
        }

        return $this->userResponse($record, 200, ['extensions' => (object) $extensions]);
    }

    public function update(UpdateUserRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        $record = $this->find($id);
        $this->assertIfMatch($request, $this->userEtag($record));
        /** @var array{display_name?: string, email?: string|null, employee_id?: string|null, reason?: string|null} $input */
        $input = $request->validated();

        return $this->userResponse($admin->update($record, $record->version, $input, $this->actor()));
    }

    public function setRoles(SetRolesRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        /** @var list<string> $roles */
        $roles = $request->validated('roles');
        $reason = $request->validated('reason');

        return $this->userResponse($admin->setRoles($this->find($id), $roles, is_string($reason) ? $reason : null, $this->actor()));
    }

    public function disable(ReasonRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        return $this->userResponse($admin->disable($this->find($id), $request->string('reason')->trim()->value(), $this->actor()));
    }

    public function enable(EmptyRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        return $this->userResponse($admin->enable($this->find($id), $this->actor()));
    }

    public function unlock(EmptyRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        return $this->userResponse($admin->unlock($this->find($id)));
    }

    public function resetMfa(ReasonRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        return $this->userResponse($admin->resetMfa($this->find($id), $request->string('reason')->trim()->value(), $this->actor()));
    }

    public function forcePasswordReset(EmptyRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        return $this->userResponse($admin->forcePasswordReset($this->find($id), $this->actor()));
    }

    /** ADR 041: the one-time password is shown once, like on creation, and never stored in clear, logged or audited. */
    public function oneTimePassword(EmptyRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        [$user, $password] = $admin->resetWithOneTimePassword($this->find($id), $this->actor());
        $response = $this->userResponse($user);
        $body = $response->getData(true);
        $body['meta']['one_time_password'] = $password;
        $response->setData($body);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function revokeSessions(EmptyRequest $request, UserAdministration $admin, string $id): JsonResponse
    {
        return $this->userResponse($admin->revokeSessions($this->find($id)));
    }

    private function find(string $ulid): UserRecord
    {
        return $this->users->findByUlid($ulid) ?? throw new NotFound;
    }

    private function actor(): UserIdentity
    {
        return $this->current->identity() ?? throw new Unauthenticated;
    }

    private function userEtag(UserRecord $user): string
    {
        return '"'.$user->etag().'"';
    }

    /** @param array<string, mixed> $extra */
    private function userResponse(UserRecord $user, int $status = 200, array $extra = []): JsonResponse
    {
        $user->refresh();
        $etag = $this->userEtag($user);

        return new JsonResponse(
            ['data' => $this->presenter->present($user) + $extra, 'meta' => ['etag' => $etag]],
            $status,
            ['ETag' => $etag],
            JSON_UNESCAPED_SLASHES,
        );
    }
}
