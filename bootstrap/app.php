<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::middleware([])->group(function () {
                \Illuminate\Support\Facades\Route::get('/webhook/meta', [\App\Http\Controllers\MetaWebhookController::class, 'verify']);
                \Illuminate\Support\Facades\Route::post('/webhook/meta', [\App\Http\Controllers\MetaWebhookController::class, 'receive']);
                \Illuminate\Support\Facades\Route::get('/webhook/whatsapp', [\App\Http\Controllers\WhatsAppWebhookController::class, 'verify']);
                \Illuminate\Support\Facades\Route::post('/webhook/whatsapp', [\App\Http\Controllers\WhatsAppWebhookController::class, 'receive']);
                \Illuminate\Support\Facades\Route::get('/api/email-sync', \App\Http\Controllers\Api\EmailSyncController::class);
                \Illuminate\Support\Facades\Route::get('/api/sp-availability-sync', \App\Http\Controllers\Api\SpAvailabilitySyncController::class)
                    ->middleware('throttle:20,1')->name('sp-availability.sync');
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);
        $middleware->redirectGuestsTo('/login');
        $middleware->validateCsrfTokens(except: [
            'webhook/meta',
            'webhook/whatsapp',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
