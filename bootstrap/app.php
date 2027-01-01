<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        // Guests hitting a school page go to that school's branded login.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('s/*')
            ? url('s/'.$request->segment(2).'/login')
            : '/');
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('s/*')
            ? url('s/'.$request->segment(2))
            : '/');

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'role' => EnsureRole::class,
        ]);

        // The tenant must be resolved before authentication (so a user of another
        // school gets a 403) and before route-model binding (so {student},
        // {challan}, ... bindings run through the SchoolScope).
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ResolveTenant::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
