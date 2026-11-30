<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Privacy\Application\AcknowledgePrivacyNotice;
use Modules\Privacy\Application\AcknowledgmentGate;
use Modules\Settings\Contracts\PrivacyNotices;
use Modules\Shared\Application\Exceptions\Unauthenticated;

/** The signed-in user's own privacy notice acknowledgment (ADR 026 item 14). */
final readonly class PrivacyAcknowledgmentController
{
    public function __construct(private CurrentUser $current, private AcknowledgmentGate $gate) {}

    public function show(Request $request, PrivacyNotices $notices): JsonResponse
    {
        $current = $notices->current();
        $acknowledged = $current === null
            || $this->gate->hasAcknowledged($this->userUlid(), $current->version, $request->hasSession() ? $request->session() : null);

        return new JsonResponse(['data' => ['current_version' => $current?->version, 'acknowledged' => $acknowledged]]);
    }

    public function store(AcknowledgePrivacyNoticeRequest $request, AcknowledgePrivacyNotice $acknowledge): Response
    {
        $version = (int) $request->validated('version');
        $userUlid = $this->userUlid();
        $acknowledge($userUlid, $version, $request->ip());
        $this->gate->remember($userUlid, $version, $request->hasSession() ? $request->session() : null);

        return new Response(status: 204);
    }

    private function userUlid(): string
    {
        return $this->current->identity()->ulid ?? throw new Unauthenticated;
    }
}
