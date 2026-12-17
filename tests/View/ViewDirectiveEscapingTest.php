<?php

namespace MacropaySolutions\Kernel\Tests\View;

use MacropaySolutions\Kernel\Support\HtmlString;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;
use MacropaySolutions\Kernel\View\Component;
use MacropaySolutions\Kernel\View\Compilers\TemplateCompiler;

class ViewDirectiveEscapingTest extends ApplicationTestCase
{
    private const EVIL = '"><script>alert(1)</script>';

    private const ESCAPED = '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = \sys_get_temp_dir() . '/view-directives-' . \bin2hex(\random_bytes(6));
        \mkdir($this->dir . '/views', 0777, true);
        \mkdir($this->dir . '/compiled');
        Component::flushCache();
        Component::forgetFactory();
        $this->app->configure('view');
        $this->app->make('config')->set('view.paths', [$this->dir . '/views']);
        $this->app->make('config')->set('view.compiled', $this->dir . '/compiled');
    }

    protected function tearDown(): void
    {
        \exec('rm -rf ' . \escapeshellarg($this->dir));
        Component::flushCache();
        Component::forgetFactory();

        parent::tearDown();
    }

    public function test_a_string_rendered_with_its_cached_view_deleted_renders_again(): void
    {
        $this->assertSame('<p>1</p>', TemplateCompiler::render('<p>{{ $a }}</p>', ['a' => 1], true));
        $this->assertSame('<p>2</p>', TemplateCompiler::render('<p>{{ $a }}</p>', ['a' => 2], true));
        $this->assertSame([], \glob($this->dir . '/compiled/*'));
    }

    public function test_class_and_style_directives_escape_their_values(): void
    {
        $this->assertSame(
            '<div class="a b ' . self::ESCAPED . '"></div>',
            $this->render('<div @class(["a", "b" => true, "c" => false, $x])></div>', ['x' => self::EVIL])
        );
        $this->assertSame(
            '<div style="color: red; ' . self::ESCAPED . ';"></div>',
            $this->render('<div @style(["color: red", "top: 0" => false, $x])></div>', ['x' => self::EVIL])
        );
    }

    public function test_lang_and_choice_escape_only_the_replacement_values(): void
    {
        $this->app->make('translator')->addLines([
            'messages.hi' => '<b>Hello</b> :name :NAME',
            'messages.apples' => '{1} <i>one</i> for :name|[2,*] <i>many</i> for :name',
            'messages.plain' => '<b>Plain</b>',
        ], 'en');

        $this->assertSame(
            '<b>Hello</b> &lt;i&gt;x&lt;/i&gt; &LT;I&GT;X&LT;/I&GT;|<i>many</i> for &lt;i&gt;x&lt;/i&gt;|<b>Plain</b>'
                . '|<b>Hello</b> <u>safe</u> <U>SAFE</U>|<b>Hello</b> &lt;i&gt;x&lt;/i&gt; &LT;I&GT;X&LT;/I&GT;',
            $this->render(
                "@lang('messages.hi', ['name' => \$x])|@choice('messages.apples', 3, ['name' => \$x])"
                    . "|@lang('messages.plain')|@lang('messages.hi', ['name' => \$h])"
                    . "|@lang(['name' => \$x])messages.hi @endlang",
                ['x' => '<i>x</i>', 'h' => new HtmlString('<u>safe</u>')]
            )
        );
    }

    public function test_notification_email_escapes_the_action_text_only_once(): void
    {
        (new \ReflectionProperty($this->app, 'namespace'))->setValue($this->app, 'App\\');
        $view = $this->app->make('view');
        $view->addNamespace('notifications', \dirname(__DIR__, 2) . '/kernel/Notifications/resources/views');
        $view->replaceNamespace('mail', [\dirname(__DIR__, 2) . '/kernel/Mail/resources/views/text']);

        $text = $view->make('notifications::email', [
            'level' => 'info',
            'introLines' => [],
            'outroLines' => [],
            'actionText' => 'Tom & Jerry',
            'actionUrl' => 'https://example.test',
            'displayableActionUrl' => 'https://example.test',
        ])->render();

        $this->assertStringContainsString('"Tom &amp; Jerry" button', $text);
        $this->assertStringNotContainsString('&amp;amp;', $text);
    }

    public function test_use_directive_supports_function_and_const_imports(): void
    {
        $compiler = $this->app->make('template.compiler');

        $this->assertSame(
            '<?php use function \App\helper; ?>',
            $compiler->compileString("@use('function App\\helper')")
        );
        $this->assertSame(
            '<?php use const \App\LIMIT as L; ?>',
            $compiler->compileString("@use('const App\\LIMIT', 'L')")
        );
        $this->assertSame(
            '<?php use function \App\{a, b}; ?>',
            $compiler->compileString("@use('function App\\{a, b}')")
        );
        $this->assertSame(
            '<?php use \App\Models\{User, Post}; ?>',
            $compiler->compileString("@use('App\\Models\\{User, Post}')")
        );
        $this->assertSame('STRTOUPPER', $this->render("@use('function strtoupper', 'up'){{ up('strtoupper') }}"));
    }

    private function render(string $template, array $data = []): string
    {
        $name = 'v' . \bin2hex(\random_bytes(6));
        \file_put_contents($this->dir . '/views/' . $name . '.template.php', $template);

        return $this->app->make('view')->make($name, $data)->render();
    }
}
