<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** The stable error codes of spec 09 §7 (and ADR 030). */
final class SalesErrors
{
    public static function terminalNotSelected(): Conflict
    {
        return new Conflict('TERMINAL_NOT_SELECTED', 'Choose a terminal first.');
    }

    public static function employeeNotLinked(): Forbidden
    {
        return new Forbidden('POS_EMPLOYEE_NOT_LINKED', 'Your account is not linked to an employee. Ask an administrator to link it before you use a POS terminal.');
    }

    public static function terminalNotAssigned(): Forbidden
    {
        return new Forbidden('TERMINAL_NOT_ASSIGNED', 'You are not assigned to this terminal.');
    }

    public static function switchBlocked(string $code): Conflict
    {
        return new Conflict('TERMINAL_SWITCH_BLOCKED', "Close your open shift on {$code} before you switch terminals.", ['terminal_code' => $code]);
    }

    public static function shiftAlreadyOpen(): Conflict
    {
        return new Conflict('SHIFT_ALREADY_OPEN', 'A shift is already open on this terminal or for you.');
    }

    public static function noOpenShift(): Conflict
    {
        return new Conflict('NO_OPEN_SHIFT', 'Open a shift on this terminal first.');
    }

    public static function shiftNotFound(): NotFound
    {
        return new NotFound('SHIFT_NOT_FOUND', 'This shift does not exist on your terminal.');
    }

    public static function saleNotFound(): NotFound
    {
        return new NotFound('SALE_NOT_FOUND', 'This sale does not exist on your terminal.');
    }

    public static function notYourShift(): Forbidden
    {
        return new Forbidden('FORBIDDEN', 'Only the shift\'s cashier or a supervisor can do this.');
    }

    public static function authorizationInvalid(string $message = 'The supervisor authorization is not valid. Ask the supervisor to sign in again.'): Forbidden
    {
        return new Forbidden('AUTHORIZATION_INVALID', $message);
    }

    public static function authorizationSelf(): Forbidden
    {
        return new Forbidden('AUTHORIZATION_SELF', 'A supervisor can\'t authorize their own sale or shift. Ask another supervisor.');
    }

    public static function field(string $code, string $field, string $message): DomainRuleViolation
    {
        return new DomainRuleViolation($code, $message, ['field' => $field, 'errors' => [$field => [$message]]]);
    }
}
