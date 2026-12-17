<?php

namespace MacropaySolutions\Kernel\Tests\Notifications;

use MacropaySolutions\Kernel\Mail\MailServiceProvider;
use MacropaySolutions\Kernel\Mail\Markdown;
use MacropaySolutions\Kernel\Notifications\Messages\MailMessage;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;

class NotificationsMailTemplateRenderTest extends ApplicationTestCase
{
    private ?string $dir = null;

    protected function setUp(): void
    {
        if (
            !\class_exists(\League\CommonMark\MarkdownConverter::class)
            || !\class_exists(\TijsVerkoyen\CssToInlineStyles\CssToInlineStyles::class)
        ) {
            $this->markTestSkipped('league/commonmark and tijsverkoyen/css-to-inline-styles are required.');
        }

        parent::setUp();

        $root = \dirname(__DIR__, 2);
        $this->dir = \sys_get_temp_dir() . '/notifications-mail-render-' . \bin2hex(\random_bytes(6));
        \mkdir($this->dir . '/views/vendor', 0777, true);
        \mkdir($this->dir . '/views/emails');
        \mkdir($this->dir . '/compiled');
        \symlink($root . '/kernel/Mail/resources/views', $this->dir . '/views/vendor/mail');
        \symlink($root . '/kernel/Notifications/resources/views', $this->dir . '/views/vendor/notifications');
        \file_put_contents(
            $this->dir . '/views/emails/panel.template.php',
            "<x-mail::message>\n# Title\n\n<x-mail::panel>\nPanel {{ \$name }}\n</x-mail::panel>\n\n"
            . "Thanks\n</x-mail::message>\n"
        );

        (new \ReflectionProperty($this->app, 'namespace'))->setValue($this->app, 'App\\');
        $this->app->configure('view');
        $config = $this->app->make('config');
        $config->set('view.paths', [$this->dir . '/views']);
        $config->set('view.compiled', $this->dir . '/compiled');
        $config->set('app.name', 'Shop');
        $config->set('mail.markdown.paths', [$this->dir . '/views/vendor/mail']);
        $this->app->register(MailServiceProvider::class);
    }

    protected function tearDown(): void
    {
        if (null === $this->dir) {
            return;
        }

        parent::tearDown();

        foreach (\glob($this->dir . '/compiled/*') ?: [] as $file) {
            \unlink($file);
        }

        \unlink($this->dir . '/views/emails/panel.template.php');
        \unlink($this->dir . '/views/vendor/mail');
        \unlink($this->dir . '/views/vendor/notifications');
        \rmdir($this->dir . '/views/emails');
        \rmdir($this->dir . '/views/vendor');
        \rmdir($this->dir . '/views');
        \rmdir($this->dir . '/compiled');
        \rmdir($this->dir);
    }

    public function testTheNotificationMailRendersItsButtonAsHtmlBeforeAndAfterATextRender(): void
    {
        $message = (new MailMessage())
            ->greeting('Hi')
            ->line('Intro [x](https://evil.example) line')
            ->action('Open', 'https://shop.example/o/1');

        $first = (string)$message->render();
        $this->app->make(Markdown::class)->renderText($message->markdown, $message->data());
        $second = (string)$message->render();

        foreach ([$first, $second] as $html) {
            $this->assertMatchesRegularExpression('#<a href="https://shop.example/o/1" class="button#', $html);
            $this->assertStringNotContainsString('<pre', $html);
            $this->assertStringContainsString('Intro [x](https://evil.example) line</p>', $html);
            $this->assertStringNotContainsString('href="https://evil.example', $html);
        }
    }

    public function testAButtonWithAScriptUrlLinksNowhere(): void
    {
        $html = (string)(new MailMessage())->action('Open', 'javascript:alert(1)')->render();

        $this->assertMatchesRegularExpression('#<a href="\#" class="button#', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
    }

    public function testAPanelIsNotTurnedIntoACodeBlock(): void
    {
        $html = (string)$this->app->make(Markdown::class)->render('emails.panel', ['name' => 'Ana']);

        $this->assertStringNotContainsString('<pre', $html);
        $this->assertMatchesRegularExpression('#<td class="panel-item"[^>]*>\s*<p[^>]*>Panel Ana</p>\s*</td>#', $html);
        $this->assertMatchesRegularExpression('#<p[^>]*>Thanks</p>#', $html);
    }
}
