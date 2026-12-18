<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Services\CurrentOrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    protected CurrentOrganizationService $organizationService;

    public function __construct(CurrentOrganizationService $organizationService)
    {
        $this->organizationService = $organizationService;
    }

    /**
     * Get authenticated user.
     */
    public function me(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $user->load('organizations');

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_superadmin' => $user->is_superadmin,
                    'is_active' => $user->is_active,
                    'organizations' => $user->organizations,
                    'current_organization_id' => $this->organizationService->getCurrentOrganizationId(),
                    'current_organization_role' => $this->organizationService->getUserRole(),
                    // What the dashboard uses to decide which write controls to
                    // show. Advisory only — every endpoint still authorizes.
                    'permissions' => currentPermissions(),
                ],
            ],
            'message' => 'User retrieved successfully',
        ]);
    }

    /**
     * Logout user and revoke token.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user) {
            // Revoke current token
            $request->user()->currentAccessToken()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully',
        ]);
    }

    /**
     * Refresh token.
     */
    public function refresh(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        // Scoped API keys must not refresh: the refreshed token carries ['*'],
        // so allowing it would let a limited key escalate to full access.
        $current = $request->user()->currentAccessToken();
        if (! $current->can('*')) {
            return response()->json([
                'success' => false,
                'message' => 'API keys cannot be refreshed. Issue a new key instead.',
            ], 403);
        }

        // Delete current token and create new one
        $current->delete();
        $token = $user->createToken('auth-token', ['*'], now()->addHour());

        return response()->json([
            'success' => true,
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ],
            'message' => 'Token refreshed successfully',
        ]);
    }
}
