<?php

namespace Tests\Support;

use App\Models\Resource;
use App\Services\ElasticsearchService;

/** Notes the workspaces each resource had every time it was indexed. */
class IndexedWorkspaces extends ElasticsearchService
{
    /** @var array<string, list<int[]>> resource id => its workspaces, per indexing */
    public array $seen = [];

    public function indexResource(Resource $resource): void
    {
        $this->seen[$resource->id][] = $resource->workspaces()->pluck('workspaces.id')->all();
    }

    public function indexResourceIntoVaults(Resource $resource): void {}

    /** @return int[]|null as the search knows them now */
    public function last(string $resourceId): ?array
    {
        return isset($this->seen[$resourceId]) ? end($this->seen[$resourceId]) : null;
    }
}
