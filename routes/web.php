<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'));

/*
|--------------------------------------------------------------------------
| Tenant routes: /s/{school_slug}/...
|--------------------------------------------------------------------------
| Path-based tenancy (no wildcard DNS/SSL needed to onboard a school).
| ResolveTenant runs before SubstituteBindings, so every {model} binding
| below is automatically constrained to the current school.
| Feature routes are added in Phases 3-4.
*/
Route::prefix('s/{school}')
    ->middleware(['tenant'])
    ->where(['school' => '[a-z0-9][a-z0-9-]{1,62}'])
    ->group(function () {
        // Guest: login screen branded with the school's name/logo (Phase 3).

        Route::middleware(['auth'])->group(function () {
            Route::get('/', fn () => response()->json([
                'school' => tenant(true)?->only(['id', 'name', 'slug']),
            ]))->name('tenant.home');

            // Route::middleware('role:owner,clerk')->group(base_path('routes/tenant/fees.php'));
            // Route::middleware('role:owner,clerk,teacher')->group(base_path('routes/tenant/attendance.php'));
        });
    });
