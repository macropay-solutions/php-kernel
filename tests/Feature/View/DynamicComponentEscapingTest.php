<?php

namespace MacropaySolutions\Kernel\Tests\Feature\View;

use MacropaySolutions\Kernel\Tests\ApplicationTestCase;
use MacropaySolutions\Kernel\View\Component;

/**
 * Bound attributes reach a class component through <x-dynamic-component> escaped like through its own tag,
 * and a class component renders inside another component.
 */
class DynamicComponentEscapingTest extends ApplicationTestCase
{
    private const EVIL = '"><script>alert(1)</script>';

    private const ESCAPED = '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;';

    private string $views;

    protected function setUp(): void
    {
        parent::setUp();

        $this->views = \sys_get_temp_dir() . '/dynamic-component-' . \bin2hex(\random_bytes(6));
        \mkdir($this->views);
        // the compiled inline views of an earlier test live in its own (deleted) directory
        Component::flushCache();
        Component::forgetFactory();
        $this->app->configure('view');
        $this->app->make('config')->set('view.paths', [$this->views]);
        $this->app->make('config')->set('view.compiled', $this->views);
    }

    protected function tearDown(): void
    {
        foreach (\glob($this->views . '/*') ?: [] as $file) {
            \unlink($file);
        }

        \rmdir($this->views);

        parent::tearDown();
    }

    public function test_bound_attributes_of_a_dynamic_class_component_are_escaped(): void
    {
        $this->assertSame('<div title="' . self::ESCAPED . '">box</div>', $this->render('<x-box :title="$x" />'));
        $this->assertSame(
            '<div title="' . self::ESCAPED . '">box</div>',
            $this->render('<x-dynamic-component component="box" :title="$x" />')
        );
    }

    public function test_constructor_data_of_a_dynamic_class_component_is_not_escaped_twice(): void
    {
        $this->assertSame(
            '<div label="a&amp;b">a&amp;b</div>',
            $this->render('<x-dynamic-component component="labelled-box" :label="$y" />', 'a&b')
        );
    }

    private function render(string $template, string $y = ''): string
    {
        $compiler = $this->app->make('template.compiler');
        $compiler->component(BoxComponent::class, 'box');
        $compiler->component(LabelledBoxComponent::class, 'labelled-box');

        $path = $this->views . '/' . \bin2hex(\random_bytes(6)) . '.php';
        \file_put_contents($path, $compiler->compileString($template));

        $render = static function (string $__path, $__env, string $x, string $y): string {
            \ob_start();

            try {
                include $__path;
            } finally {
                $output = \ob_get_clean();
            }

            return \trim($output);
        };

        try {
            return $render($path, $this->app->make('view'), self::EVIL, $y);
        } finally {
            \unlink($path);
        }
    }
}

class BoxComponent extends Component
{
    public function render()
    {
        return '<div {{ $attributes }}>box</div>';
    }
}

class LabelledBoxComponent extends Component
{
    public function __construct(public string $label)
    {
    }

    public function render()
    {
        return '<div label="{{ $label }}">{{ $label }}</div>';
    }
}
