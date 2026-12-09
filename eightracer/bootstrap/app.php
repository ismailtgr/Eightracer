<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // API-only: tanpa token, kembalikan 401, bukan redirect ke route 'login'.
        $middleware->redirectGuestsTo(fn () => null);
        // Jalankan setelah middleware proxy tepercaya, tetapi sebelum autentikasi rute API.
        $middleware->prependToGroup('api', \App\Http\Middleware\ApiSecurity::class);

        $middleware->alias([
            'role'         => \App\Http\Middleware\EnsureRole::class,
            'b2.role'      => \App\Http\Middleware\CheckRole::class,
            'grade.access' => \App\Http\Middleware\EnsureGradeAndRoleAccess::class,
            'administrator'  => \App\Http\Middleware\RequireAdministrator::class,
            'token.lifetime' => \App\Http\Middleware\EnforceTokenLifetime::class,
        ]);
    })
    
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(function ($request) {
            return $request->is('api/*') || $request->expectsJson();
        });
        
        // API: tanpa token selalu 401 JSON, jangan redirect ke route 'login'.
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });

        // Jangan pernah mengirim detail exception internal atau stack trace lewat API.
        $exceptions->render(function (Throwable $e, $request) {
            if ($request->is('api/*')
                && ! $e instanceof ValidationException
                && ! $e instanceof AuthenticationException
                && ! $e instanceof AuthorizationException
                && ! $e instanceof HttpExceptionInterface) {
                return response()->json(['message' => 'Permintaan tidak dapat diproses.'], 500);
            }
        });
    })->create();
