<?php

namespace Tests\Unit\CQRS;

use App\CQRS\Contracts\Command;
use App\CQRS\Contracts\CommandHandler;
use App\CQRS\Contracts\Mediator;
use App\CQRS\Contracts\PipelineBehavior;
use App\CQRS\Contracts\Query;
use App\CQRS\Contracts\QueryHandler;
use App\CQRS\Exceptions\HandlerNotFoundException;
use App\CQRS\LaravelMediator;
use Closure;
use Illuminate\Container\Container;
use Tests\TestCase;

class LaravelMediatorTest extends TestCase
{
    public function test_mediator_is_bound_as_singleton_in_container(): void
    {
        $first = $this->app->make(Mediator::class);
        $second = $this->app->make(Mediator::class);

        $this->assertInstanceOf(LaravelMediator::class, $first);
        $this->assertSame($first, $second);
    }

    public function test_every_registered_handler_class_exists_and_has_handle_method(): void
    {
        /** @var LaravelMediator $mediator */
        $mediator = $this->app->make(Mediator::class);
        $handlers = $mediator->getRegisteredHandlers();

        $this->assertNotEmpty($handlers);

        foreach ($handlers as $messageClass => $handlerClass) {
            $this->assertTrue(class_exists($messageClass), "Message class [{$messageClass}] does not exist.");
            $this->assertTrue(class_exists($handlerClass), "Handler class [{$handlerClass}] does not exist.");
            $this->assertTrue(method_exists($handlerClass, 'handle'), "Handler [{$handlerClass}] is missing handle().");
        }
    }

    public function test_it_dispatches_commands_and_queries_through_registered_handlers(): void
    {
        $container = new Container;
        $mediator = new LaravelMediator($container);

        $mediator->register(SampleIncrementCommand::class, SampleIncrementHandler::class);
        $mediator->register(SampleEchoQuery::class, SampleEchoHandler::class);

        $this->assertSame(42, $mediator->send(new SampleIncrementCommand(41)));
        $this->assertSame('hello:snipe-it', $mediator->query(new SampleEchoQuery('snipe-it')));
    }

    public function test_it_executes_pipeline_behaviors_in_order(): void
    {
        $container = new Container;
        $trace = [];

        $container->instance(FirstTraceBehavior::class, new FirstTraceBehavior($trace));
        $container->instance(SecondTraceBehavior::class, new SecondTraceBehavior($trace));

        $mediator = new LaravelMediator(
            container: $container,
            handlers: [
                SampleEchoQuery::class => SampleEchoHandler::class,
            ],
            behaviors: [
                FirstTraceBehavior::class,
                SecondTraceBehavior::class,
            ],
        );

        $result = $mediator->query(new SampleEchoQuery('cqrs'));

        $this->assertSame('hello:cqrs', $result);
        $this->assertSame(['first:before', 'second:before', 'second:after', 'first:after'], $trace);
    }

    public function test_it_throws_when_no_handler_is_found(): void
    {
        $mediator = new LaravelMediator(new Container);

        $this->expectException(HandlerNotFoundException::class);

        $mediator->query(new UnregisteredSampleQuery);
    }
}

class SampleIncrementCommand implements Command
{
    public function __construct(public readonly int $value) {}
}

class SampleIncrementHandler implements CommandHandler
{
    public function handle(SampleIncrementCommand $command): int
    {
        return $command->value + 1;
    }
}

class SampleEchoQuery implements Query
{
    public function __construct(public readonly string $input) {}
}

class SampleEchoHandler implements QueryHandler
{
    public function handle(SampleEchoQuery $query): string
    {
        return 'hello:'.$query->input;
    }
}

class UnregisteredSampleQuery implements Query {}

class FirstTraceBehavior implements PipelineBehavior
{
    /**
     * @param  list<string>  $trace
     */
    public function __construct(private array &$trace) {}

    public function handle(Command|Query $message, Closure $next): mixed
    {
        $this->trace[] = 'first:before';
        $result = $next($message);
        $this->trace[] = 'first:after';

        return $result;
    }
}

class SecondTraceBehavior implements PipelineBehavior
{
    /**
     * @param  list<string>  $trace
     */
    public function __construct(private array &$trace) {}

    public function handle(Command|Query $message, Closure $next): mixed
    {
        $this->trace[] = 'second:before';
        $result = $next($message);
        $this->trace[] = 'second:after';

        return $result;
    }
}
