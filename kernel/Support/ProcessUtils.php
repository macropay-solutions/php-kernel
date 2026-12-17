<?php

namespace MacropaySolutions\Kernel\Support;

use InvalidArgumentException;

/**
 * ProcessUtils is a bunch of utility methods.
 *
 * This class was originally copied from Symfony 3.
 */
class ProcessUtils
{
    /**
     * Escapes a string to be used as a shell argument.
     */
    public static function escapeArgument(string $argument): string
    {
        if (\str_contains($argument, "\0")) {
            throw new InvalidArgumentException('NUL bytes are not allowed in shell arguments.');
        }

        // Fix for PHP bug #43784 escapeshellarg removes % from given string
        // Fix for PHP bug #49446 escapeshellarg doesn't work on Windows
        // @see https://bugs.php.net/bug.php?id=43784
        // @see https://bugs.php.net/bug.php?id=49446
        if ('\\' === DIRECTORY_SEPARATOR) {
            return static::escapeWindowsArgument($argument);
        }

        return "'" . \str_replace("'", "'\\''", $argument) . "'";
    }

    protected static function escapeWindowsArgument(string $argument): string
    {
        if ('' === $argument) {
            return '""';
        }

        if (false !== \strpbrk($argument, "\r\n")) {
            throw new InvalidArgumentException('Line breaks are not allowed in shell arguments on Windows.');
        }

        if (1 !== \preg_match('/[()%!^"<>&|\s]/', $argument)) {
            return $argument;
        }

        // escape trailing backslash
        $argument = \preg_replace('/(\\\\+)(?=["^%!]|$)/', '$1$1', $argument);

        // Avoid environment variable expansion
        return '"' . \str_replace(['"', '^', '%', '!'], ['""', '"^^"', '"^%"', '"^!"'], $argument) . '"';
    }

    /**
     * Is the given string surrounded by the given character?
     */
    protected static function isSurroundedBy(string $arg, string $char): bool
    {
        $strlen = \strlen($arg);

        return $strlen > 2 && $char === $arg[0] && $char === $arg[$strlen - 1];
    }
}
