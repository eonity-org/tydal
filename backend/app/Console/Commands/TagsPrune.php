<?php

namespace App\Console\Commands;

use App\Models\SemanticTag;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * The tags Aity made that no resource has, left behind before deleting a
 * resource took them along. The ones people made stay.
 */
class TagsPrune extends Command
{
    protected $signature = 'tags:prune {--dry-run : Only say which}';

    protected $description = 'Delete the tags made by Aity that no resource has';

    public function handle(): int
    {
        /** @var Collection<int, SemanticTag> $tags */
        $tags = SemanticTag::unusedFromAity()->orderBy('id')->get();
        foreach ($tags as $tag) {
            $this->line("{$tag->id}  {$tag->label}");
        }

        if ($this->option('dry-run')) {
            $this->info("Found {$tags->count()} unused tag(s) made by Aity.");

            return self::SUCCESS;
        }

        // asked again: a tag may have been put on a resource since
        $deleted = SemanticTag::unusedFromAity()->whereIn('id', $tags->modelKeys())->delete();
        $this->info("Deleted {$deleted} unused tag(s) made by Aity.");

        return self::SUCCESS;
    }
}
