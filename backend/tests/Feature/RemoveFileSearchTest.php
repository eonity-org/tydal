<?php

namespace Tests\Feature;

use App\Enums\ResourceState;
use App\Models\Collection;
use App\Models\File;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\SystemFile;
use App\Models\User;
use App\Services\ElasticsearchService;
use App\Services\Interfaces\ResourceServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;
use Tests\TestCase;

/** Once a file is removed, neither the search nor the resource keeps anything of it. */
class RemoveFileSearchTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['canonical', 'supporting', 0])]
    #[TestWith(['canonical', 'supporting', 3])]
    #[TestWith(['component', 'component', 0])]
    #[TestWith(['component', 'component', 3])]
    public function test_nothing_of_the_removed_file_is_left(string $removed, string $kept, int $secondsAfterSaving): void
    {
        Storage::fake('local');
        $this->freezeSecond();
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->users()->attach($user->id, ['role' => 'admin']);
        $user->update(['last_organization_id' => $organization->id]);
        $own = ['organization_id' => $organization->id, 'user_owner_id' => $user->id];
        $collection = Collection::factory()->create($own + ['index_id' => null]);
        $resource = Resource::factory()->create($own + ['collection_id' => $collection->id, 'state' => ResourceState::LIVE->value]);
        $this->file($resource, 'kept', $kept);
        $gone = $this->file($resource, 'gone', $removed);
        app(ResourceServiceInterface::class)->recalculatePromotedMetadata($resource);

        $search = new class extends ElasticsearchService
        {
            public array $document = [];

            public function indexResource(Resource $resource): void
            {
                $this->document = (new ReflectionMethod(ElasticsearchService::class, 'buildDocument'))->invoke($this, $resource->fresh());
            }

            public function indexResourceIntoVaults(Resource $resource): void {}
        };
        $this->instance(ElasticsearchService::class, $search);

        // As the edit window does: it saves the resource, then removes the files.
        $resource->update(['name' => 'Saved']);
        $this->travel($secondsAfterSaving)->seconds();
        $this->withToken($user->createToken('t')->plainTextToken)
            ->deleteJson("/api/v1/resources/{$resource->id}/files/{$gone->id}")->assertOk();

        $this->assertSame('text of kept', $search->document['extracted_text']);
        $this->assertSame(['title' => 'kept'], $search->document['tika_metadata']);
        $this->assertSame(['title' => 'kept'], $resource->fresh()->promoted_file_metadata);
    }

    private function file(Resource $resource, string $name, string $role): File
    {
        $file = File::factory()->create([
            'resource_id' => $resource->id, 'role' => $role, 'is_active' => true, 'disk' => 'local', 'mime_type' => 'text/plain',
            'position' => $name === 'gone' ? 1 : 2, // the removed one would win
        ]);
        Storage::disk('local')->put("texts/{$file->id}.json.gz", (string) gzencode((string) json_encode([['content' => "text of {$name}"]])));
        SystemFile::create([
            'resource_id' => $resource->id, 'source_file_id' => $file->id, 'purpose' => 'extracted_text',
            'filename' => 'text.json.gz', 'mime_type' => 'application/gzip', 'size' => 1,
            'path' => "texts/{$file->id}.json.gz", 'disk' => 'local', 'is_active' => true,
            'metadata' => ['tika_metadata' => ['title' => $name]],
        ]);

        return $file;
    }
}
