<?php

namespace MacropaySolutions\Kernel\Database;

use PDOException;
use Throwable;

final class DetectableErrorMessage
{
    private const STATEMENT_ERROR_CLASSES = ['21', '22', '23', '42', '44'];

    private const MIN_DETECTABLE_LENGTH = 9;

    public static function of(Throwable $e): ?string
    {
        $bindings = null;

        if ($e instanceof QueryException) {
            $bindings = $e->getBindings();
            $e = $e->getPrevious() ?? $e;
        }

        $message = $e->getMessage();

        if (\in_array(\substr(self::sqlState($e, $message), 0, 2), self::STATEMENT_ERROR_CLASSES, true)) {
            return null;
        }

        if (null === $bindings) {
            return $message;
        }

        foreach ($bindings as $value) {
            if (
                (\is_string($value) || $value instanceof \Stringable)
                && \strlen($value = (string)$value) >= self::MIN_DETECTABLE_LENGTH
            ) {
                $message = \str_replace($value, '', $message);
            }
        }

        return (string)\preg_replace(['/(?<![A-Za-z])\'[^\']*\'/', '/"[^"]*"/', '/`[^`]*`/'], '', $message);
    }

    private static function sqlState(Throwable $e, string $message): string
    {
        if ($e instanceof PDOException && \is_string($e->errorInfo[0] ?? null)) {
            return $e->errorInfo[0];
        }

        return 1 === \preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $message, $matches) ? $matches[1] : '';
    }
}
