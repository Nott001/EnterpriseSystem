<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/** Adds the current request's `trace_id` to `context.trace_id` when it is not there already (LOG-04). */
final class TraceIdProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        if (isset($record->context['trace_id'])) {
            return $record;
        }

        $traceId = self::currentTraceId();
        if ($traceId === null) {
            return $record;
        }

        return $record->with(context: array_merge($record->context, ['trace_id' => $traceId]));
    }

    private static function currentTraceId(): ?string
    {
        $container = Container::getInstance();
        if (! $container->bound('request')) {
            return null;
        }

        $request = $container->make('request');
        $traceId = $request instanceof Request ? $request->attributes->get('trace_id') : null;

        return is_string($traceId) && $traceId !== '' ? $traceId : null;
    }
}
