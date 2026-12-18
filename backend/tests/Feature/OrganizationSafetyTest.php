<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fixes found while building TYDIR from TYDAL's account code (18 Dec 2026),
 * each with the case that showed it.
 */
class OrganizationSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function as(User $who): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($who->createToken('t', ['*'])->plainTextToken);
    }

    private function member(Organization $org, string $role): User
    {
        $user = User::factory()->create();
        $org->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    // ------------------------------------------------- roles per organization

    // ------------------------------------------------- updating an organization

    // ------------------------------------------------- roles per organization

    public function test_an_organizations_pages_need_membership_there(): void
    {
        // Rights come from the organization asked about, never from the one the
        // person works in (Permissions::roleIn).
        $a = Organization::factory()->create();
        $b = Organization::factory()->create();
        $person = $this->member($a, 'admin');
        $person->update(['last_organization_id' => $a->id]);

        $this->as($person)->getJson("/api/v1/organizations/{$b->id}/users")->assertForbidden();
        $this->as($person)->getJson("/api/v1/organizations/{$a->id}/users")->assertOk();
    }

    // ------------------------------------------------- limits

    public function test_each_route_counts_its_own_limit(): void
    {
        // throttle:N,1 without a prefix shared one counter per visitor across
        // every limited route: one route's traffic used up another's budget.
        for ($i = 0; $i < 25; $i++) {
            $this->postJson('/api/v1/tydir/events', []);
        }

        // /auth/enter allows 20 a minute: had it counted the 25 above, this would be 429.
        $this->postJson('/api/v1/auth/enter', ['code' => 'not-a-code'])->assertStatus(410);
    }

    // ------------------------------------------------- people

    public function test_platform_administrator_status_is_never_mass_assigned(): void
    {
        $user = User::factory()->create();

        $user->update(['is_superadmin' => true, 'is_active' => false]);

        $this->assertFalse((bool) $user->fresh()->is_superadmin);
        $this->assertTrue((bool) $user->fresh()->is_active);
    }

    // ------------------------------------------------- limits

}
