<?php

declare(strict_types=1);

namespace Modules\Sales\Http;

use Illuminate\Http\JsonResponse;
use Modules\Sales\Application\Authorizations;
use Modules\Sales\Http\Requests\AuthorizationRequest;

/** POST /pos/authorizations (spec 09 §5): a supervisor signs in at the cashier's terminal. */
final class AuthorizationsController
{
    use Responds;

    public function __construct(private readonly Authorizations $authorizations) {}

    public function store(AuthorizationRequest $request): JsonResponse
    {
        /** @var array{username: string, password: string, code?: string|null, action: string, sale_id?: string|null, shift_id?: string|null} $input */
        $input = $request->validated();
        $record = $this->authorizations->issue($input['username'], $input['password'], $input['code'] ?? null, $input['action'],
            $input['sale_id'] ?? null, $input['shift_id'] ?? null, $request->ip());

        return self::one([
            'id' => $record->ulid, 'action' => $record->action,
            'expires_at' => SalesPresenter::iso($record->expires_at),
        ], 201);
    }
}
