<?php

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Kernel\Console\DiscoverAutowiring;
use PHPUnit\Framework\TestCase;

/**
 * autowiring:cache maps the callable static methods of a class that cannot be instantiated (abstract, or a non-public
 * constructor), without its constructor, instance methods or abstract static methods. Interfaces and traits are not
 * mapped. An instantiable class keeps its constructor next to its static methods.
 */
class DiscoverAutowiringStaticMethodsTest extends TestCase
{
    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testAnAbstractClassKeepsOnlyItsCallableStaticMethods(): void
    {
        new Application();

        $map = DiscoverAutowiring::inFqnToMethodsMap([DiscoverAutowiringStaticAbstract::class => ['*']]);

        $this->assertSame(['make'], \array_keys($map[DiscoverAutowiringStaticAbstract::class] ?? []));
        $this->assertSame(
            DiscoverAutowiringStaticDep::class,
            $map[DiscoverAutowiringStaticAbstract::class]['make']['dep']['c'] ?? null
        );
    }

    public function testAClassWithANonPublicConstructorKeepsOnlyItsRequestedStaticMethods(): void
    {
        new Application();

        $map = DiscoverAutowiring::inFqnToMethodsMap([DiscoverAutowiringStaticFactory::class => ['create', 'name']]);

        $this->assertSame(['create'], \array_keys($map[DiscoverAutowiringStaticFactory::class] ?? []));
    }

    public function testAnInstantiableClassKeepsItsConstructorAndItsStaticAction(): void
    {
        new Application();

        $map = DiscoverAutowiring::inFqnToMethodsMap([DiscoverAutowiringStaticController::class => ['show']]);

        $this->assertSame(['__construct', 'show'], \array_keys($map[DiscoverAutowiringStaticController::class] ?? []));
        $this->assertSame(
            DiscoverAutowiringStaticDep::class,
            $map[DiscoverAutowiringStaticController::class]['show']['dep']['c'] ?? null
        );
    }

    public function testInterfacesAndTraitsAreNotMapped(): void
    {
        new Application();

        $map = DiscoverAutowiring::inFqnToMethodsMap([
            DiscoverAutowiringStaticInterface::class => ['*'],
            DiscoverAutowiringStaticTrait::class => ['*'],
        ]);

        $this->assertArrayNotHasKey(DiscoverAutowiringStaticInterface::class, $map);
        $this->assertArrayNotHasKey(DiscoverAutowiringStaticTrait::class, $map);
    }

    public function testABoundClassWithoutCallableStaticMethodsLeavesNoEntryAndNoWarning(): void
    {
        $app = new Application();
        $app->bind(DiscoverAutowiringStaticBoundAbstract::class, DiscoverAutowiringStaticBoundConcrete::class);

        $errors = [];
        \set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;

            return true;
        });

        try {
            $map = DiscoverAutowiring::inFqnToMethodsMap([DiscoverAutowiringStaticBoundAbstract::class => ['*']]);
        } finally {
            \restore_error_handler();
        }

        $this->assertSame([], $errors);
        $this->assertArrayNotHasKey(DiscoverAutowiringStaticBoundAbstract::class, $map);
    }
}

class DiscoverAutowiringStaticDep
{
}

abstract class DiscoverAutowiringStaticAbstract
{
    public static function make(DiscoverAutowiringStaticDep $dep): string
    {
        return 'make';
    }

    abstract public static function build(DiscoverAutowiringStaticDep $dep): string;

    public function run(DiscoverAutowiringStaticDep $dep): string
    {
        return 'run';
    }
}

final class DiscoverAutowiringStaticFactory
{
    private function __construct()
    {
    }

    public static function create(DiscoverAutowiringStaticDep $dep): self
    {
        return new self();
    }

    public function name(): string
    {
        return 'factory';
    }
}

class DiscoverAutowiringStaticController
{
    public static function show(DiscoverAutowiringStaticDep $dep): string
    {
        return 'show';
    }
}

interface DiscoverAutowiringStaticInterface
{
    public static function make(DiscoverAutowiringStaticDep $dep): string;
}

trait DiscoverAutowiringStaticTrait
{
    public static function make(DiscoverAutowiringStaticDep $dep): string
    {
        return 'trait';
    }
}

abstract class DiscoverAutowiringStaticBoundAbstract
{
    public function run(): string
    {
        return 'run';
    }
}

class DiscoverAutowiringStaticBoundConcrete extends DiscoverAutowiringStaticBoundAbstract
{
}
