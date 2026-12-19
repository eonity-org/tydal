<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Roles and their permissions — the single source of truth
    |--------------------------------------------------------------------------
    |
    | Every authorization decision resolves through this file. A policy asks
    | `$user->can('resources.update')`; the Gate::before hook in
    | AppServiceProvider looks the ability up in the acting role's list here.
    | Policies add only CONTEXT on top (same organization, ownership, whether
    | the collection is active) — they no longer carry their own role lists.
    |
    | Two axes live here, and they are not the same thing:
    |   - `superadmin` is a PLATFORM role, held via `users.is_superadmin`. It is
    |     never written to `organization_user.role`. It is how a platform admin
    |     works inside an organization without being a member of it.
    |   - owner / admin / editor / viewer are ORGANIZATION roles, held via the
    |     `organization_user` pivot and named by App\Enums\OrganizationRole.
    |
    | `level` orders the roles. Who belongs to an organization, at which role,
    | and who may change that, is TYDIR's business (docs/architecture/TYDIR.md).
    | A `*` suffix is a prefix wildcard: `resources.*` grants `resources.update`.
    |
    */

    'roles' => [
        'superadmin' => [
            'name' => 'Platform Superadmin',
            'description' => 'Full platform-wide access across all organizations',
            'level' => 999,
            'is_platform_role' => true, // Marks this as a platform-level role
            'permissions' => [
                // Platform-level operations
                'platform.*',
                'platform.organizations.view-all',
                'platform.billing.manage',
                'platform.settings.*',
                'platform.analytics.*',
                'platform.support.*',

                // All organization-level permissions (bypass org restrictions)
                'organizations.*',
                'workspaces.*',
                'collections.*',
                'resources.*',
                'categories.*',
                'tags.*',
                'settings.*',
            ],
        ],

        'owner' => [
            'name' => 'Owner',
            'description' => 'Full control over the organization',
            'level' => 100,
            'permissions' => [
                // The organization (people, roles and the organization itself
                // are managed in TYDIR)
                'organizations.*',

                // Full workspace, collection, resource control
                'workspaces.*',
                'collections.*',
                'resources.*',
                'categories.*',
                'tags.*',

                // Settings
                'settings.*',
            ],
        ],

        'admin' => [
            'name' => 'Administrator',
            'description' => 'Administrative access to all resources',
            'level' => 75,
            'permissions' => [
                // The organization (people, roles and the organization itself
                // are managed in TYDIR)
                'organizations.view',

                // Full workspace, collection, resource control
                'workspaces.*',
                'collections.*',
                'resources.*',
                'categories.*',
                'tags.*',

                // Settings
                'settings.view',
                'settings.update',
            ],
        ],

        'editor' => [
            'name' => 'Editor',
            'description' => 'Can create and edit content',
            'level' => 50,
            'permissions' => [
                // View organization
                'organizations.view',

                // Workspaces: may curate membership of one, but creating and
                // deleting workspaces is an admin act — a workspace is what a
                // vault projects, so spawning one is a publishing decision.
                // Exception: an AiTy Review batch (purpose aity_review) is a
                // system workspace the upload wizard opens; `resources.create`
                // is enough for that (WorkspacePolicy::createAityReviewBatch).
                // For the same reason curating a workspace ATTACHED to a vault
                // is not granted here: that takes
                // `workspaces.manage-vault-resources`, which admins and owners
                // hold through `workspaces.*` (WorkspacePolicy::manageResources).
                'workspaces.view',
                'workspaces.manage-resources',

                // Collections: read and edit, but not create. A collection
                // carries a scheme and an ES index; creating one is structural.
                'collections.view',
                'collections.update',

                // Resource management
                'resources.view',
                'resources.create',
                'resources.update',
                'resources.delete',
                'resources.upload',

                // Category management
                'categories.view',
                'categories.create',
                'categories.update',
                'categories.delete',

                // Tag management
                'tags.view',
                'tags.create',
                'tags.update',
                'tags.delete',
            ],
        ],

        'viewer' => [
            'name' => 'Viewer',
            'description' => 'Read-only access to content',
            'level' => 25,
            'permissions' => [
                // View only
                'organizations.view',
                'workspaces.view',
                'collections.view',
                'resources.view',
                'resources.download',
                'categories.view',
                'tags.view',
            ],
        ],
    ],
];
