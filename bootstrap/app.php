<?php

use App\Exceptions\FriendlyErrorMessage;
use App\Http\Middleware\ReplayOfflineOperation;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class, SecurityHeaders::class, ReplayOfflineOperation::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (Throwable $exception, Request $request): ?Response {
            if ($exception instanceof ValidationException || $exception instanceof HttpResponseException) {
                return null;
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                if ($exception instanceof AuthenticationException) {
                    return response()->json(['message' => FriendlyErrorMessage::forStatus(401)], 401);
                }

                // En desarrollo se deja la respuesta de Laravel con el detalle del fallo para poder depurarlo.
                if (! $exception instanceof HttpExceptionInterface && config('app.debug')) {
                    return null;
                }

                $status = FriendlyErrorMessage::status($exception);

                return response()->json(['message' => FriendlyErrorMessage::message($exception)], $status, $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []);
            }

            if ($exception instanceof AuthenticationException) {
                return null;
            }

            $status = FriendlyErrorMessage::status($exception);

            return response()->view('errors.general', [
                'status' => $status,
                'title' => FriendlyErrorMessage::title($status),
                'message' => FriendlyErrorMessage::message($exception),
            ], $status, $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []);
        });
    })->create();
