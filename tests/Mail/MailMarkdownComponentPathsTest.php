<?php

namespace MacropaySolutions\Kernel\Tests\Mail;

use MacropaySolutions\Kernel\Mail\Markdown;
use PHPUnit\Framework\TestCase;

class MailMarkdownComponentPathsTest extends TestCase
{
    public function testHtmlRenderUsesTheHtmlComponentsEvenAfterATextRender(): void
    {
        $view = new MailMarkdownComponentPathsTestView();
        $markdown = (new \ReflectionClass(MailMarkdownComponentPathsTestMarkdown::class))
            ->newInstanceWithoutConstructor();
        (new \ReflectionProperty($markdown, 'view'))->setValue($markdown, $view);
        $inliner = new MailMarkdownComponentPathsTestInliner();

        $markdown->render('mail', [], $inliner);
        $markdown->renderText('mail');
        $markdown->render('mail', [], $inliner);

        $this->assertSame([['/views/mail/html'], ['/views/mail/text'], ['/views/mail/html']], $view->renderedWith);
    }
}

class MailMarkdownComponentPathsTestView
{
    public array $renderedWith = [];

    private array $hints = [];

    public function flushFinderCache(): void
    {
    }

    public function replaceNamespace(string $namespace, array $hints): static
    {
        $this->hints[$namespace] = $hints;

        return $this;
    }

    public function exists(string $view): bool
    {
        return false;
    }

    public function make(string $view, array $data = []): object
    {
        if ('mail' === $view) {
            $this->renderedWith[] = $this->hints['mail'] ?? null;
        }

        return new class () {
            public function render(): string
            {
                return '';
            }
        };
    }
}

class MailMarkdownComponentPathsTestMarkdown extends Markdown
{
    protected function componentPaths()
    {
        return ['/views/mail'];
    }
}

class MailMarkdownComponentPathsTestInliner
{
    public function convert(string $html, string $css): string
    {
        return $html;
    }
}
