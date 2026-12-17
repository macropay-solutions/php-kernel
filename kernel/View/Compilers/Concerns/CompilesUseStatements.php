<?php

namespace MacropaySolutions\Kernel\View\Compilers\Concerns;

trait CompilesUseStatements
{
    /**
     * Compile the use statements into valid PHP.
     *
     * @param string $expression
     * @return string
     */
    protected function compileUse($expression)
    {
        $expression = \trim(\preg_replace('/[()]/', '', $expression), " '\"");
        $alias = '';

        // a group import keeps its commas: {User, Post} became "User as Post"
        if (!\str_contains($expression, '{')) {
            $segments = \explode(',', $expression);
            $expression = \trim($segments[0], " '\"");
            $alias = isset($segments[1]) ? ' as ' . \trim($segments[1], " '\"") : '';
        }

        $modifier = '';

        foreach (['function ', 'const '] as $candidate) {
            if (\str_starts_with($expression, $candidate)) {
                $modifier = $candidate;
                $expression = \ltrim(\substr($expression, \strlen($candidate)));

                break;
            }
        }

        return '<?php use ' . $modifier . '\\' . \ltrim($expression, '\\') . $alias . '; ?>';
    }
}
