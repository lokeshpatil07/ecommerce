<?php

use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeadersMiddleware::class);

        $middleware->redirectGuestsTo(function (Request $request) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Unauthenticated. Please provide a valid Bearer token in the Authorization header.',
                ],
            ], 401);
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $details = [];
                foreach ($e->errors() as $field => $messages) {
                    foreach ($messages as $msg) {
                        $details[] = ['field' => $field, 'message' => $msg];
                    }
                }
                return ApiResponse::error('VALIDATION_ERROR', $e->getMessage(), 422, $details);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error('UNAUTHENTICATED', $e->getMessage() ?: 'Unauthenticated.', 401);
            }
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error('FORBIDDEN', $e->getMessage() ?: 'This action is unauthorized.', 403);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error('NOT_FOUND', 'Resource not found.', 404);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $status = $e->getStatusCode();
                $message = ($status >= 500 && !config('app.debug'))
                    ? 'An unexpected server error occurred.'
                    : ($e->getMessage() ?: 'An error occurred.');

                return ApiResponse::error('HTTP_ERROR', $message, $status);
            }
        });

        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $code = method_exists($e, 'getStatusCode') ? (int)$e->getStatusCode() : 500;
                $status = ($code >= 400 && $code < 600) ? $code : 500;
                $isQueryError = $e instanceof QueryException;
                $errorCode = $isQueryError ? 'DATABASE_ERROR' : 'SERVER_ERROR';

                Log::error('Unhandled API exception', [
                    'error_code' => $errorCode,
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                    'path' => $request->path(),
                    'correlation_id' => $request->attributes->get('correlation_id'),
                ]);

                $safeMessage = config('app.debug') && !$isQueryError
                    ? ($e->getMessage() ?: 'An unexpected server error occurred.')
                    : ($isQueryError
                        ? 'A database error occurred. Please try again later.'
                        : 'An unexpected server error occurred.');

                return ApiResponse::error($errorCode, $safeMessage, $status);
            }
        });
    })->create();

