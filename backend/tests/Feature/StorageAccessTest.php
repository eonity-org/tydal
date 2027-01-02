<?php

namespace Tests\Feature;

use App\Enums\ResourceState;
use App\Models\Collection;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\User;
use App\Services\CurrentOrganizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** GET /storage/…: a resource's files, for whoever may see the resource. */
class StorageAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Collection $collection;

    private Resource $resource;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->organization = Organization::factory()->create();
        $owner = $this->member('owner')[0];
        $this->collection = Collection::factory()->create([
            'organization_id' => $this->organization->id,
            'user_owner_id' => $owner->id,
        ]);
        $this->resource = Resource::factory()->forCollection($this->collection->id)->create([
            'organization_id' => $this->organization->id,
            'user_owner_id' => $owner->id,
            'state' => ResourceState::LIVE->value,
        ]);
        $this->path = "{$this->resource->id}/media/1/letter.txt";
        Storage::disk('public')->put($this->path, '0123456789');
    }

    /** @return array{0: User, 1: string} */
    private function member(string $role, ?Organization $organization = null, array $abilities = ['*']): array
    {
        $user = User::factory()->create();
        ($organization ?? $this->organization)->users()->attach($user->id, ['role' => $role]);
        $user->update(['last_organization_id' => ($organization ?? $this->organization)->id]);

        return [$user, $user->createToken('auth-token', $abilities, now()->addHour())->plainTextToken];
    }

    /** As the browser asks for a picture: only the cookie. */
    private function open(?string $token, ?string $path = null, array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance(CurrentOrganizationService::class);
        $this->flushSession();
        $server = $this->transformHeadersToServerVars($headers);

        return $this->call('GET', '/storage/'.($path ?? $this->path), [], $token ? ['JWT' => $token] : [], [], $server);
    }

    public function test_nobody_opens_a_file_without_signing_in(): void
    {
        $this->open(null)->assertUnauthorized();
        $this->open('1|made-up')->assertUnauthorized();
    }

    public function test_every_member_opens_it_with_the_screens_cookie(): void
    {
        foreach (['owner', 'admin', 'editor', 'viewer'] as $role) {
            $response = $this->open($this->member($role)[1])->assertOk();
            $this->assertSame('0123456789', $response->streamedContent(), $role);
        }
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
    }

    public function test_other_organizations_never(): void
    {
        $this->open($this->member('owner', Organization::factory()->create())[1])->assertNotFound();
    }

    public function test_a_person_in_two_organizations_opens_the_files_of_both(): void
    {
        [$user, $token] = $this->member('viewer');
        $second = Organization::factory()->create();
        $second->users()->attach($user->id, ['role' => 'viewer']);
        $user->update(['last_organization_id' => $second->id]); // the other window's

        $this->open($token)->assertOk();
    }

    public function test_access_ends_with_the_membership_the_session_and_the_account(): void
    {
        [$user, $token] = $this->member('viewer');
        $this->open($token)->assertOk();
        $this->organization->users()->detach($user->id);
        $this->open($token)->assertNotFound();

        [$user, $token] = $this->member('viewer');
        $user->tokens()->delete();
        $this->open($token)->assertUnauthorized();

        [$user, $token] = $this->member('viewer');
        $user->forceFill(['is_active' => false])->save();
        $this->open($token)->assertUnauthorized();

        $token = $this->member('viewer')[1];
        $this->organization->forceFill(['is_active' => false])->save();
        $this->open($token)->assertNotFound();
    }

    public function test_a_platform_administrator_opens_every_file(): void
    {
        $admin = User::factory()->create(['is_superadmin' => true]);
        $this->open($admin->createToken('auth-token', ['*'])->plainTextToken)->assertOk();
    }

    public function test_in_the_trash_only_for_whoever_could_restore_it(): void
    {
        $viewer = $this->member('viewer')[1];
        $admin = $this->member('admin')[1];
        $this->resource->delete();

        $this->open($viewer)->assertNotFound();
        $this->open($admin)->assertOk();
    }

    public function test_a_closed_collection_closes_its_files(): void
    {
        $this->collection->forceFill(['is_active' => false])->save();
        $this->open($this->member('admin')[1])->assertNotFound();
    }

    public function test_keys_need_the_read_ability(): void
    {
        $read = $this->member('viewer', null, ['read'])[1];
        $write = $this->member('editor', null, ['write'])[1];

        $this->app['auth']->forgetGuards();
        $this->withToken($read)->get('/storage/'.$this->path)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($write)->get('/storage/'.$this->path)->assertForbidden();
    }

    public function test_parts_of_a_file_and_unchanged_files(): void
    {
        $token = $this->member('viewer')[1];

        $part = $this->open($token, null, ['Range' => 'bytes=2-4'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 2-4/10');
        $this->assertSame('234', $part->streamedContent());

        $this->open($token, null, ['If-None-Match' => $this->open($token)->headers->get('ETag')])->assertStatus(304);
        // unchanged, but no longer theirs
        $this->open(null, null, ['If-None-Match' => $this->open($token)->headers->get('ETag')])->assertUnauthorized();
    }

    public function test_only_files_of_a_resource_and_never_outside_the_folder(): void
    {
        $token = $this->member('owner')[1];
        Storage::disk('public')->put('loose.txt', 'x');

        foreach (['loose.txt', $this->resource->id, "{$this->resource->id}/media", "{$this->resource->id}/nothing.txt",
            "{$this->resource->id}/../loose.txt", "{$this->resource->id}/%2e%2e/loose.txt", "{$this->resource->id}/..%2floose.txt"] as $path) {
            $this->open($token, $path)->assertNotFound();
        }
    }

    public function test_a_page_or_drawing_never_runs_as_tydal(): void
    {
        $token = $this->member('viewer')[1];
        foreach (['page.html' => 'text/html', 'drawing.svg' => 'image/svg+xml'] as $name => $type) {
            Storage::disk('public')->put("{$this->resource->id}/media/2/{$name}", '<svg xmlns="http://www.w3.org/2000/svg"/>');
            $response = $this->open($token, "{$this->resource->id}/media/2/{$name}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringStartsWith($type, $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('sandbox;', $response->headers->get('Content-Security-Policy'));
        }
        $this->assertNull($this->open($token)->headers->get('Content-Security-Policy'));
    }

    /** The web server serves what is in public/ before Laravel is asked. */
    public function test_storage_link_makes_no_open_folder(): void
    {
        $this->assertSame([], config('filesystems.links'));
    }
}
