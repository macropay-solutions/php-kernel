<?php

namespace MacropaySolutions\Kernel\Tests\Feature\View;

use InvalidArgumentException;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;
use MacropaySolutions\Kernel\View\Component;
use MacropaySolutions\Kernel\View\ComponentAttributeBag;
use MacropaySolutions\Kernel\View\DynamicComponent;

/**
 * <x-dynamic-component> writes the component, attribute and slot names into a template that is compiled,
 * so a name from the client could run as template code. Slot attributes are passed as a variable.
 */
class DynamicComponentNamesTest extends ApplicationTestCase
{
    private const PAYLOAD = "{{ 'PWN' . 'ED' }}";

    private string $views;

    protected function setUp(): void
    {
        parent::setUp();

        $this->views = \sys_get_temp_dir() . '/dynamic-component-names-' . \bin2hex(\random_bytes(6));
        \mkdir($this->views);
        \mkdir($this->views . '/components');
        \file_put_contents($this->views . '/components/plain.template.php', '<i {{ $attributes }}>{{ $slot }}</i>');
        \file_put_contents(
            $this->views . '/components/titled.template.php',
            '<b {{ $title->attributes }}>{{ $title }}</b>{{ $slot }}'
        );
        \file_put_contents($this->views . '/message.template.php', 'message');
        $this->resetStaticCaches();
        // as in an application: the guessed class names need its namespace
        (new \ReflectionProperty($this->app, 'namespace'))->setValue($this->app, 'App\\');
        $this->app->configure('view');
        $this->app->make('config')->set('view.paths', [$this->views]);
        $this->app->make('config')->set('view.compiled', $this->views);
        $this->app->make('view')->addNamespace('mail', $this->views);

        $compiler = $this->app->make('template.compiler');
        $compiler->component('components.plain', 'plain');
        $compiler->component('components.titled', 'titled');
    }

    protected function tearDown(): void
    {
        $this->resetStaticCaches();

        foreach ([...\glob($this->views . '/components/*') ?: [], ...\glob($this->views . '/*.*') ?: []] as $file) {
            \unlink($file);
        }

        \rmdir($this->views . '/components');
        \rmdir($this->views);

        parent::tearDown();
    }

    public function test_a_component_name_with_template_code_is_rejected(): void
    {
        // mail:: names are taken without a lookup: before the check the payload ran ("messagePWNED<br >")
        $this->expectException(InvalidArgumentException::class);

        $this->render('<x-dynamic-component :component="$x" />', 'mail::message />' . self::PAYLOAD . '<br');
    }

    public function test_valid_component_names_are_accepted(): void
    {
        foreach (['plain', 'mail::message', 'forms.input-text', 'ns::a.b_c-d'] as $name) {
            $this->assertSame($name, (new DynamicComponent($name))->component);
        }
    }

    public function test_an_attribute_name_with_template_code_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid attribute name');

        $this->render(
            '<x-dynamic-component component="plain" :attributes="$x" />',
            new ComponentAttributeBag(["a'=>print('PWNED'),'b" => 1])
        );
    }

    public function test_slot_attributes_are_rendered_and_not_compiled(): void
    {
        $this->assertSame(
            '<b title="{{ &#039;PWN&#039; . &#039;ED&#039; }}">t</b>d',
            $this->render(
                '<x-dynamic-component component="titled"><x-slot name="title" :title="$x">t</x-slot> d'
                . '</x-dynamic-component>',
                self::PAYLOAD
            )
        );
    }

    private function render(string $template, mixed $x): string
    {
        $path = $this->views . '/' . \bin2hex(\random_bytes(6)) . '.php';
        \file_put_contents($path, $this->app->make('template.compiler')->compileString($template));

        $render = static function (string $__path, $__env, mixed $x): string {
            $level = \ob_get_level();
            \ob_start();

            try {
                include $__path;
            } finally {
                // a failed component leaves its own buffers open
                while (\ob_get_level() > $level + 1) {
                    \ob_end_clean();
                }

                $output = \ob_get_clean();
            }

            return \trim($output);
        };

        try {
            return $render($path, $this->app->make('view'), $x);
        } finally {
            \unlink($path);
        }
    }

    private function resetStaticCaches(): void
    {
        Component::flushCache();
        Component::forgetFactory();
        // the tag compiler is kept with the aliases of the first test that used it
        (new \ReflectionProperty(DynamicComponent::class, 'compiler'))->setValue(null, null);
        (new \ReflectionProperty(DynamicComponent::class, 'componentClasses'))->setValue(null, []);
    }
}
