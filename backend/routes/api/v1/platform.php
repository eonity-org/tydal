<?php

use App\Http\Controllers\API\AiTestController;
use App\Http\Controllers\API\PlatformController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Platform Superadmin Routes
|--------------------------------------------------------------------------
|
| All routes are prefixed with /platform and require superadmin access.
| These routes expose platform-wide operations: managing all users,
| all organizations, all collections, and platform settings.
|
*/

Route::prefix('platform')
    ->middleware(['auth:sanctum', 'superadmin'])
    ->group(function () {

        // ---------------------------------------------------------------
        // Organizations
        // ---------------------------------------------------------------
        Route::get('/organizations', [PlatformController::class, 'listOrganizations'])
            ->name('platform.organizations.list');

        Route::get('/organizations/{id}', [PlatformController::class, 'showOrganization'])
            ->name('platform.organizations.show');

        Route::get('/organizations/{id}/workspaces', [PlatformController::class, 'listOrgWorkspaces'])
            ->name('platform.organizations.workspaces');

        // ---------------------------------------------------------------
        // Users
        // ---------------------------------------------------------------

        // ---------------------------------------------------------------
        // Collections
        // ---------------------------------------------------------------
        Route::get('/collections', [PlatformController::class, 'listCollections'])
            ->name('platform.collections.list');

        Route::post('/collections', [PlatformController::class, 'createCollection'])
            ->name('platform.collections.create');

        Route::get('/collections/{id}', [PlatformController::class, 'showCollection'])
            ->name('platform.collections.show');

        Route::put('/collections/{id}', [PlatformController::class, 'updateCollection'])
            ->name('platform.collections.update');

        Route::delete('/collections/{id}', [PlatformController::class, 'deleteCollection'])
            ->name('platform.collections.delete');

        Route::post('/collections/{id}/duplicate', [PlatformController::class, 'duplicateCollection'])
            ->name('platform.collections.duplicate');

        // ---------------------------------------------------------------
        // AI Services — connectivity test (superadmin only)
        // ---------------------------------------------------------------
        Route::get('/ai/config', [AiTestController::class, 'config'])->name('platform.ai.config');
        Route::get('/ai/ollama/models', [AiTestController::class, 'ollamaModels'])->name('platform.ai.ollama.models');
        Route::post('/ai/test/embedding', [AiTestController::class, 'testEmbedding'])->name('platform.ai.test.embedding');
        Route::post('/ai/test/chat', [AiTestController::class, 'testChat'])->name('platform.ai.test.chat');
        Route::post('/ai/test/vision', [AiTestController::class, 'testVision'])->name('platform.ai.test.vision');

        // ---------------------------------------------------------------
        // Platform stats & settings
        // ---------------------------------------------------------------
        Route::get('/stats', [PlatformController::class, 'platformStats'])
            ->name('platform.stats');

    });
