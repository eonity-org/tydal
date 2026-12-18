<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected User $regularUser;

    protected string $superAdminToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->superAdmin()->create();
        $this->regularUser = User::factory()->create();
        $this->superAdminToken = $this->superAdmin->createToken('test-token')->plainTextToken;
    }

    // ========== Organization Management Tests ==========

    public function test_superadmin_can_list_all_organizations(): void
    {
        Organization::factory()->count(3)->create();

        $response = $this->withToken($this->superAdminToken)
            ->getJson('/api/v1/platform/organizations');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'organizations' => [
                        'data' => [],
                        'current_page',
                        'total',
                    ],
                ],
            ]);
    }

    public function test_regular_user_cannot_list_all_organizations(): void
    {
        $token = $this->regularUser->createToken('test-token')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/platform/organizations');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Platform superadmin access required',
            ]);
    }

    public function test_guest_cannot_access_platform_endpoints(): void
    {
        $response = $this->getJson('/api/v1/platform/organizations');

        $response->assertStatus(401);
    }

    // ========== Platform Stats Tests ==========

    public function test_superadmin_can_view_platform_stats(): void
    {
        Organization::factory()->count(5)->create(['is_active' => true]);
        Organization::factory()->count(2)->create(['is_active' => false]);
        User::factory()->superAdmin()->count(3)->create();

        $response = $this->withToken($this->superAdminToken)
            ->getJson('/api/v1/platform/stats');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'stats' => [
                        'organizations' => [
                            'total',
                            'active',
                            'suspended',
                        ],
                        'users' => [
                            'total',
                            'superadmins',
                            'active',
                        ],
                        'resources',
                        'storage',
                    ],
                ],
            ]);

        $stats = $response->json('data.stats');
        $this->assertEquals(7, $stats['organizations']['total']);
        $this->assertEquals(5, $stats['organizations']['active']);
        $this->assertEquals(2, $stats['organizations']['suspended']);
    }

    // ========== Platform Settings Tests ==========

    // ========== Platform Users Tests ==========

}
