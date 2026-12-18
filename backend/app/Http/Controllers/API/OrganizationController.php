<?php

namespace App\Http\Controllers\API;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Support\Permissions;
use App\Services\Interfaces\OrganizationServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizationController extends Controller
{
    protected OrganizationServiceInterface $organizationService;

    public function __construct(OrganizationServiceInterface $organizationService)
    {
        $this->organizationService = $organizationService;
    }

    /**
     * Display a listing of the organizations for the authenticated user.
     */
    public function index(): JsonResponse
    {
        $organizations = $this->organizationService->getUserOrganizations();

        return response()->json([
            'success' => true,
            'data' => [
                'organizations' => $organizations,
            ],
            'message' => 'Organizations retrieved successfully',
        ]);
    }

    /**
     * Display the specified organization.
     */
    public function show(string $id): JsonResponse
    {
        $organization = $this->organizationService->getOrganizationById($id);

        if (! $organization) {
            return response()->json([
                'success' => false,
                'message' => 'Organization not found',
            ], 404);
        }

        $this->authorize('view', $organization);

        return response()->json([
            'success' => true,
            'data' => [
                'organization' => $organization,
                // What the organization settings page needs to say "3 of 5
                // used" before offering the button, rather than letting
                // someone fill in a form and meet a 422.
                'collections' => [
                    'used' => $organization->collections()->count(),
                    'quota' => $organization->collectionQuota(),
                ],
            ],
            'message' => 'Organization retrieved successfully',
        ]);
    }

    /**
     * Get users in an organization.
     */
    public function users(string $organizationId): JsonResponse
    {
        $organization = $this->organizationService->getOrganizationById($organizationId);

        if (! $organization) {
            return response()->json([
                'success' => false,
                'message' => 'Organization not found',
            ], 404);
        }

        // This endpoint had no authorization at all — any authenticated user
        // could read any organization's member list.
        $this->authorize('view', $organization);

        $users = $this->organizationService->getOrganizationUsers($organizationId);

        if (! $users) {
            return response()->json([
                'success' => false,
                'message' => 'Organization not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'users' => $users,
            ],
            'message' => 'Organization users retrieved successfully',
        ]);
    }

    /**
     * Switch the current user's active organization.
     */
    public function switch(string $id): JsonResponse
    {
        $organization = $this->organizationService->getOrganizationById($id);

        if (! $organization) {
            return response()->json([
                'success' => false,
                'message' => 'Organization not found',
            ], 404);
        }

        $user = auth()->user();

        // Superadmins can switch to any organization
        if (! $user->is_superadmin) {
            // Check if user belongs to this organization
            if (! $user->organizations()->where('organizations.id', $id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this organization',
                ], 403);
            }
        }

        // Store in database (for API statelessness)
        $user->update(['last_organization_id' => $id]);

        // Refresh the user from database to get updated values
        $user->refresh();

        // Also set in session for web requests
        session()->put('current_organization_id', $id);

        return response()->json([
            'success' => true,
            'message' => 'Organization switched successfully',
            'data' => [
                'organization' => $organization,
            ],
        ]);
    }

}
