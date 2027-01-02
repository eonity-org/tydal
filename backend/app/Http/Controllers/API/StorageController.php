<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Resource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Mime\MimeTypes;

/**
 * GET /storage/{resource}/…: the files of a resource (originals, sizes,
 * previews), for whoever may see that resource and nobody else. The folder is
 * not linked under public/: a copied address is worth nothing without a
 * session. Vaults have their own door (VaultNamespaceController).
 */
class StorageController extends Controller
{
    /** Types a browser would run as a page of TYDAL's own address, with its session at hand. */
    private const ACTIVE = '#^(text/html|(text|application)/xml|.+\+xml|.+/javascript)$#';

    public function show(Request $request, string $path): BinaryFileResponse
    {
        Auth::shouldUse('sanctum'); // as the `auth:sanctum` of the API's routes: the policies ask Auth
        $user = Auth::user();
        abort_unless($user && $user->is_active, 401, 'Sign in to TYDAL to open this file.');

        // From here on, everything refused looks the same: not found.
        $segments = explode('/', $path);
        abort_if(array_intersect($segments, ['', '.', '..']) || str_contains($path, "\0"), 404);
        abort_unless(Str::isUuid($segments[0]), 404);

        $resource = Resource::withTrashed()->with('collection')->find($segments[0]);
        abort_unless((bool) $resource, 404);

        // The file's own organization, not the one last opened: two windows may
        // show two. It counts only if the person belongs to it
        // (CurrentOrganizationService).
        $request->headers->set('X-Organization-ID', $resource->organization_id);
        // In the trash, only for whoever could take it out.
        abort_unless($user->can($resource->trashed() ? 'restore' : 'view', $resource), 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($path) && is_file($disk->path($path)), 404);

        $file = $disk->path($path);
        $response = new BinaryFileResponse($file, public: false);
        $response->setEtag(dechex((int) filemtime($file)).'-'.dechex((int) filesize($file)));
        // Kept by the browser, but asked about every time: access can end.
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        $type = MimeTypes::getDefault()->getMimeTypes(strtolower(pathinfo($path, PATHINFO_EXTENSION)))[0]
            ?? (string) $response->getFile()->getMimeType();
        $response->headers->set('Content-Type', $type);
        if (preg_match(self::ACTIVE, $type)) {
            $response->headers->set('Content-Security-Policy', "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:");
        }
        $response->isNotModified($request);

        return $response;
    }
}
