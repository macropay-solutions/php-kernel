<?php

namespace MacropaySolutions\Kernel\Tests\View;

use MacropaySolutions\Kernel\Filesystem\Filesystem;
use MacropaySolutions\Kernel\View\Compilers\TemplateCompiler;
use PHPUnit\Framework\TestCase;

/**
 * A statement was compiled at the first earlier copy of its text that was not a statement ("x@csrf", an email),
 * and the real statement was left as plain text.
 */
class TemplateCompilerStatementPositionTest extends TestCase
{
    private TemplateCompiler $compiler;

    protected function setUp(): void
    {
        $this->compiler = new TemplateCompiler(new Filesystem(), \sys_get_temp_dir());
        $this->compiler->directive('foo', static fn ($expression): string => '<?php foo(' . $expression . '); ?>');
    }

    public function testStatementAfterTheSameTextThatIsNotAStatement(): void
    {
        $this->assertSame("x@csrf\n<?php echo csrf_field(); ?>\n", $this->compiler->compileString("x@csrf\n@csrf\n"));
        $this->assertSame("a@foo\n<?php foo(); ?>\n", $this->compiler->compileString("a@foo\n@foo\n"));
        $this->assertSame('me@foo.com <?php foo(); ?>', $this->compiler->compileString('me@foo.com @foo'));
    }

    public function testStatementWithArgumentsAfterTheSameText(): void
    {
        $this->assertSame('mail@foo(1) <?php foo(1); ?>', $this->compiler->compileString('mail@foo(1) @foo(1)'));
        $this->assertSame("a@foo(')') <?php foo(')'); ?>", $this->compiler->compileString("a@foo(')') @foo(')')"));
        $this->assertSame(
            'x@if($a) <?php if($a): ?> <?php endif; ?>',
            $this->compiler->compileString('x@if($a) @if($a) @endif')
        );
    }

    public function testStatementBeforeTheSameTextIsUnchanged(): void
    {
        $this->assertSame("<?php echo csrf_field(); ?>\nx@csrf\n", $this->compiler->compileString("@csrf\nx@csrf\n"));
    }

    public function testArgumentWithANumberThatIsTheOffsetOfTheNextStatement(): void
    {
        // the next statement is at offset 16: the "16" in the arguments must not hide it
        $this->assertSame(
            '<?php foo(f(x) 16 y); ?> <?php foo(); ?>',
            $this->compiler->compileString('@foo(f(x) 16 y) @foo')
        );
    }
}
