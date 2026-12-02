<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\Locked;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\Exceptions\PreconditionRequired;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Domain\Exceptions\AppException;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Turns every exception into an RFC 9457 problem (02 §4). Expected failures keep their stable code and
 * safe message; anything else becomes a generic 500 that carries only the trace ID (never internals).
 */
final class ProblemDetailsRenderer
{
    public const CONTENT_TYPE = 'application/problem+json';

    private const INTERNAL_TITLE = 'Something went wrong.';

    private const INTERNAL_DETAIL = 'Please try again. If it keeps happening, contact support with the trace ID.';

    /** Status → [code, title, detail] for framework HTTP exceptions. */
    private const HTTP = [
        400 => ['BAD_REQUEST', 'Your request could not be processed.', 'Check the request and try again.'],
        401 => ['UNAUTHENTICATED', 'You need to sign in.', 'Sign in and try again.'],
        403 => ['FORBIDDEN', "You don't have permission to do this.", "You don't have permission to do this."],
        404 => ['NOT_FOUND', 'Not found.', 'The requested resource was not found.'],
        405 => ['METHOD_NOT_ALLOWED', 'This method is not allowed here.', 'Use one of the methods listed in the Allow header.'],
        409 => ['CONFLICT', 'This action conflicts with the current state.', 'Reload and try again.'],
        413 => ['PAYLOAD_TOO_LARGE', 'Your request is too large.', 'Send a smaller request body.'],
        415 => ['UNSUPPORTED_MEDIA_TYPE', 'Send the request as JSON.', 'Use Content-Type: application/json for request bodies.'],
        419 => ['CSRF_TOKEN_MISMATCH', 'Your session expired.', 'Refresh the page and try again.'],
        429 => ['RATE_LIMITED', 'Too many requests.', 'Wait a moment, then try again.'],
        503 => ['SERVICE_UNAVAILABLE', 'The service is temporarily unavailable.', 'Please try again in a few minutes.'],
    ];

    /** Titles for expected (AppException) failures by status; the detail is the exception's safe message. */
    private const APP_TITLES = [
        400 => 'Your request could not be processed.',
        403 => "You don't have permission to do this.",
        404 => 'Not found.',
        409 => 'This action conflicts with the current state.',
        412 => 'This record has changed.',
        422 => 'This action breaks a business rule.',
        428 => 'A required header is missing.',
    ];

    public function __construct(private readonly UlidGenerator $ulids) {}

    public function render(\Throwable $e, Request $request): JsonResponse
    {
        [$status, $code, $title, $detail, $errors, $headers] = $this->describe($e);
        $traceId = $this->traceId($request);

        $body = [
            'type' => config('api.problem_base_url').strtolower(str_replace('_', '-', $code)),
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => '/'.ltrim($request->path(), '/'),
            'code' => $code,
        ];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }
        $problems = $e instanceof AppException ? self::problems($e->context()['problems'] ?? null) : null;
        if ($problems !== null) {
            $body['problems'] = $problems; // Extension member: publish problems with their paths (spec 08 §2).
        }
        $extensions = $e instanceof AppException ? ($e->context()['extensions'] ?? null) : null;
        if (is_array($extensions)) {
            foreach ($extensions as $key => $value) {
                if (is_string($key) && ! array_key_exists($key, $body)) {
                    $body[$key] = $value; // Extension members a use case chose to return, e.g. the quote with PRICE_CHANGED (spec 09).
                }
            }
        }
        $body['trace_id'] = $traceId;

