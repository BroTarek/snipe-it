<?php

namespace App\CQRS\Behaviors;

use App\CQRS\Contracts\Command;
use App\CQRS\Contracts\PipelineBehavior;
use App\CQRS\Contracts\Query;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Cross-cutting pipeline behavior that traces CQRS dispatches when app debug mode is active.
 */
class LoggingBehavior implements PipelineBehavior
{
    public function handle(Command|Query $message, Closure $next): mixed
    {
        if (! config('app.debug')) {
            return $next($message);
        }

        $kind = $message instanceof Command ? 'command' : 'query';
        $startedAt = microtime(true);

        $result = $next($message);

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        Log::debug('CQRS message handled', [
            'kind' => $kind,
            'message' => $message::class,
            'duration_ms' => $durationMs,
        ]);

        return $result;
    }
}
