<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Services\CurrentOrganizationService;
use App\Support\Tydir\TydirConflict;
use App\Support\Tydir\TydirDirectory;
use App\Support\Tydir\TydirVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * TYDAL's side of TYDIR, the Eonity account directory (TYDIR's
 * docs/products.md), when TYDIR_URL is set:
 *
 * - **POST /enter**: TYDIR's **Open TYDAL** posts its entry token here. The
 *   person and the organization are brought up to date (TydirDirectory),
 *   then TYDAL's screens get a one-time code (60 s) in their address and
 *   trade it for TYDAL's own session token (POST /api/v1/auth/enter): the
 *   screens may live on another host than this API.
 * - **POST /api/v1/tydir/events**: TYDIR's signed events keep the copies
 *   current.
 */
class TydirController extends Controller
{
    private const CODE_SECONDS = 60;

    public function __construct(
        private TydirVerifier $verify,
        private TydirDirectory $directory,
        private CurrentOrganizationService $current,
    ) {}

    /** TYDIR's entry token, posted by the person's browser. */
    public function enter(Request $request): RedirectResponse|Response
    {
        abort_unless(config('tydir.url'), 404);

        try {
            $claims = $this->verify->entryToken((string) $request->input('token'));
        } catch (RuntimeException $e) {
            Log::notice('TYDIR entry refused: '.$e->getMessage());

            return $this->page('This link to TYDAL has expired or was already used. Open TYDAL again from your Eonity account.', 403);
        }

        try {
            [$user, $organization] = DB::transaction(function () use ($claims) {
                $user = $this->directory->person(['id' => $claims['sub'], 'name' => $claims['name'], 'email' => $claims['email']]);
                if (! $user->is_active) {
                    throw new TydirConflict('This account is paused in this TYDAL. Ask its administrator.');
                }
                $organization = $this->directory->organization($claims['org'], $user);
                $this->directory->setRole($organization, $user, $claims['role']);

                return [$user, $organization];
            });
        } catch (TydirConflict $e) {
            return $this->page($e->getMessage(), 409);
        }

        if (! $organization->is_active && ! $user->is_superadmin) {
            return $this->page("{$organization->name} is paused in this TYDAL.", 403);
        }

        $code = Str::random(48);
        Cache::put('tydir:enter:'.hash('sha256', $code), ['user' => $user->id, 'organization' => $organization->id], self::CODE_SECONDS);

        return redirect()->away(config('tydir.frontend_url').'/enter?code='.$code, 303);
    }

    /** TYDAL's screens trade the one-time code for a session token, as /login gives. */
    public function exchange(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:100']]);
        $entry = Cache::pull('tydir:enter:'.hash('sha256', $request->string('code')->toString()));
        $user = $entry ? User::find($entry['user']) : null;
        if (! $user || ! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'This sign-in has expired. Open TYDAL again from your Eonity account.',
            ], 410);
        }

        $user->tokens()->where('name', 'auth-token')->delete();
        $token = $user->createToken('auth-token', ['*'], now()->addHour());
        $organization = Organization::find($entry['organization']);
        if ($organization) {
            $this->current->setCurrentOrganization($organization);
            $user->forceFill(['last_organization_id' => $organization->id])->save();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user->only(['id', 'name', 'email', 'is_superadmin', 'is_active']),
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ],
            'message' => 'Signed in through Eonity',
        ]);
    }

    /** TYDIR's signed events (TYDIR's docs/products.md, "Events"). */
    public function events(Request $request): JsonResponse
    {
        abort_unless(config('tydir.url'), 404);
        $body = $request->getContent();

        try {
            $this->verify->event($request->header('Tydir-Signature'), $body);
        } catch (RuntimeException $e) {
            Log::notice('TYDIR event refused: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Not a signed TYDIR event.'], 401);
        }

        $event = json_decode($body, true);
        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            return response()->json(['success' => false, 'message' => 'Not an event.'], 422);
        }
        // Each event once, even when TYDIR sends it again.
        if (! Cache::add('tydir:event:'.$event['id'], true, 3 * 86400)) {
            return response()->json(['success' => true, 'message' => 'Already handled']);
        }

        try {
            DB::transaction(fn () => $this->apply($event));
        } catch (TydirConflict $e) {
            Log::warning("TYDIR event {$event['type']} not applied: ".$e->getMessage());
        } catch (\Throwable $e) {
            Cache::forget('tydir:event:'.$event['id']); // TYDIR tries again

            throw $e;
        }

        return response()->json(['success' => true]);
    }

    // =========================================================================

    private function apply(array $event): void
    {
        $org = $event['organization'] ?? null;
        $person = $event['person'] ?? null;
        $data = $event['data'] ?? [];
        $organization = $org ? Organization::find($org['id']) : null;
        $user = $person ? User::withTrashed()->find($person['id']) : null;

        switch ($event['type']) {
            case 'member.added':
            case 'member.role_changed':
                // Made here only once the organization is (it arrives with its first entry).
                if ($organization) {
                    $user = $this->directory->person($person);
                    $this->directory->setRole($organization, $user, (string) ($data['role'] ?? 'viewer'));
                }
                break;

            case 'member.removed':
            case 'member.paused':
                // TYDAL has no paused memberships: they leave, and their role
                // comes back with their next entry once resumed.
                if ($organization && $user) {
                    $this->directory->removeMember($organization, $user);
                }
                break;

            case 'organization.updated':
                if ($organization) {
                    $this->directory->organization($org);
                }
                break;

            case 'organization.paused':
            case 'organization.deleted':
            case 'product.off':
            case 'product.paused':
                // Closed, data kept: deleting it is a platform administrator's
                // decision here. TYDAL has no read-only mode yet, so paused closes too.
                $organization?->forceFill(['is_active' => false])->save();
                $organization?->users()->get()->each(fn (User $u) => $this->directory->endSessions($u));
                break;

            case 'organization.resumed':
            case 'product.on':
            case 'product.resumed':
                $organization?->forceFill(['is_active' => true])->save();
                break;

            case 'person.updated':
                if ($user && ! $user->trashed()) {
                    $this->directory->person($person);
                }
                break;

            case 'person.signed_out':
                if ($user) {
                    $this->directory->endSessions($user);
                }
                break;

            case 'person.deactivated':
            case 'person.deleted':
                if ($user) {
                    $user->forceFill(['is_active' => false])->save();
                    $this->directory->endSessions($user);
                }
                break;

            case 'person.reactivated':
                $user?->forceFill(['is_active' => true])->save();
                break;
        }
    }

    /** A plain page for a refused entry (the browser came from TYDIR's button). */
    private function page(string $message, int $status): Response
    {
        $text = e($message);
        $back = e(config('tydir.url'));

        return response(<<<HTML
            <!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
            <title>TYDAL</title>
            <body style="font:16px/1.5 system-ui,sans-serif;max-width:32rem;margin:15vh auto;padding:0 1rem;color:#1f2937">
            <h1 style="font-size:1.25rem">TYDAL</h1><p>{$text}</p><p><a href="{$back}">Back to your Eonity account</a></p>
            HTML, $status)->header('Content-Type', 'text/html; charset=utf-8');
    }
}
