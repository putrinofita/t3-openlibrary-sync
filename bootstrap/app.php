<?php

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // [ASUMSI] Sanitasi respons error JSON pada rute `api/*` agar tidak membocorkan
        // stack trace, nama class model internal, file, atau nomor baris meskipun APP_DEBUG=true.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return null;
            }

            if ($e instanceof ModelNotFoundException) {
                return response()->json([
                    'message' => 'Resource tidak ditemukan.',
                ], 404);
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $message = $e->getPrevious() instanceof ModelNotFoundException
                    ? 'Resource tidak ditemukan.'
                    : ($e->getMessage() ?: 'Request gagal diproses.');

                return response()->json([
                    'message' => $message,
                ], $status);
            }

            return response()->json([
                'message' => 'Terjadi kesalahan pada server.',
            ], 500);
        });
    })->create();
