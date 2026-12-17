<?php

namespace MacropaySolutions\Kernel\Mail;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use MacropaySolutions\Kernel\Contracts\View\Factory as ViewFactory;
use MacropaySolutions\Kernel\Support\HtmlString;
use MacropaySolutions\Kernel\Support\Str;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

class Markdown
{
    /**
     * The view factory implementation.
     *
     * @var \MacropaySolutions\Kernel\Contracts\View\Factory
     */
    protected $view;

    /**
     * The current theme being used when generating emails.
     *
     * @var string
     */
    protected $theme = 'default';

    /**
     * The registered component paths.
     *
     * @var array
     */
    protected $componentPaths = [];

    /**
     * Whether render() is rendering the mail content: e() then also escapes the markdown brackets.
     */
    private static bool $escapingEchoes = false;

    /**
     * Create a new Markdown renderer instance.
     *
     * @param \MacropaySolutions\Kernel\Contracts\View\Factory $view
     * @param array $options
     * @return void
     */
    public function __construct(ViewFactory $view, array $options = [])
    {
        $this->view = $view;
        $this->theme = $options['theme'] ?? 'default';
        $this->loadComponentsFrom($options['paths'] ?? []);
    }

    /**
     * Render the Markdown template into HTML.
     *
     * @param string $view
     * @param array $data
     * @param \TijsVerkoyen\CssToInlineStyles\CssToInlineStyles|null $inliner
     * @return \MacropaySolutions\Kernel\Support\HtmlString
     */
    public function render($view, array $data = [], $inliner = null)
    {
        $previous = self::$escapingEchoes;
        self::$escapingEchoes = true;

        $this->view->flushFinderCache();

        try {
            $contents = $this->view->replaceNamespace('mail', $this->htmlComponentPaths())
                ->make($view, $data)
                ->render();
        } finally {
            self::$escapingEchoes = $previous;
        }

        // the escapes that no markdown parsed (attributes, raw html) are restored
        $contents = \strtr($contents, ['\\\\' => '\\', '\\[' => '[', '\\]' => ']']);

        $theme = $this->view->exists($customTheme = 'mail.themes.' . $this->theme)
            ? $customTheme
            : 'vendor.mail.html.themes.' . $this->theme;

        return new HtmlString(
            ($inliner ?: new CssToInlineStyles())->convert(
                $contents,
                $this->view->make($theme, $data)->render()
            )
        );
    }

    /**
     * Render the Markdown template into text.
     *
     * @param string $view
     * @param array $data
     * @return \MacropaySolutions\Kernel\Support\HtmlString
     */
    public function renderText($view, array $data = [])
    {
        $this->view->flushFinderCache();

        $contents = $this->view->replaceNamespace(
            'mail',
            $this->textComponentPaths()
        )->make($view, $data)->render();

        return new HtmlString(
            html_entity_decode(preg_replace("/[\r\n]{2,}/", "\n\n", $contents), ENT_QUOTES, 'UTF-8')
        );
    }

    /**
     * Whether the echoes being rendered are mail content that will be parsed as markdown.
     */
    public static function escapesEchoes(): bool
    {
        return self::$escapingEchoes;
    }

    /**
     * Escape an already html-escaped echo so markdown keeps it as text: [label](url) became a link.
     */
    public static function escapeEcho(string $html): string
    {
        return \strtr($html, ['\\' => '\\\\', '[' => '\\[', ']' => '\\]']);
    }

    public static function safeUrl($url)
    {
        $value = \html_entity_decode((string)$url, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (1 !== \preg_match('/^([a-z][a-z0-9+.\-]*):/i', \preg_replace('/[\x00-\x20\x7F]+/', '', $value), $matches)) {
            return $url;
        }

        return \in_array(\strtolower($matches[1]), ['http', 'https', 'mailto'], true) ? $url : '#';
    }

    /**
     * Parse the given Markdown text into HTML.
     *
     * @param string $text
     * @return \MacropaySolutions\Kernel\Support\HtmlString
     */
    public static function parse($text)
    {
        $environment = new Environment([
            'allow_unsafe_links' => false,
        ]);

        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());

        $converter = new MarkdownConverter($environment);

        return new HtmlString($converter->convert($text)->getContent());
    }

    /**
     * Get the HTML component paths.
     *
     * @return array
     */
    public function htmlComponentPaths()
    {
        return array_map(function ($path) {
            return $path . '/html';
        }, $this->componentPaths());
    }

    /**
     * Get the text component paths.
     *
     * @return array
     */
    public function textComponentPaths()
    {
        return array_map(function ($path) {
            return $path . '/text';
        }, $this->componentPaths());
    }

    /**
     * Get the component paths.
     *
     * @return array
     */
    protected function componentPaths()
    {
        return \array_unique(\array_merge($this->componentPaths, [
            \resource_path('views/vendor/mail')
        ]));
    }

    /**
     * Register new mail component paths.
     *
     * @param array $paths
     * @return void
     */
    public function loadComponentsFrom(array $paths = [])
    {
        $this->componentPaths = $paths;
    }

    /**
     * Set the default theme to be used.
     *
     * @param string $theme
     * @return $this
     */
    public function theme($theme)
    {
        $this->theme = $theme;

        return $this;
    }

    /**
     * Get the theme currently being used by the renderer.
     *
     * @return string
     */
    public function getTheme()
    {
        return $this->theme;
    }
}
