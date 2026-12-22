<?php

namespace App\CQRS\Contracts;

/**
 * Marker interface for CQRS commands (state-mutating operations).
 *
 * @template TResult
 */
interface Command {}
