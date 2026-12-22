<?php

namespace App\CQRS;

use App\CQRS\Contracts\Command;
use App\CQRS\Contracts\Mediator;
use App\CQRS\Contracts\PipelineBehavior;
use App\CQRS\Contracts\Query;
use App\CQRS\Exceptions\HandlerNotFoundException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Pipeline\Pipeline;

class LaravelMediator implements Mediator
{
    /** @var array<class-string<Command|Query>, class-string> */
    private array $handlers = [];

    /** @var list<class-string<PipelineBehavior>> */
    private array $behaviors = [];

    /**
     * @param  array<class-string<Command|Query>, class-string>  $handlers
     * @param  list<class-string<PipelineBehavior>>  $behaviors
     */
    public function __construct(
        private readonly Container $container,
        array $handlers = [],
        array $behaviors = [],
    ) {
        $this->handlers = $handlers;
        $this->behaviors = $behaviors;
    }

    /**
     * Register a command or query class to its handler class.
     *
     * @param  class-string<Command|Query>  $messageClass
     * @param  class-string  $handlerClass
     */
    public function register(string $messageClass, string $handlerClass): void
    {
        $this->handlers[$messageClass] = $handlerClass;
    }

    /**
     * Register multiple message-to-handler mappings at once.
     *
     * @param  array<class-string<Command|Query>, class-string>  $map
     */
    public function registerMany(array $map): void
    {
        foreach ($map as $messageClass => $handlerClass) {
            $this->register($messageClass, $handlerClass);
        }
    }

    /**
     * Add a cross-cutting pipeline behavior.
     *
     * @param  class-string<PipelineBehavior>  $behaviorClass
     */
    public function addBehavior(string $behaviorClass): void
    {
        $this->behaviors[] = $behaviorClass;
    }

    /**
     * @return array<class-string<Command|Query>, class-string>
     */
    public function getRegisteredHandlers(): array
    {
        return $this->handlers;
    }

    public function send(Command $command): mixed
    {
        return $this->dispatch($command);
    }

    public function query(Query $query): mixed
    {
        return $this->dispatch($query);
    }

    private function dispatch(Command|Query $message): mixed
    {
        $handlerClass = $this->resolveHandlerClass($message::class);
        $handler = $this->container->make($handlerClass);

        if ($this->behaviors === []) {
            return $handler->handle($message);
        }

        return (new Pipeline($this->container))
            ->send($message)
            ->through($this->behaviors)
            ->then(static fn (Command|Query $msg): mixed => $handler->handle($msg));
    }

    /**
     * @param  class-string<Command|Query>  $messageClass
     * @return class-string
     */
    private function resolveHandlerClass(string $messageClass): string
    {
        if (isset($this->handlers[$messageClass])) {
            return $this->handlers[$messageClass];
        }

        $candidate = preg_replace('/(Command|Query)$/', 'Handler', $messageClass);

        if (is_string($candidate) && $candidate !== $messageClass && class_exists($candidate)) {
            return $candidate;
        }

        throw HandlerNotFoundException::forMessage($messageClass);
    }
}
