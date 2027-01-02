<?php

namespace Tests\Feature;

use App\Enums\FileRole;
use App\Enums\SystemFilePurpose;
use App\Jobs\ExtractEmbeddedPreview;
use App\Models\Collection;
use App\Models\CollectionScheme;
use App\Models\File;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\SystemFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExtractEmbeddedPreviewJobTest extends TestCase
{
    use RefreshDatabase;

    private Resource $resource;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $org = Organization::factory()->create();
        $this->owner = User::factory()->create();
        $org->users()->attach($this->owner->id, ['role' => 'owner']);

        $scheme = CollectionScheme::create([
            'name' => 'test-scheme',
            'display_name' => 'Test',
            'accepted_mimetypes' => [],
            'is_system' => false,
            'fields' => [],
        ]);
        $collection = Collection::factory()->create([
            'organization_id' => $org->id,
            'user_owner_id' => $this->owner->id,
            'scheme_id' => $scheme->id,
        ]);
        $this->resource = Resource::factory()->create([
            'collection_id' => $collection->id,
            'organization_id' => $org->id,
            'user_owner_id' => $this->owner->id,
        ]);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Create a minimal MP3 file with an embedded JPEG album art via ID3v2.
     * The binary is a real ID3v2.3 header with a single APIC frame.
     */
    private function seedAudioFileWithAlbumArt(): File
    {
        // Minimal 1×1 white JPEG
        $jpegBytes = base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwg'
            .'JC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIy'
            .'MjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAFgAB'
            .'AQEAAAAAAAAAAAAAAAAABgUE/8QAHhAAAQQDAQEBAAAAAAAAAAAAAQACAxESITFB/8QAFAEBAAAAAAAAAA'
            .'AAAAAAAAAAAP/EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAMAwEAAhEDEQA/AKwABkAH/9k='
        );

        // Build a minimal ID3v2.3 APIC frame
        $mimeStr = "image/jpeg\x00"; // mime type string, null-terminated
        $pictureType = "\x03";           // 0x03 = Cover (front)
        $description = "\x00";           // empty description, null-terminated
        $frameData = $mimeStr.$pictureType.$description.$jpegBytes;

        // Text encoding byte (0x00 = ISO-8859-1) prepended to frame data
        $framePayload = "\x00".$frameData;

        // ID3v2 frame: "APIC" + 4-byte big-endian size + 2-byte flags
        $apicFrame = 'APIC'
            .pack('N', strlen($framePayload))
            ."\x00\x00"
            .$framePayload;

        // ID3v2.3 header: "ID3" + version(2.3) + revision(0) + flags(0) + syncsafe size
        $tagSize = strlen($apicFrame);
        $syncsafe = pack('N',
            (($tagSize >> 21) & 0x7F) << 24
            | (($tagSize >> 14) & 0x7F) << 16
            | (($tagSize >> 7) & 0x7F) << 8
            | ($tagSize & 0x7F)
        );
        $id3Header = "ID3\x03\x00\x00".$syncsafe;

        $mp3Content = $id3Header.$apicFrame;

        // Store in fake filesystem
        $path = "{$this->resource->id}/archives/test-audio.mp3";
        Storage::disk('public')->put($path, $mp3Content);

        return $this->resource->files()->create([
            'user_owner_id' => $this->owner->id,
            'filename' => 'test-audio.mp3',
            'mime_type' => 'audio/mpeg',
            'size' => strlen($mp3Content),
            'role' => FileRole::CANONICAL->value,
            'relation' => null,
            'disk' => 'public',
            'path' => $path,
            'is_active' => true,
        ]);
    }

    private function seedAudioFileWithoutAlbumArt(): File
    {
        // 4 bytes of valid MPEG sync + silence — no ID3 header
        $mp3Content = "\xFF\xFB\x90\x00".str_repeat("\x00", 100);
        $path = "{$this->resource->id}/archives/bare-audio.mp3";
        Storage::disk('public')->put($path, $mp3Content);

        return $this->resource->files()->create([
            'user_owner_id' => $this->owner->id,
            'filename' => 'bare-audio.mp3',
            'mime_type' => 'audio/mpeg',
            'size' => strlen($mp3Content),
            'role' => FileRole::CANONICAL->value,
            'relation' => null,
            'disk' => 'public',
            'path' => $path,
            'is_active' => true,
        ]);
    }

    // =========================================================================
    // Guard conditions
    // =========================================================================

    public function test_does_nothing_when_file_not_found(): void
    {
        (new ExtractEmbeddedPreview('00000000-0000-0000-0000-000000000000'))->handle();

        $this->assertNull($this->resource->fresh()->snapshotFile);
    }

    public function test_does_nothing_when_snapshot_already_set(): void
    {
        $existingSnapshot = $this->resource->files()->create([
            'user_owner_id' => $this->owner->id,
            'filename' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 100,
            'role' => FileRole::SUPPORTING->value,
            'relation' => null,
            'usage' => ['snapshot'],
            'disk' => 'public',
            'path' => "{$this->resource->id}/archives/cover.jpg",
            'is_active' => true,
        ]);

        $file = $this->seedAudioFileWithAlbumArt();

        (new ExtractEmbeddedPreview($file->id))->handle();

        // Image snapshot file must remain — no preview system file should be created
        $this->assertSame(
            $existingSnapshot->id,
            $this->resource->fresh()->snapshotFile?->id
        );
        $this->assertNull($this->resource->fresh()->previewSnapshotSystemFile);
    }

    public function test_does_nothing_for_unsupported_mime_type(): void
    {
        $path = "{$this->resource->id}/archives/test.txt";
        Storage::disk('public')->put($path, 'hello');

        $file = $this->resource->files()->create([
            'user_owner_id' => $this->owner->id,
            'filename' => 'test.txt',
            'mime_type' => 'text/plain',
            'size' => 5,
            'role' => FileRole::CANONICAL->value,
            'relation' => null,
            'disk' => 'public',
            'path' => $path,
            'is_active' => true,
        ]);

        (new ExtractEmbeddedPreview($file->id))->handle();

        $this->assertNull($this->resource->fresh()->snapshotFile);
    }

    // =========================================================================
    // Audio album art extraction
    // =========================================================================

    public function test_audio_album_art_creates_preview_snapshot_system_file(): void
    {
        $file = $this->seedAudioFileWithAlbumArt();

        (new ExtractEmbeddedPreview($file->id))->handle();

        $this->assertNotNull($this->resource->fresh()->previewSnapshotSystemFile);
    }

    public function test_audio_album_art_preview_snapshot_has_correct_purpose(): void
    {
        $file = $this->seedAudioFileWithAlbumArt();

        (new ExtractEmbeddedPreview($file->id))->handle();

        $systemFile = $this->resource->fresh()->previewSnapshotSystemFile;
        $this->assertNotNull($systemFile);
        $this->assertSame(SystemFilePurpose::PREVIEW_SNAPSHOT->value, $systemFile->purpose->value);
        $this->assertSame($file->id, $systemFile->source_file_id);
    }

    public function test_audio_album_art_preview_snapshot_has_image_mime(): void
    {
        $file = $this->seedAudioFileWithAlbumArt();

        (new ExtractEmbeddedPreview($file->id))->handle();

        $systemFile = $this->resource->fresh()->previewSnapshotSystemFile;
        $this->assertStringStartsWith('image/', $systemFile->mime_type);
    }

    public function test_audio_album_art_preview_snapshot_uses_fixed_filename(): void
    {
        $file = $this->seedAudioFileWithAlbumArt();

        (new ExtractEmbeddedPreview($file->id))->handle();

        $systemFile = $this->resource->fresh()->previewSnapshotSystemFile;
        $this->assertStringStartsWith('preview-snapshot.', $systemFile->filename);
        $this->assertStringContainsString('/system/preview-snapshot.', $systemFile->path);
    }

    public function test_audio_album_art_does_not_create_extra_file_records(): void
    {
        $file = $this->seedAudioFileWithAlbumArt();
        $countBefore = $this->resource->files()->count();

        (new ExtractEmbeddedPreview($file->id))->handle();

        $this->assertSame($countBefore, $this->resource->files()->count());
    }

    public function test_rerunning_job_replaces_preview_snapshot_not_accumulates(): void
    {
        $file = $this->seedAudioFileWithAlbumArt();

        (new ExtractEmbeddedPreview($file->id))->handle();
        (new ExtractEmbeddedPreview($file->id))->handle();

        $activeCount = SystemFile::where('resource_id', $this->resource->id)
            ->where('purpose', SystemFilePurpose::PREVIEW_SNAPSHOT->value)
            ->where('is_active', true)
            ->count();

        $this->assertSame(1, $activeCount);
    }

    public function test_audio_without_album_art_leaves_preview_snapshot_null(): void
    {
        $file = $this->seedAudioFileWithoutAlbumArt();

        (new ExtractEmbeddedPreview($file->id))->handle();

        $this->assertNull($this->resource->fresh()->previewSnapshotSystemFile);
    }

    public function test_audio_preview_snapshot_is_stored_on_disk(): void
    {
        $file = $this->seedAudioFileWithAlbumArt();

        (new ExtractEmbeddedPreview($file->id))->handle();

        $systemFile = $this->resource->fresh()->previewSnapshotSystemFile;
        Storage::disk('public')->assertExists($systemFile->path);
    }

    // =========================================================================
    // PDF — first page, and graceful degradation
    // =========================================================================

    /** With only what the usual PHP image brings: Ghostscript, and an ImageMagick that may not open PDFs. */
    public function test_pdf_first_page_becomes_the_preview(): void
    {
        if (! trim((string) shell_exec('which gs pdftoppm 2>/dev/null'))) {
            $this->markTestSkipped('Needs Ghostscript or pdftoppm.');
        }

        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
            ."2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 100]>>endobj\n"
            ."trailer<</Root 1 0 R>>\n%%EOF";
        $path = "{$this->resource->id}/archives/letter.pdf";
        Storage::disk('public')->put($path, $pdf);
        $file = $this->resource->files()->create([
            'user_owner_id' => $this->owner->id,
            'filename' => 'letter.pdf',
            'mime_type' => 'application/pdf',
            'size' => strlen($pdf),
            'role' => FileRole::CANONICAL->value,
            'relation' => null,
            'disk' => 'public',
            'path' => $path,
            'is_active' => true,
        ]);

        (new ExtractEmbeddedPreview($file->id))->handle();

        $preview = $this->resource->fresh()->previewSnapshotSystemFile;
        $this->assertNotNull($preview);
        $this->assertSame('image/jpeg', $preview->mime_type);
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($preview->path));
        $this->assertEqualsWithDelta(2, $width / $height, 0.02);
    }

    public function test_a_broken_pdf_leaves_snapshot_null(): void
    {
        $path = "{$this->resource->id}/archives/test.pdf";
        Storage::disk('public')->put($path, '%PDF-1.4 fake content');

        $file = $this->resource->files()->create([
            'user_owner_id' => $this->owner->id,
            'filename' => 'test.pdf',
            'mime_type' => 'application/pdf',
            'size' => 20,
            'role' => FileRole::CANONICAL->value,
            'relation' => null,
            'disk' => 'public',
            'path' => $path,
            'is_active' => true,
        ]);

        (new ExtractEmbeddedPreview($file->id))->handle();

        // No tool can draw it: the job completes without a preview.
        $this->assertNull($this->resource->fresh()->previewSnapshotSystemFile);
    }

    // =========================================================================
    // Documents and videos: in the queue, by the converter and ffmpeg
    // =========================================================================

    private function seedFile(string $name, string $mime): File
    {
        $path = "{$this->resource->id}/media/1/{$name}";
        Storage::disk('public')->put($path, 'contents');

        return $this->resource->files()->create([
            'user_owner_id' => $this->owner->id, 'filename' => $name, 'mime_type' => $mime, 'size' => 8,
            'role' => FileRole::CANONICAL->value, 'relation' => null, 'disk' => 'public', 'path' => $path, 'is_active' => true,
        ]);
    }

    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function test_documents_and_videos_wait_for_the_queue_and_pdfs_do_not(): void
    {
        foreach ([self::DOCX, 'application/vnd.ms-excel', 'application/vnd.oasis.opendocument.presentation', 'video/mp4'] as $mime) {
            $file = new File(['mime_type' => $mime]);
            $this->assertTrue($file->hasRenderedPreview() && $file->rendersPreviewInQueue(), $mime);
        }
        foreach (['application/pdf', 'audio/mpeg'] as $mime) {
            $file = new File(['mime_type' => $mime]);
            $this->assertTrue($file->hasRenderedPreview() && ! $file->rendersPreviewInQueue(), $mime);
        }
        $this->assertFalse((new File(['mime_type' => 'image/png']))->hasRenderedPreview());
        $this->assertFalse((new File(['mime_type' => 'application/zip']))->hasRenderedPreview());
    }

    public function test_a_document_goes_to_the_converter_without_its_name(): void
    {
        config(['tydal.document_converter.url' => 'http://converter:3000/']);
        Http::fake(['converter:3000/*' => Http::response('not a pdf')]);
        $file = $this->seedFile('Private salaries.DOCX', self::DOCX);

        (new ExtractEmbeddedPreview($file->id))->handle();

        Http::assertSent(fn ($request) => $request->url() === 'http://converter:3000/forms/libreoffice/convert'
            && str_contains($request->body(), 'document.docx')
            && ! str_contains($request->body(), 'salaries'));
        // an answer that is no PDF makes no preview, and no error
        $this->assertNull($this->resource->fresh()->previewSnapshotSystemFile);
    }

    public function test_a_document_has_no_preview_without_a_converter_or_when_it_fails(): void
    {
        $file = $this->seedFile('order.docx', self::DOCX);

        config(['tydal.document_converter.url' => null]);
        Http::fake(['*' => Http::response('', 503)]);
        (new ExtractEmbeddedPreview($file->id))->handle();
        Http::assertNothingSent();

        config(['tydal.document_converter.url' => 'http://converter:3000']);
        (new ExtractEmbeddedPreview($file->id))->handle();
        Http::assertSentCount(1);
        $this->assertNull($this->resource->fresh()->previewSnapshotSystemFile);
    }

    public function test_a_document_is_not_converted_twice(): void
    {
        config(['tydal.document_converter.url' => 'http://converter:3000']);
        Http::fake();
        $file = $this->seedFile('order.docx', self::DOCX);
        SystemFile::create([
            'resource_id' => $this->resource->id, 'source_file_id' => $file->id, 'purpose' => SystemFilePurpose::PREVIEW_SNAPSHOT,
            'filename' => 'preview-snapshot.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'disk' => 'public',
            'path' => "{$this->resource->id}/system/preview-snapshot.jpg", 'is_active' => true,
        ]);

        (new ExtractEmbeddedPreview($file->id))->handle();

        Http::assertNothingSent();
    }

    public function test_previews_render_asks_for_the_missing_ones_only(): void
    {
        Queue::fake();
        $file = $this->seedFile('order.docx', self::DOCX);
        $pictured = Resource::factory()->create(['collection_id' => $this->resource->collection_id,
            'organization_id' => $this->resource->organization_id, 'user_owner_id' => $this->owner->id]);
        $pictured->files()->create(['user_owner_id' => $this->owner->id, 'filename' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1,
            'role' => FileRole::COMPONENT->value, 'usage' => ['snapshot'], 'disk' => 'public', 'path' => 'a', 'is_active' => true]);
        $pictured->files()->create(['user_owner_id' => $this->owner->id, 'filename' => 'b.mp4', 'mime_type' => 'video/mp4', 'size' => 1,
            'role' => FileRole::COMPONENT->value, 'disk' => 'public', 'path' => 'b', 'is_active' => true]);

        $this->artisan('previews:render --dry-run')->expectsOutputToContain('1 without a preview')->assertSuccessful();
        Queue::assertNotPushed(ExtractEmbeddedPreview::class);

        $this->artisan('previews:render')->assertSuccessful();
        Queue::assertPushed(ExtractEmbeddedPreview::class, 1);
        $this->assertTrue($file->fresh()->isSnapshot());
    }
}
