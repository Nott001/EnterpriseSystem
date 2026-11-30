<?php

declare(strict_types=1);

namespace Modules\Privacy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Privacy\Application\AcknowledgmentGate;
use Modules\Settings\Contracts\PrivacyNotices;
use Modules\Shared\Application\Exceptions\Forbidden;
use Symfony\Component\HttpFoundation\Response;

/**
 * api.v1 group, after EnforceAuthStage (DATA-02, ADR 026 item 9): a fully signed-in user who has not acknowledged
 * the current privacy notice may call only the allow-list below and the public routes; everything else answers
 * 403 PRIVACY_ACK_REQUIRED. Guests and restricted sign-in stages pass through (other middleware handles them), and
 * with no published notice there is no gate. Costs one query per request (the current notice) once the user's
 * acknowledgment is cached in the session.
 */
final readonly class EnforcePrivacyAcknowledgment
{
    /** "METHOD uri" pairs an unacknowledged user may still call. */
    public const ALLOWED = [
        'GET api/v1/auth/me',
        'POST api/v1/auth/logout',
        'POST api/v1/auth/reauth',
        'GET api/v1/privacy/notice',
        'GET api/v1/me/privacy-acknowledgment',
        'POST api/v1/me/privacy-acknowledgment',
    ];

    /**
     * Identity's session stage key and its "fully signed in" value (ADR 018). No contract exposes the stage, so the
     * gate reads it directly; Identity's SessionKeys::STAGE and SessionStage::Complete must keep these values.
     */
    private const STAGE_KEY = 'auth.stage';

    private const STAGE_COMPLETE = 'complete';

    public function __construct(
        private CurrentUser $current,
        private PrivacyNotices $notices,
        private AcknowledgmentGate $gate,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->mustAcknowledge($request)) {
            throw new Forbidden('PRIVACY_ACK_REQUIRED', 'Read and acknowledge the privacy notice to continue.');
        }

        /** @var Response */
        return $next($request);
    }

    private function mustAcknowledge(Request $request): bool
    {
        if (! $request->hasSession() || $request->session()->get(self::STAGE_KEY) !== self::STAGE_COMPLETE) {
            return false;
        }

        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $pair = $method.' '.ltrim((string) $request->route()?->uri(), '/');
        /** @var list<string> $public */
        $public = config('api.public_routes', []);
        if (in_array($pair, self::ALLOWED, true) || in_array($pair, $public, true)) {
            return false;
        }

        $notice = $this->notices->current();
        $user = $notice === null ? null : $this->current->identity();
        if ($notice === null || $user === null) {
            return false;
        }

        return ! $this->gate->hasAcknowledged($user->ulid, $notice->version, $request->session());
    }
}
