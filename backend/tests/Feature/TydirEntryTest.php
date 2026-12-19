<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TYDAL through TYDIR (TYDIR's docs/products.md): the entry token signs
 * people in, TYDIR's events keep the copies current, and an install's
 * people move with tydir:export.
 */
class TydirEntryTest extends TestCase
{
    use RefreshDatabase;

    private const TYDIR = 'https://account.example.org';

    private string $secret;

    private string $kid = 'testkey';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $public = sodium_crypto_sign_publickey($pair);
        config(['tydir.url' => self::TYDIR, 'tydir.internal_url' => '', 'tydir.frontend_url' => 'https://tydal.example.org']);
        Http::fake([self::TYDIR.'/.well-known/jwks.json' => Http::response(['keys' => [[
            'kty' => 'OKP', 'crv' => 'Ed25519', 'kid' => $this->kid, 'x' => self::b64($public), 'alg' => 'EdDSA',
        ]]])]);
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function token(array $claims = []): string
    {
        $now = time();
        $claims += [
            'iss' => self::TYDIR, 'aud' => 'tydal', 'iat' => $now, 'nbf' => $now, 'exp' => $now + 60,
            'jti' => (string) Str::uuid(), 'sub' => '01900000-0000-7000-8000-000000000001',
            'name' => 'Bea Beta', 'email' => 'bea@example.org', 'role' => 'owner',
            'org' => ['id' => '01900000-0000-7000-8000-0000000000aa', 'slug' => 'bea-studio', 'name' => 'Bea Studio'],
            'product' => ['state' => 'active', 'plan' => 'beta', 'limits' => []],
        ];
        $input = self::b64(json_encode(['alg' => 'EdDSA', 'typ' => 'JWT', 'kid' => $this->kid])).'.'.self::b64(json_encode($claims));

        return $input.'.'.self::b64(sodium_crypto_sign_detached($input, $this->secret));
    }

    private function enter(string $token)
    {
        return $this->post('/enter', ['token' => $token]);
    }

    /** The one-time code from the redirect to TYDAL's screens. */
    private function code($response): string
    {
        $response->assertStatus(303);
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertStringStartsWith('https://tydal.example.org/enter?code=', $response->headers->get('Location'));

        return $q['code'];
    }

    private function event(array $event, ?int $t = null, ?string $kid = null): TestResponse
    {
        $event += ['id' => (string) Str::uuid(), 'occurred_at' => now()->toIso8601String(), 'organization' => null, 'person' => null, 'data' => []];
        $body = json_encode($event);
        $t ??= time();
        $sig = self::b64(sodium_crypto_sign_detached("{$t}.{$body}", $this->secret));

        return $this->call('POST', '/api/v1/tydir/events', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_TYDIR_SIGNATURE' => "t={$t},kid=".($kid ?? $this->kid).",sig={$sig}",
        ], $body);
    }

    // ------------------------------------------------------------- entering

    public function test_entering_makes_the_copies_and_signs_in(): void
    {
        $code = $this->code($this->enter($this->token()));

        $bea = User::findOrFail('01900000-0000-7000-8000-000000000001');
        $org = Organization::findOrFail('01900000-0000-7000-8000-0000000000aa');
        $this->assertSame('bea-studio', $org->slug);
        $this->assertSame('owner', $org->users()->where('users.id', $bea->id)->first()->pivot->role);
        $this->assertSame(1, Workspace::where('organization_id', $org->id)->where('is_default', true)->count(), 'Its default workspace, as any organization');

        $data = $this->postJson('/api/v1/auth/enter', ['code' => $code])->assertOk()->json('data');
        $this->withToken($data['token'])->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.user.email', 'bea@example.org')
            ->assertJsonPath('data.user.current_organization_id', $org->id);

        // The code works once.
        $this->postJson('/api/v1/auth/enter', ['code' => $code])->assertStatus(410);
    }

    public function test_a_token_works_once_and_only_when_right(): void
    {
        $token = $this->token();
        $this->code($this->enter($token));
        $this->enter($token)->assertForbidden();

        $this->enter($this->token(['aud' => 'tykerf']))->assertForbidden();
        $this->enter($this->token(['iss' => 'https://elsewhere.example']))->assertForbidden();
        $this->enter($this->token(['exp' => time() - 1]))->assertForbidden();
        [$h, $p] = explode('.', $this->token());
        $forged = $h.'.'.self::b64(json_encode(['role' => 'owner'] + json_decode(base64_decode(strtr($p, '-_', '+/')), true) + ['sub' => 'x'])).'.'.self::b64(str_repeat('x', 64));
        $this->enter($forged)->assertForbidden();
    }

    public function test_roles_follow_tydir_and_a_client_reads(): void
    {
        $this->code($this->enter($this->token(['role' => 'client'])));
        $org = Organization::findOrFail('01900000-0000-7000-8000-0000000000aa');
        $this->assertSame('viewer', $org->users()->first()->pivot->role, 'TYDAL has no client role: a client reads');

        $this->code($this->enter($this->token(['role' => 'admin'])));
        $this->assertSame('admin', $org->users()->first()->pivot->role);
    }

    public function test_an_install_that_has_not_moved_yet_is_told_not_guessed(): void
    {
        User::factory()->create(['email' => 'bea@example.org']); // same email, another id

        $this->enter($this->token())->assertStatus(409)->assertSee('tydir:export');
        $this->assertNull(User::find('01900000-0000-7000-8000-000000000001'));
    }

    public function test_off_without_tydir(): void
    {
        config(['tydir.url' => '']);

        $this->post('/enter', ['token' => $this->token()])->assertNotFound();
        $this->postJson('/api/v1/tydir/events', [])->assertNotFound();
    }

    // ------------------------------------------------------------- events

    public function test_events_keep_the_copies_current(): void
    {
        $this->code($this->enter($this->token()));
        $org = ['id' => '01900000-0000-7000-8000-0000000000aa', 'slug' => 'bea-studio', 'name' => 'Bea Studio'];
        $eddie = ['id' => '01900000-0000-7000-8000-000000000002', 'name' => 'Eddie', 'email' => 'eddie@example.org'];

        $this->event(['type' => 'member.added', 'organization' => $org, 'person' => $eddie, 'data' => ['role' => 'editor']])->assertOk();
        $this->assertSame('editor', Organization::find($org['id'])->users()->where('users.id', $eddie['id'])->first()->pivot->role);

        $this->event(['type' => 'member.role_changed', 'organization' => $org, 'person' => $eddie, 'data' => ['role' => 'admin', 'previous_role' => 'editor']])->assertOk();
        $this->assertSame('admin', Organization::find($org['id'])->users()->where('users.id', $eddie['id'])->first()->pivot->role);

        $this->event(['type' => 'organization.updated', 'organization' => ['name' => 'Bea Studio Ltd'] + $org])->assertOk();
        $this->assertSame('Bea Studio Ltd', Organization::find($org['id'])->name);

        $this->event(['type' => 'member.removed', 'organization' => $org, 'person' => $eddie])->assertOk();
        $this->assertFalse(Organization::find($org['id'])->users()->where('users.id', $eddie['id'])->exists());

        $this->event(['type' => 'product.off', 'organization' => $org])->assertOk();
        $this->assertFalse((bool) Organization::find($org['id'])->is_active);
        $this->event(['type' => 'product.on', 'organization' => $org])->assertOk();
        $this->assertTrue((bool) Organization::find($org['id'])->is_active);
    }

    public function test_signing_out_everywhere_ends_tydal_sessions(): void
    {
        $data = $this->postJson('/api/v1/auth/enter', ['code' => $this->code($this->enter($this->token()))])->json('data');
        $bea = ['id' => '01900000-0000-7000-8000-000000000001', 'name' => 'Bea Beta', 'email' => 'bea@example.org'];

        $this->event(['type' => 'person.signed_out', 'person' => $bea])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($data['token'])->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_only_signed_fresh_events_count_once(): void
    {
        $this->code($this->enter($this->token()));
        $org = ['id' => '01900000-0000-7000-8000-0000000000aa', 'slug' => 'bea-studio', 'name' => 'Renamed'];

        $this->event(['type' => 'organization.updated', 'organization' => $org], kid: 'unknown')->assertUnauthorized();
        $this->event(['type' => 'organization.updated', 'organization' => $org], t: time() - 3600)->assertUnauthorized();
        $this->assertSame('Bea Studio', Organization::find($org['id'])->name);

        $id = (string) Str::uuid();
        $this->event(['id' => $id, 'type' => 'organization.updated', 'organization' => $org])->assertOk();
        $this->event(['id' => $id, 'type' => 'organization.updated', 'organization' => ['name' => 'Again'] + $org])
            ->assertOk()->assertJsonPath('message', 'Already handled');
        $this->assertSame('Renamed', Organization::find($org['id'])->name);
    }

    // ------------------------------------------------------------- moving

    public function test_the_export_keeps_ids_and_password_hashes(): void
    {
        $user = User::factory()->create(['password' => bcrypt('their-pass')]);
        $org = Organization::factory()->create();
        $org->users()->attach($user->id, ['role' => 'owner']);
        $file = sys_get_temp_dir().'/tydal-export-'.Str::random(8).'.json';

        $this->artisan('tydir:export', ['file' => $file])->assertSuccessful();

        $data = json_decode(file_get_contents($file), true);
        $this->assertSame('tydal-people/1', $data['format']);
        $this->assertSame($user->id, $data['users'][0]['id']);
        $this->assertTrue(password_verify('their-pass', $data['users'][0]['password']));
        $this->assertSame(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'owner'], $data['memberships'][0]);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4), 'Readable by its owner only');
        unlink($file);
    }
}
