<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\QueryException;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Keeps secrets and card data out of application logs (LOG-04, PCI-02): values under secret-looking keys
 * become `[REDACTED]`; runs of 13–19 digits become `[REDACTED-DIGITS]`. Exceptions are reduced to class,
 * redacted message and `file:line` frames; other objects to their redacted array form or class name.
 */
final class RedactSecretsProcessor implements ProcessorInterface
{
    public const SECRET_KEY = '/pass(word)?|token|secret|authorization|cookie|_enc$/i';

    private const DIGIT_RUN = '/(?<!\d)\d{13,19}(?!\d)/';

    private const MAX_DEPTH = 8;

    private const MAX_FRAMES = 30;

    public function __invoke(LogRecord $record): LogRecord
    {
        $exception = $record->context['exception'] ?? null;
        // Laravel logs a failed query with its message, which embeds bound values and MySQL's quoted literals.
        $message = $exception instanceof \PDOException ? self::safeDatabaseMessage($exception) : $record->message;

        return $record->with(
            message: self::redactString($message),
            context: $this->redactArray($record->context, 0),
            extra: $this->redactArray($record->extra, 0),
        );
    }

    public static function redactString(string $value): string
    {
        return (string) preg_replace(self::DIGIT_RUN, '[REDACTED-DIGITS]', $value);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function redactArray(array $data, int $depth): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = is_string($key) && preg_match(self::SECRET_KEY, $key) === 1
                ? '[REDACTED]'
                : $this->redactValue($value, $depth + 1);
        }

        return $data;
    }

    private function redactValue(mixed $value, int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            return '[TRUNCATED]';
        }

        return match (true) {
            is_string($value) => self::redactString($value),
            is_int($value) => self::isDigitRun((string) abs($value)) ? '[REDACTED-DIGITS]' : $value,
            is_array($value) => $this->redactArray($value, $depth),
            $value instanceof \Throwable => $this->redactThrowable($value, $depth),
            $value instanceof \JsonSerializable => $this->redactValue($value->jsonSerialize(), $depth + 1),
            $value instanceof Arrayable => $this->redactArray($value->toArray(), $depth),
            $value instanceof \Stringable => self::redactString((string) $value),
            is_object($value) => ['class' => $value::class],
            default => $value,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function redactThrowable(\Throwable $e, int $depth): array
    {
        $frames = [];
        foreach (array_slice($e->getTrace(), 0, self::MAX_FRAMES) as $frame) {
            $frames[] = ($frame['file'] ?? '[internal]').':'.($frame['line'] ?? 0);
        }

        $out = [
            'class' => $e::class,
            'message' => self::redactString($e instanceof \PDOException ? self::safeDatabaseMessage($e) : $e->getMessage()),
            'code' => is_string($e->getCode()) ? self::redactString($e->getCode()) : $e->getCode(),
            'file' => $e->getFile().':'.$e->getLine(),
            'trace' => $frames,
        ];

        $previous = $e->getPrevious();
        if ($previous !== null && $depth < self::MAX_DEPTH) {
            $out['previous'] = $this->redactThrowable($previous, $depth + 1);
        }

        return $out;
    }

    /**
     * A database error without data (LOG-04): quoted literals become '?', and a QueryException shows its SQL
     * with placeholders instead of the bound values.
     */
    public static function safeDatabaseMessage(\PDOException $e): string
    {
        $driver = $e instanceof QueryException ? ($e->getPrevious()?->getMessage() ?? '') : $e->getMessage();
        $driver = (string) preg_replace("/'(?:[^'\\\\]|\\\\.)*'/", "'?'", $driver);

        return $e instanceof QueryException
            ? $driver.' (Connection: '.$e->getConnectionName().', SQL: '.$e->getSql().')'
            : $driver;
    }

    private static function isDigitRun(string $digits): bool
    {
        return preg_match(self::DIGIT_RUN, $digits) === 1 && strlen($digits) <= 19;
    }
}
