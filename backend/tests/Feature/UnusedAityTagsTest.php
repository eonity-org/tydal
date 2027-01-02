<?php

namespace Tests\Feature;

use App\Enums\TagReviewer;
use App\Enums\TagVocabulary;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\SemanticTag;
use App\Services\ResourceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Aity writes a tag's description from the document: the tag goes when the last resource with it does. */
class UnusedAityTagsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
    }

    private function tag(string $label, TagVocabulary $from = TagVocabulary::AI_GENERATED, TagReviewer $by = TagReviewer::AITY): SemanticTag
    {
        return SemanticTag::factory()->create([
            'organization_id' => $this->org->id,
            'label' => $label,
            'vocabulary' => $from->value,
            'reviewer' => $by->value,
        ]);
    }

    private function resource(SemanticTag ...$tags): Resource
    {
        $resource = Resource::factory()->create(['organization_id' => $this->org->id]);
        $resource->semanticTags()->attach(array_map(fn (SemanticTag $t) => $t->id, $tags));

        return $resource;
    }

    public function test_deleting_a_resource_for_good_takes_aitys_tags_only_it_had(): void
    {
        $only = $this->tag('Only here');
        $accepted = $this->tag('Accepted by a person', by: TagReviewer::USER);
        $shared = $this->tag('Shared');
        $trashed = $this->tag('Also in the trash');
        $own = $this->tag('Own vocabulary', TagVocabulary::ORGANIZATION, TagReviewer::USER);
        $elsewhere = $this->tag('Unused, of nobody');

        $this->resource($shared);
        $this->resource($trashed)->delete();
        $resource = $this->resource($only, $accepted, $shared, $trashed, $own);

        $resource->delete(); // to the trash: everything stays, it may come back
        $this->assertSame(6, SemanticTag::count());

        app(ResourceService::class)->permanentlyDelete($resource);

        $this->assertModelMissing($only);
        $this->assertModelMissing($accepted);
        foreach ([$shared, $trashed, $own, $elsewhere] as $kept) {
            $this->assertModelExists($kept);
        }
    }

    public function test_the_command_deletes_the_ones_left_behind(): void
    {
        $left = $this->tag('Left behind');
        $used = $this->tag('Used');
        $trashed = $this->tag('In the trash');
        $own = $this->tag('Own vocabulary', TagVocabulary::ORGANIZATION, TagReviewer::USER);
        $this->resource($used);
        $this->resource($trashed)->delete();

        $this->artisan('tags:prune --dry-run')->expectsOutputToContain('Left behind')->assertSuccessful();
        $this->assertModelExists($left);

        $this->artisan('tags:prune')->assertSuccessful();
        $this->assertModelMissing($left);
        foreach ([$used, $trashed, $own] as $kept) {
            $this->assertModelExists($kept);
        }
    }
}
