<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Shared\Application\Exceptions\Forbidden;
use Symfony\Component\HttpFoundation\Response;

/**
 * api.v1 group, after EnforceAuthStage (ADR 040 item 6). While an admin views the app as another user:
 * - nothing changes: every write is refused, except leaving "view as", signing out and choosing a POS terminal
 *   (session-only, so the admin can see the cashier's POS screen);
 * - files, exports and the viewed user's own security pages are refused;
 * - personal data in JSON answers is masked (contact details, address, birth date, government IDs, bank
 *   details, pay rates), and payroll amounts are blanked.
 */
final readonly class EnforceViewAs
{
    public const MASK = '••••';

    /** "METHOD uri" pairs a viewing admin may still send. */
    public const WRITES_ALLOWED = [
        'DELETE api/v1/auth/view-as',
        'POST api/v1/auth/logout',
        'POST api/v1/pos/context/terminal',
    ];

    /** GET routes refused while viewing (files, exports, the viewed user's own security data). */
    public const READS_REFUSED = [
        'api/v1/me/sessions',
        'api/v1/me/security-activity',
        'api/v1/me/profile',
        'api/v1/me/avatar',
        'api/v1/employees/{employee}/photo',
        'api/v1/payroll/payslips/{payslip}',
        'api/v1/reports/exports/{export}/download',
        'api/v1/reports/exports/{export}/rows',
        'api/v1/privacy/dsars/{dsar}/attachments/{attachment}',
    ];

    /** JSON keys whose values are replaced with MASK. */
    private const MASKED_KEY = '/^(email|personal_email|work_email|phone|mobile|mobile_no|phone_no|contact_no|telephone|address|address_line\d*|street|barangay|city|province|region|zip_code|postal_code|birth_date|birthdate|date_of_birth|birthplace|civil_status|dependents|tin|sss|sss_no|philhealth|philhealth_no|pagibig|pagibig_no|bank_name|bank_account|bank_account_no|account_no|emergency_contact\w*|sensitive)$/';

    /** Money keys blanked everywhere (pay rates) and, on payroll answers, every amount. */
    private const RATE_KEY = '/^(basic_rate_centavos|honorarium_rate_centavos|other_rate_centavos|rate_centavos|daily_rate_centavos|monthly_rate_centavos)$/';

    public function __construct(private CurrentUser $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $this->current->isViewingAs()) {
            /** @var Response */
            return $next($request);
        }
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $uri = ltrim((string) $request->route()?->uri(), '/');
        if ($method !== 'GET' && ! in_array($method.' '.$uri, self::WRITES_ALLOWED, true)) {
            throw new Forbidden('VIEW_AS_READ_ONLY', "You're viewing as another user, so nothing can be changed. Return to your account first.");
        }
        if ($method === 'GET' && in_array($uri, self::READS_REFUSED, true)) {
            throw new Forbidden('VIEW_AS_HIDDEN', "This isn't shown while you view as another user.");
        }

        /** @var Response $response */
        $response = $next($request);
        if ($response instanceof JsonResponse) {
            $payroll = str_starts_with($uri, 'api/v1/payroll') || str_starts_with($uri, 'api/v1/me/payslips') || str_starts_with($uri, 'api/v1/reports/payroll');
            $response->setData(self::mask($response->getData(true), $payroll));
        }
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /** @return mixed the same structure with personal data masked */
    public static function mask(mixed $data, bool $payroll): mixed
    {
        if (! is_array($data)) {
            return $data;
        }
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::MASKED_KEY, $key) === 1 && $value !== null) {
                $data[$key] = $key === 'sensitive' ? new \stdClass : (is_array($value) ? [] : self::MASK);
            } elseif (is_string($key) && is_int($value) && (preg_match(self::RATE_KEY, $key) === 1 || ($payroll && str_ends_with($key, '_centavos')))) {
                $data[$key] = null;
            } elseif ($key === 'revealable') {
                $data[$key] = [];
            } else {
                $data[$key] = self::mask($value, $payroll);
            }
        }

        return $data;
    }
}