        return new JsonResponse(
            $body,
            $status,
            array_merge($headers, ['Content-Type' => self::CONTENT_TYPE, 'X-Trace-Id' => $traceId]),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @return array{int, string, string, string, array<string, list<string>>|null, array<string, string>}
     */
    private function describe(\Throwable $e): array
    {
        if ($e instanceof ApiProblem) {
            return [$e->status, $e->errorCode, $e->title, $e->detail, null, $e->headers];
        }

        if ($e instanceof ValidationException) {
            /** @var array<string, list<string>> $errors */
            $errors = $e->errors();
            $count = count($errors);

            return [422, 'VALIDATION_FAILED', 'Your request has invalid fields.',
                $count === 1 ? '1 field needs attention.' : "{$count} fields need attention.", $errors, []];
        }

        if ($e instanceof AppException) {
            $status = self::appStatus($e);

            $errors = $e->context()['errors'] ?? null;

            return [
                $status,
                $e->errorCode(),
                $e->title() ?? self::APP_TITLES[$status] ?? self::APP_TITLES[422],
                $e->getMessage(),
                is_array($errors) ? self::fieldErrors($errors) : null,
                $e->headers(),
            ];
        }

        $status = match (true) {
            $e instanceof AuthenticationException => 401,
            $e instanceof AuthorizationException => $e->hasStatus() ? (int) $e->status() : 403,
            $e instanceof ModelNotFoundException, $e instanceof RecordsNotFoundException => 404,
            $e instanceof TokenMismatchException => 419,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => 500,
        };
        $headers = $e instanceof HttpExceptionInterface ? self::stringHeaders($e->getHeaders()) : [];

        if (isset(self::HTTP[$status])) {
            [$code, $title, $detail] = self::HTTP[$status];

            return [$status, $code, $title, $detail, null, $headers];
        }

        if ($status >= 400 && $status < 500) {
            return [$status, 'REQUEST_FAILED', 'Your request could not be completed.', 'Check the request and try again.', null, $headers];
        }

        return [$status >= 500 && $status < 600 ? $status : 500, 'INTERNAL_ERROR', self::INTERNAL_TITLE, self::INTERNAL_DETAIL, null, []];
    }

    /**
     * Keeps only string field names with lists of string messages.
     *
     * @param  array<mixed>  $errors
     * @return array<string, list<string>>
     */
    private static function fieldErrors(array $errors): array
    {
        $clean = [];
        foreach ($errors as $field => $messages) {
            if (is_string($field) && is_array($messages)) {
                $clean[$field] = array_values(array_filter($messages, 'is_string'));
            }
        }

        return $clean;
    }

    /**
     * @return list<array{path: string, message: string, code?: string}>|null
     */
    private static function problems(mixed $problems): ?array
    {
        if (! is_array($problems)) {
            return null;
        }
        $clean = [];
        foreach ($problems as $problem) {
            if (is_array($problem) && is_string($problem['path'] ?? null) && is_string($problem['message'] ?? null)) {
                $clean[] = ['path' => $problem['path'], 'message' => $problem['message']]
                    + (is_string($problem['code'] ?? null) ? ['code' => $problem['code']] : []);
            }
        }

        return $clean;
    }

    private static function appStatus(AppException $e): int
    {
        return match (true) {
            $e instanceof DomainRuleViolation => 422,
            $e instanceof NotFound => 404,
            $e instanceof Forbidden => 403,
            $e instanceof Unauthenticated => 401,
            $e instanceof Locked => 423,
            $e instanceof Conflict => 409,
            $e instanceof PreconditionFailed => 412,
            $e instanceof PreconditionRequired => 428,
            $e instanceof InvalidQueryParameter => 400,
            default => 422,
        };
    }

    /**
     * @param  array<array-key, mixed>  $headers
     * @return array<string, string>
     */
    private static function stringHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            if (is_string($name) && is_scalar($value)) {
                $out[$name] = (string) $value;
            }
        }

        return $out;
    }

    private function traceId(Request $request): string
    {
        $traceId = $request->attributes->get('trace_id');
        if (! is_string($traceId) || $traceId === '') {
            $traceId = $this->ulids->generate()->value;
            $request->attributes->set('trace_id', $traceId);
        }

        return $traceId;
    }
}
