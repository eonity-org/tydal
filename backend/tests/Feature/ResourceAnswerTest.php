<?php

namespace Tests\Feature;

use App\Enums\SystemFilePurpose;
use App\Models\Collection;
use App\Models\File;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\SystemFile;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** What a resource's answer leaves out, and for whom. */
class ResourceAnswerTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Resource $resource;

    private SystemFile $extracted;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $of = ['organization_id' => $this->organization->id, 'user_owner_id' => $owner->id];
        $this->resource = Resource::factory()->create($of + [
            'collection_id' => Collection::factory()->create($of)->id,
            'embedding' => [0.25, 0.5],
            'promoted_file_metadata' => ['tk:parsed-by' => 'a parser'],
        ]);
        $file = File::factory()->forResource($this->resource->id)->create(['disk' => 'local', 'path' => 'kept/here.jpg']);
        $this->extracted = SystemFile::create([
            'resource_id' => $this->resource->id, 'source_file_id' => $file->id, 'purpose' => SystemFilePurpose::TIKA_METADATA,
            'filename' => 'm.json', 'mime_type' => 'application/json', 'size' => 1, 'path' => 'kept/m.json', 'disk' => 'local', 'is_active' => true,
            'metadata' => ['tika_metadata' => [
                'dc:creator' => 'An Author', 'tiff:Model' => 'A Camera',
                'tk:parsed-by' => 'a parser', 'icc:Version' => '4', 'xmp-raw:crs:Glow' => '1', 'aux:SerialNumber' => '123',
            ]],
        ]);
        $batch = Workspace::factory()->create($of + ['purpose' => 'aity_review', 'is_system' => true]);
        $batch->update(['auto_approve_log' => ['log' => ['Another resource: accepted']]]);
        $batch->resources()->attach($this->resource->id);
    }

    private function answer(string $role, bool $superadmin = false, string $path = ''): TestResponse
    {
        $user = User::factory()->create(['is_superadmin' => $superadmin]);
        $this->organization->users()->attach($user->id, ['role' => $role]);
        $user->update(['last_organization_id' => $this->organization->id]);

        return $this->withToken($user->createToken('t')->plainTextToken)
            ->getJson('/api/v1/'.($path ?: "resources/{$this->resource->id}"))->assertStatus(200);
    }

    public function test_people_get_no_vector_paths_raw_data_or_batch_log(): void
    {
        $answer = $this->answer('admin');

        foreach (['"embedding"', '"disk"', '"path"', 'promoted_file_metadata', 'auto_approve_log'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $answer->getContent());
        }
        // A file's own metadata stays whole: a photographer checks its exposure, colour profile or editing there
        $this->assertEquals(
            $this->extracted->metadata['tika_metadata'],
            $answer->json('data.resource.files.0.latest_tika_system_file.metadata.tika_metadata'),
        );
        $this->assertNotEmpty($answer->json('data.resource.files.0.url'));
        $this->assertCount(1, $answer->json('data.resource.workspaces'));
    }

    public function test_a_platform_administrator_gets_what_the_debug_tab_shows(): void
    {
        $resource = $this->answer('admin', superadmin: true)->json('data.resource');

        $this->assertSame('kept/here.jpg', $resource['files'][0]['path']);
        $this->assertSame('a parser', $resource['promoted_file_metadata']['tk:parsed-by']);
        $this->assertSame('a parser', $resource['files'][0]['latest_tika_system_file']['metadata']['tika_metadata']['tk:parsed-by']);
        $this->assertArrayNotHasKey('embedding', $resource);
        $this->assertArrayNotHasKey('auto_approve_log', $resource['workspaces'][0]);
    }

    public function test_the_list_of_batches_still_gives_their_log(): void
    {
        $this->assertSame(
            ['Another resource: accepted'],
            $this->answer('admin', path: 'workspaces/aity-batches')->json('data.batches.0.auto_approve_log.log'),
        );
    }
}
