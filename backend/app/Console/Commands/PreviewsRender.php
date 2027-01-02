<?php

namespace App\Console\Commands;

use App\Enums\SystemFilePurpose;
use App\Models\File;
use App\Models\Resource;
use App\Models\SystemFile;
use App\Services\ResourceService;
use Illuminate\Console\Command;

/**
 * Previews for resources uploaded before TYDAL could make them (Word, Excel,
 * PowerPoint, video), or while the converter or ffmpeg was missing. Resources
 * that have a picture stay as they are.
 */
class PreviewsRender extends Command
{
    protected $signature = 'previews:render {--dry-run : Only say which}';

    protected $description = 'Make the missing previews of documents and videos';

    public function handle(ResourceService $resources): int
    {
        $count = 0;
        Resource::query()->with('files')->chunkById(100, function ($chunk) use ($resources, &$count) {
            $done = SystemFile::whereIn('resource_id', $chunk->modelKeys())
                ->where('purpose', SystemFilePurpose::PREVIEW_SNAPSHOT->value)
                ->where('is_active', true)
                ->pluck('resource_id')->flip();

            foreach ($chunk as $resource) {
                $files = $resource->files->filter(fn (File $f) => $f->is_active && $f->uncommitted_at === null);
                $starred = $files->first(fn (File $f) => $f->isSnapshot());
                if ($done->has($resource->id) || $starred?->isImage() || ! $files->contains(fn (File $f) => $f->hasRenderedPreview())) {
                    continue;
                }
                $count++;
                $this->line("{$resource->id}  {$resource->name}");
                if (! $this->option('dry-run')) {
                    $resources->ensureSnapshot($resource);
                }
            }
        });
        $this->info($this->option('dry-run') ? "{$count} without a preview" : "{$count} asked for; documents and videos come from the queue");

        return self::SUCCESS;
    }
}
