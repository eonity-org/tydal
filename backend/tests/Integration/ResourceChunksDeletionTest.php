<?php

namespace Tests\Integration;

use App\Jobs\DeleteResourceFromElasticsearch;
use App\Models\Collection;
use App\Models\CollectionScheme;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\SearchIndex;
use App\Models\User;
use App\Services\ElasticsearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Deleting a resource for good removes its documents' text from the search
 * too; sending it to the trash doesn't, as it may come back. Real Elasticsearch.
 */
class ResourceChunksDeletionTest extends TestCase
{
    use RefreshDatabase;

    private ElasticsearchService $es;

    private $client;

    private string $chunksIndex;

    private Resource $resource;

    private Resource $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->es = app(ElasticsearchService::class);
        $this->client = (new ReflectionProperty($this->es, 'client'))->getValue($this->es);
        $name = 'test_chunks_'.str_replace('-', '', (string) Str::uuid());
        $this->chunksIndex = $this->es->buildChunksIndexName($name);

        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $scheme = CollectionScheme::create([
            'name' => 'test-scheme', 'display_name' => 'Test', 'accepted_mimetypes' => [], 'is_system' => false, 'fields' => [],
        ]);
        $collection = Collection::factory()->create([
            'organization_id' => $organization->id,
            'user_owner_id' => $user->id,
            'scheme_id' => $scheme->id,
            'index_id' => SearchIndex::create(['index_name' => $name, 'display_name' => 'Test', 'is_active' => true])->id,
        ]);
        [$this->resource, $this->other] = Resource::withoutEvents(fn () => Resource::factory()->count(2)->sequence(fn () => ['id' => (string) Str::uuid7()])->create([
            'organization_id' => $organization->id,
            'collection_id' => $collection->id,
            'user_owner_id' => $user->id,
        ]))->all();

        $this->client->indices()->create(['index' => $this->chunksIndex, 'body' => [
            'settings' => ['number_of_shards' => 1, 'number_of_replicas' => 0],
            'mappings' => ['properties' => ['resource_id' => ['type' => 'keyword']]],
        ]]);
        foreach ([$this->resource, $this->other] as $resource) {
            foreach ([0, 1] as $sequence) {
                $this->client->index(['index' => $this->chunksIndex, 'body' => ['resource_id' => $resource->id, 'sequence' => $sequence, 'content' => 'text']]);
            }
        }
        $this->es->refreshIndex($this->chunksIndex);
    }

    protected function tearDown(): void
    {
        try {
            $this->es->deleteIndex($this->chunksIndex);
        } finally {
            parent::tearDown();
        }
    }

    public function test_the_text_goes_with_the_resource_only_when_deleted_for_good(): void
    {
        DeleteResourceFromElasticsearch::dispatchSync($this->resource->id);
        $this->assertSame(2, $this->chunksOf($this->resource));

        $this->resource->forceDelete();
        $this->assertSame(0, $this->chunksOf($this->resource));
        $this->assertSame(2, $this->chunksOf($this->other));
    }

    private function chunksOf(Resource $resource): int
    {
        $this->es->refreshIndex($this->chunksIndex);

        return $this->client->count(['index' => $this->chunksIndex, 'body' => ['query' => ['term' => ['resource_id' => $resource->id]]]])->asArray()['count'];
    }
}
