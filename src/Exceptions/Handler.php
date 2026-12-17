<?php

namespace MacropaySolutions\Framework\Exceptions;

use Exception;
use Fruitcake\Cors\CorsService;
use MacropaySolutions\Kernel\Auth\Access\AuthorizationException;
use MacropaySolutions\Kernel\Auth\AuthenticationException;
use MacropaySolutions\Kernel\Contracts\Debug\ExceptionHandler;
use MacropaySolutions\Kernel\Contracts\Support\Responsable;
use MacropaySolutions\Kernel\Database\Obvious\ModelNotFoundException;
use MacropaySolutions\Kernel\Database\MultipleRecordsFoundException;
use MacropaySolutions\Kernel\Database\RecordsNotFoundException;
use MacropaySolutions\Kernel\Http\Exceptions\HttpResponseException;
use MacropaySolutions\Kernel\Http\JsonResponse;
use MacropaySolutions\Kernel\Http\Request;
use MacropaySolutions\Kernel\Http\Response;
use MacropaySolutions\Kernel\Session\TokenMismatchException;
use MacropaySolutions\Kernel\Support\Arr;
use MacropaySolutions\Kernel\Support\Str;
use MacropaySolutions\Kernel\Validation\ValidationException;
use MacropaySolutions\Kernel\View\ViewException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Application as ConsoleApplication;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\ConflictingHeadersException;
use Symfony\Component\HttpFoundation\Exception\JsonException as HttpJsonException;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler implements ExceptionHandler
{
    /**
     * A list of the exception types that should not be reported.
     *
     * @var array
     */
    protected $dontReport = [];

    /**
     * A list of the internal exception types that should not be reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $internalDontReport = [
        AuthenticationException::class,
        AuthorizationException::class,
        HttpException::class,
        HttpResponseException::class,
        ModelNotFoundException::class,
        MultipleRecordsFoundException::class,
        RecordsNotFoundException::class,
        BadRequestException::class,
        ConflictingHeadersException::class,
        HttpJsonException::class,
        SuspiciousOperationException::class,
        TokenMismatchException::class,
        ValidationException::class,
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected array $dontFlash = [
        'current_password',
        'password',
        'token',
        'password_confirmation',
    ];

    /**
     * Report or log an exception.
     *
     * @param \Throwable $e
     * @return void
     *
     * @throws \Exception
     */
    public function report(Throwable $e)
    {
        if ($this->shouldntReport($e)) {
            return;
        }

        if (method_exists($e, 'report')) {
            if ($e->report() !== false) {
                return;
            }
        }

        try {
            $logger = app(LoggerInterface::class);
        } catch (Exception $ex) {
            throw $e; // throw the original exception
        }

        $logger->error($e->getMessage(), ['exception' => $e]);
    }

    /**
     * Determine if the exception should be reported.
     *
     * @param \Throwable $e
     * @return bool
     */
    public function shouldReport(Throwable $e)
    {
        return !$this->shouldntReport($e);
    }

    /**
     * Determine if the exception is in the "do not report" list.
     *
     * @param \Throwable $e
     * @return bool
     */
    protected function shouldntReport(Throwable $e)
    {
        foreach (\array_merge($this->dontReport, $this->internalDontReport) as $type) {
            if ($e instanceof $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param \MacropaySolutions\Kernel\Http\Request $request
     * @param \Throwable $e
     * @return \Symfony\Component\HttpFoundation\Response
     *
     * @throws \Throwable
     */
    public function render($request, Throwable $e)
    {
        // -------------------------------------------------------------
        // CORS Universal Preflight Interceptor
        // -------------------------------------------------------------
        if (
            (
                $e instanceof MethodNotAllowedHttpException
                || $e instanceof NotFoundHttpException
            )
            && $request->getRealMethod() === 'OPTIONS'
            && ([] !== $config = \app('config')->get('cors', []))
            && ($service = \app(CorsService::class, [$config]))->isPreflightRequest($request)
        ) {
            $origin = $request->headers->get('Origin');

            if ('' === (string)$origin) {
                return \app(Response::class, ['', 204, []]);
            }

            $response = $service->addPreflightRequestHeaders(\app(Response::class, ['', 204, []]), $request);

            return $service->varyHeader($response, 'Access-Control-Request-Method');
        }
        // -------------------------------------------------------------

        if (\method_exists($e, 'render')) {
            if (null !== ($response = $e->render($request)) && false !== $response) {
                return $response;
            }

            if ($e instanceof ViewException && null !== $e->getPrevious()) {
                return $this->render($request, $e->getPrevious());
            }
        } elseif ($e instanceof Responsable) {
            return $e->toResponse($request);
        }

        $e = $this->prepareException($e);

        if ($e instanceof HttpResponseException) {
            return $e->getResponse();
        }

        if ($e instanceof AuthenticationException) {
            return $this->unauthenticated($request, $e);
        }

        if ($e instanceof ValidationException && $e->getResponse()) {
            return $e->getResponse();
        }

        if ($e instanceof ValidationException) {
            return $this->convertValidationExceptionToResponse($request, $e);
        }

        return $request->expectsJson()
            ? $this->prepareJsonResponse($request, $e)
            : $this->prepareResponse($request, $e);
    }

    /**
     * Convert a validation exception that has no response into a response.
     *
     * A redirect is returned only when a redirect URL was set, the session is started and JSON is not expected.
     * Otherwise, the same 422 JSON error map as the controller validate() method is returned.
     */
    protected function convertValidationExceptionToResponse(
        Request $request,
        ValidationException $e
    ): \Symfony\Component\HttpFoundation\Response {
        if (
            \is_string($e->redirectTo)
            && '' !== $e->redirectTo
            && !$request->expectsJson()
            && $request->hasSession()
        ) {
            return \redirect($e->redirectTo)
                ->withInput(Arr::except($request->input(), $this->dontFlash))
                ->withErrors($e->errors(), $e->errorBag);
        }

        return \di(JsonResponse::class, [$e->errors(), $e->status]);
    }

    /**
     * Convert an authentication exception into a response.
     *
     * A redirect is returned only when a redirect URL was set and JSON is not expected. Otherwise, 401.
     */
    protected function unauthenticated(
        Request $request,
        AuthenticationException $e
    ): \Symfony\Component\HttpFoundation\Response {
        $redirectTo = (string)$e->redirectTo();

        if ('' !== $redirectTo && !$request->expectsJson()) {
            return \redirect($redirectTo);
        }

        return $request->expectsJson()
            ? $this->prepareJsonResponse($request, new HttpException(401, $e->getMessage(), $e))
            : $this->prepareResponse($request, new HttpException(401, $e->getMessage(), $e));
    }

    /**
     * Prepare exception for rendering.
     */
    protected function prepareException(Throwable $e): Throwable
    {
        return match (true) {
            $e instanceof ModelNotFoundException => new NotFoundHttpException($e->getMessage(), $e),
            $e instanceof AuthorizationException => new HttpException($e->status() ?? 403, $e->getMessage()),
            $e instanceof TokenMismatchException => new HttpException(419, $e->getMessage(), $e),
            $e instanceof SuspiciousOperationException => new NotFoundHttpException('Bad hostname provided.', $e),
            $e instanceof RecordsNotFoundException => new NotFoundHttpException('Not found.', $e),
            $e instanceof RequestExceptionInterface && !$e instanceof \LogicException
                => new BadRequestHttpException('Bad request.', $e),
            default => $e,
        };
    }

    /**
     * Prepare a JSON response for the given exception.
     *
     * @param \MacropaySolutions\Kernel\Http\Request $request
     * @param \Throwable $e
     * @return \MacropaySolutions\Kernel\Http\JsonResponse
     */
    protected function prepareJsonResponse($request, Throwable $e)
    {
//        return new JsonResponse(
        return \di(JsonResponse::class, [
            $this->convertExceptionToArray($e),
            $this->isHttpException($e) ? $e->getStatusCode() : 500,
            $this->isHttpException($e) ? $e->getHeaders() : [],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
        ]);
    }

    /**
     * Convert the given exception to an array.
     *
     * @param \Throwable $e
     * @return array
     */
    protected function convertExceptionToArray(Throwable $e)
    {
        return config('app.debug', false) ? [
            'message' => $e->getMessage(),
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => collect($e->getTrace())->map(function ($trace) {
                return Arr::except($trace, ['args']);
            })->all(),
        ] : [
            'message' => $this->isHttpException($e) ? $e->getMessage() : 'Server Error',
        ];
    }

    /**
     * Prepare a response for the given exception.
     *
     * @param \MacropaySolutions\Kernel\Http\Request $request
     * @param \Throwable $e
     * @return \MacropaySolutions\Kernel\Http\Response
     */
    protected function prepareResponse($request, Throwable $e)
    {
//        $response = new Response(
        $response = \di(Response::class, [
            \config('app.debug', false) ? $this->renderExceptionWithSymfony($e, true) : '<html>' .
                '<body style="display: grid; place-content: center; height: 100vh; margin: 0; text-align: center;">' .
                '<h1>' . (
                    $status = $this->isHttpException($e) ? $e->getStatusCode() : 500
                ) . ': ' . __(Response::$statusTexts[$status] ?? [
                    419 => 'Page Expired'
                ][$status] ?? 'Server Error') . '</h1></body></html>',
            $this->isHttpException($e) ? $e->getStatusCode() : 500,
            $this->isHttpException($e) ? $e->getHeaders() : [],
        ]);

        $response->exception = $e;

        return $response;
    }

    /**
     * Render an exception to a string using Symfony.
     *
     * @param \Throwable $e
     * @param bool $debug
     * @return string
     */
    protected function renderExceptionWithSymfony(Throwable $e, $debug)
    {
        $renderer = new HtmlErrorRenderer($debug);

        return $renderer->render($e)->getAsString();
    }

    /**
     * Render an exception to the console.
     *
     * @param \Symfony\Component\Console\Output\OutputInterface $output
     * @param \Throwable $e
     * @return void
     */
    public function renderForConsole($output, Throwable $e)
    {
        if ($e instanceof CommandNotFoundException) {
            $message = Str::of($e->getMessage())->explode('.')->first();

            if ([] !== ($alternatives = $e->getAlternatives())) {
                $message .= '. Did you mean one of these?';

                $output->writeln('<error>' . $message . '</error>');
                foreach ($e->getAlternatives() as $alternative) {
                    $output->writeln('  - ' . $alternative);
                }

                $output->writeln('');

                return;
            }

            $output->writeln('<error>' . $message . '</error>');

            return;
        }

        (new ConsoleApplication())->renderThrowable($e, $output);
    }

    /**
     * Determine if the given exception is an HTTP exception.
     *
     * @param \Throwable $e
     * @return bool
     */
    protected function isHttpException(Throwable $e)
    {
        return $e instanceof HttpExceptionInterface;
    }
}
