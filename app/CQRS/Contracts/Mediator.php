<?php

namespace App\CQRS\Contracts;

/**
 * Mediator entry point for dispatching CQRS commands and queries.
 */
interface Mediator
{
    /**
     * Dispatch a command to its registered handler through the command pipeline.
     *
     * @template TResult
     *
     * @param  Command<TResult>  $command
     * @return TResult
     */
    public function send(Command $command): mixed;

    /**
     * Dispatch a query to its registered handler through the query pipeline.
     *
     * @template TResult
     *
     * @param  Query<TResult>  $query
     * @return TResult
     */
    public function query(Query $query): mixed;
}
