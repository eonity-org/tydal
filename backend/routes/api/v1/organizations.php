<?php

use App\Http\Controllers\API\OrganizationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Organization Routes
|--------------------------------------------------------------------------
|
| The organizations a person belongs to, read from TYDAL's copies, and
| switching between them. Creating, renaming and deleting organizations, and
| managing their people, happen in TYDIR (docs/architecture/TYDIR.md),
| whose events keep the copies current.
|
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/organizations', [OrganizationController::class, 'index'])
        ->name('organizations.index');

    Route::get('/organizations/{id}', [OrganizationController::class, 'show'])
        ->name('organizations.show');

    Route::post('/organizations/{id}/switch', [OrganizationController::class, 'switch'])
        ->name('organizations.switch');

    Route::get('/organizations/{id}/users', [OrganizationController::class, 'users'])
        ->name('organizations.users');
});
