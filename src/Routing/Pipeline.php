<?php

namespace MacropaySolutions\Framework\Routing;

use MacropaySolutions\Kernel\Contracts\Debug\ExceptionHandler;
use MacropaySolutions\Kernel\Http\Request;
use MacropaySolutions\Kernel\Pipeline\Pipeline as BasePipeline;

/**
 * This extended pipeline catches any exceptions that occur during each slice.
 *
 * The exceptions are converted to HTTP responses for proper middleware handling.
 */
class Pipeline extends BasePipeline
{
    /**
     * Handle the given exception.
     *
     * @param mixed $passable
     * @param \Throwable $e
     * @return mixed
     * @throws \Throwable
     */
    protected function handleException($passable, \Throwable $e)
    {
        if (!$this->container->bound(ExceptionHandler::class) || !$passable instanceof Request) {
            throw $e;
        }

        $handler = $this->container->make(ExceptionHandler::class);

        $handler->report($e);

        return $handler->render($passable, $e);
    }
}
