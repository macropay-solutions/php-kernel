<?php

namespace MacropaySolutions\Kernel\View\Compilers\Concerns;

use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Support\Htmlable;
use MacropaySolutions\Kernel\View\Compilers\TemplateCompiler;
use Stringable;

trait CompilesTranslations
{
    /**
     * Compile the lang statements into valid PHP.
     *
     * @param string|null $expression
     * @return string
     */
    protected function compileLang($expression)
    {
        if (is_null($expression)) {
            return '<?php $__env->startTranslation(); ?>';
        } elseif ($expression[1] === '[') {
            return "<?php \$__env->startTranslation{$expression}; ?>";
        }

        return '<?php echo \\' . TemplateCompiler::class . '::translateEscaped' . $expression . '; ?>';
    }

    /**
     * Compile the end-lang statements into valid PHP.
     *
     * @return string
     */
    protected function compileEndlang()
    {
        return '<?php echo $__env->renderTranslation(); ?>';
    }

    /**
     * Compile the choice statements into valid PHP.
     *
     * @param string $expression
     * @return string
     */
    protected function compileChoice($expression)
    {
        return '<?php echo \\' . TemplateCompiler::class . '::translateChoiceEscaped' . $expression . '; ?>';
    }

    public static function translateEscaped($key, array $replace = [], $locale = null, $fallback = true)
    {
        return Container::getInstance()->make('translator')
            ->get($key, static::escapeTranslationReplacements($replace), $locale, $fallback);
    }

    public static function translateChoiceEscaped($key, $number, array $replace = [], $locale = null)
    {
        return Container::getInstance()->make('translator')
            ->choice($key, $number, static::escapeTranslationReplacements($replace), $locale);
    }

    public static function escapeTranslationReplacements(array $replace): array
    {
        return \array_map(
            static fn($value) => \is_string($value) || ($value instanceof Stringable && !$value instanceof Htmlable)
                ? \e((string)$value)
                : $value,
            $replace
        );
    }
}
