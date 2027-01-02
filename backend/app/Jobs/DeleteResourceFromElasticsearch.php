<?php

namespace App\Jobs;

use App\Services\ElasticsearchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeleteResourceFromElasticsearch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    /** @param  bool  $forGood  the resource itself is going: its text goes too */
    public function __construct(private readonly string $resourceId, private readonly bool $forGood = false) {}

    public function handle(ElasticsearchService $es): void
    {
        $es->deleteResource($this->resourceId);
        $es->removeResourceFromVaultIndexes($this->resourceId);

        if ($this->forGood) {
            $es->deleteResourceChunks($this->resourceId);
        }
    }
}
