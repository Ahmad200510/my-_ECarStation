<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureAdminPermission;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
  ->withRouting(
    web: __DIR__.'/../routes/web.php',
    api: __DIR__.'/../routes/api.php',
    commands: __DIR__.'/../routes/console.php',
    health: '/up',
  )
  ->withMiddleware(function (Middleware $middleware) {
    $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('admin.login'));
    $middleware->web(append: [SetLocale::class]);

    $middleware->alias([
      'admin.access' => EnsureUserIsAdmin::class,
      'admin.permission' => EnsureAdminPermission::class,
      'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
      'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
    ]);
  })
  ->withExceptions(function (Exceptions $exceptions) {
    $exceptions->render(function (ValidationException $exception, Request $request) {
      if (!$request->is('api/*')) {
        return null;
      }

      return response()->json([
        'success' => false,
        'message' => 'The given data was invalid.',
        'errors' => $exception->errors(),
      ], 422);
    });
    $exceptions->render(function (AuthenticationException $exception, Request $request) {
      if (!$request->is('api/*')) {
        return null;
      }

      return response()->json([
        'success' => false,
        'message' => 'Unauthenticated.',
        'errors' => null,
      ], 401);
    });
    $exceptions->render(function (AuthorizationException $exception, Request $request) {
      if (!$request->is('api/*')) {
        return null;
      }

      return response()->json([
        'success' => false,
        'message' => 'Forbidden.',
        'errors' => null,
      ], 403);
    });
    $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
      if (!$request->is('api/*')) {
        return null;
      }

      return response()->json([
        'success' => false,
        'message' => 'Resource not found.',
        'errors' => null,
      ], 404);
    });
    $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
      if (!$request->is('api/*')) {
        return null;
      }

      return response()->json([
        'success' => false,
        'message' => $exception->getMessage() ?: 'Request failed.',
        'errors' => null,
      ], $exception->getStatusCode());
    });
  })->create();