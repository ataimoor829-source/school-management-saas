<?php

use App\Http\Controllers\Tenant\Auth\LoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'));

/*
|--------------------------------------------------------------------------
| Tenant routes: /s/{school_slug}/...
|--------------------------------------------------------------------------
| Path-based tenancy (no wildcard DNS/SSL needed to onboard a school).
| ResolveTenant runs before auth and route-model binding, so every {model} binding
| is automatically constrained to the current school.
*/
Route::prefix('s/{school}')
    ->middleware(['tenant'])
    ->where(['school' => '[a-z0-9][a-z0-9-]{1,62}'])
    ->group(function () {
        Route::middleware('guest')->group(function () {
            Route::get('login', [LoginController::class, 'create'])->name('tenant.login');
            Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login')->name('tenant.login.store');
        });

        Route::middleware(['auth'])->group(function () {
            Route::post('logout', [LoginController::class, 'destroy'])->name('tenant.logout');
            require __DIR__.'/tenant.php';
        });
    });
