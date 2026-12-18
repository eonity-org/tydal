<?php

namespace App\Support\Tydir;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * TYDAL's copies of TYDIR's people and organizations (TYDIR plan 3.5): kept
 * under TYDIR's ids, so collections, workspaces and vaults keep pointing at
 * them. Made at a person's first entry, kept current by the entry token and
 * TYDIR's events.
 *
 * An install that had people and organizations before TYDIR moves them first
 * (`php artisan tydir:export`, then TYDIR's `tydal:import`), keeping their
 * ids. Until then an email or an address that exists here under another id
 * is a conflict: refused, never guessed.
 */
class TydirDirectory
{
    public function __construct(private OrganizationService $organizations) {}

    /** The local person for TYDIR's {id, name, email}. */
    public function person(array $person): User
    {
        $email = Str::lower(trim((string) $person['email']));
        // Deleted here before (soft delete) counts too: they come back as they were.
        $user = User::withTrashed()->find($person['id']);
        if ($user?->trashed()) {
            $user->restore();
        }

        $taken = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $person['id'])->exists();
        if ($taken) {
            throw new TydirConflict("This TYDAL already has another account for {$email}. Its people must move to TYDIR first (php artisan tydir:export).");
        }

        if (! $user) {
            $user = new User;
            $user->forceFill([
                'id' => $person['id'],
                'name' => $person['name'],
                'email' => $email,
                // No password of its own: this person signs in through TYDIR.
                'password' => Hash::make(Str::random(64)),
                'email_verified_at' => now(),
                'is_active' => true,
                'is_superadmin' => false,
            ])->save();

            return $user;
        }

        $user->forceFill(['name' => $person['name'], 'email' => $email])->save();

        return $user;
    }

    /**
     * The local organization for TYDIR's {id, slug, name}: made (with its
     * default workspace, owned by $firstMember) when it isn't here yet.
     */
    public function organization(array $org, ?User $firstMember = null): Organization
    {
        $organization = Organization::find($org['id']);
        $slugTaken = Organization::where('slug', $org['slug'])->where('id', '!=', $org['id'])->exists();

        if (! $organization) {
            if ($slugTaken) {
                throw new TydirConflict("This TYDAL already has another organization at the address {$org['slug']}. Its organizations must move to TYDIR first (php artisan tydir:export).");
            }
            if (! $firstMember) {
                throw new TydirConflict("The organization {$org['slug']} isn't in this TYDAL yet: it arrives with its first member.");
            }

            return DB::transaction(function () use ($org, $firstMember) {
                $organization = new Organization;
                $organization->forceFill([
                    'id' => $org['id'],
                    'name' => $org['name'],
                    'slug' => $org['slug'],
                    'type' => 'business',
                    'is_active' => true,
                ])->save();
                $this->organizations->createDefaultWorkspace($organization, $firstMember);

                return $organization;
            });
        }

        $changes = ['name' => $org['name']];
        if (! $slugTaken) {
            $changes['slug'] = $org['slug'];
        }
        $organization->forceFill($changes)->save();

        return $organization;
    }

    /**
     * Their role here, from TYDIR's. TYDAL has no `client` role: a client
     * reads, as a viewer. A TYDIR platform administrator is one here too,
     * with no membership.
     */
    public function setRole(Organization $organization, User $user, string $role): void
    {
        if ($role === 'superadmin') {
            $user->forceFill(['is_superadmin' => true])->save();

            return;
        }

        $local = OrganizationRole::tryFromValue($role === 'client' ? 'viewer' : $role)?->value ?? OrganizationRole::VIEWER->value;
        if ($organization->users()->where('users.id', $user->id)->exists()) {
            $organization->users()->updateExistingPivot($user->id, ['role' => $local]);
        } else {
            $organization->users()->attach($user->id, ['role' => $local]);
        }
        if ($user->last_organization_id === null) {
            $user->forceFill(['last_organization_id' => $organization->id])->save();
        }
    }

    public function removeMember(Organization $organization, User $user): void
    {
        $organization->users()->detach($user->id);
        if ($user->last_organization_id === $organization->id) {
            $user->forceFill(['last_organization_id' => null])->save();
        }
        $this->endSessions($user);
    }

    /** Their sessions here end (they come back through TYDIR). Named API keys stay. */
    public function endSessions(User $user): void
    {
        $user->tokens()->where('name', 'auth-token')->delete();
    }
}
