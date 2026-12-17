<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Lets requests from our React app use cookie sessions and CSRF
        // protection on API routes (Sanctum SPA mode).
        $middleware->statefulApi();

        // Protective headers on every answer (A02, Phase 17).
        // $middleware->append(SecurityHeaders::class);

        // Short names we can use in routes: ->middleware('active')
        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'admin' => EnsureUserIsAdmin::class,
        ]);

        // For API URLs, never redirect to a login page. The error handler
        // below then answers with 401 JSON instead.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Always answer API requests with JSON, never with a page or a redirect.
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });

        // One clean 404 message for unknown API URLs and missing records.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Resource not found.'], 404);
            }
        });

        // A wrong HTTP method (for example GET /api/login) must not tell the
        // caller which methods and routes exist (A10/A02, Phase 17).
        // $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
        //     if ($request->is('api/*')) {
        //         return response()->json(['message' => 'Method not allowed.'], 405, [
        //             'Allow' => $e->getHeaders()['Allow'] ?? '',
        //         ]);
        //     }
        // });
    })->create();
