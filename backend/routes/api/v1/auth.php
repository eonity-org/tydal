<?php

use App\Http\Controllers\API\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
|
| Sessions of TYDAL's screens (Sanctum tokens), opened through TYDIR.
|
*/

// People sign in through TYDIR, the Eonity account directory
// (docs/architecture/TYDIR.md): its entry token arrives at POST /enter
// (routes/web.php); TYDAL has no passwords of its own to check.

// TYDAL's screens trade TYDIR's one-time entry code for a session (TydirController).
Route::post('/auth/enter', [\App\Http\Controllers\API\TydirController::class, 'exchange'])
    ->middleware('throttle:20,1,auth.enter')
    ->name('auth.enter');

// TYDIR's signed events (TYDIR's docs/products.md): keep people, organizations and roles current.
Route::post('/tydir/events', [\App\Http\Controllers\API\TydirController::class, 'events'])
    ->middleware('throttle:600,1,tydir.events')
    ->name('tydir.events');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me'])
        ->name('auth.me');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('auth.logout');

    Route::post('/refresh', [AuthController::class, 'refresh'])
        ->name('auth.refresh');
});
