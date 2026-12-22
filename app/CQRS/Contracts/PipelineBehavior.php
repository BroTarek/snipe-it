<?php

namespace App\CQRS\Contracts;

use Closure;

/**
 * Pipeline behavior that wraps command and query execution for cross-cutting concerns
 * (logging, timing, validation, telemetry, etc.).
 */
interface PipelineBehavior
{
    /**
     * @param  Closure(Command|Query): mixed  $next
     */
    public function handle(Command|Query $message, Closure $next): mixed;
}
