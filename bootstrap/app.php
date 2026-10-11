<?php

use App\Console\Commands\RbacSyncCommand;
use App\Enums\RoleName;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        RbacSyncCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            if ($user?->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
                return route('leadership-correspondences.index');
            }

            return route('dashboard');
        });

        $middleware->web(append: [
            SecurityHeaders::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if ($exception->getStatusCode() !== 413) {
                return null;
            }

            $message = 'Ukuran PDF maksimal 10 MB. Pilih file yang lebih kecil.';

            if ($request->header('X-Inertia')) {
                return response()->json(['errors' => ['letter' => $message]], 422);
            }

            return redirect()->back()->withInput($request->except('letter'))->withErrors(['letter' => $message]);
        });
    })->create();
