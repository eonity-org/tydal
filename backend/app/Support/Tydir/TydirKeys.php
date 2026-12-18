<?php

namespace App\Support\Tydir;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * TYDIR's public keys (Ed25519, from /.well-known/jwks.json), kept a few
 * minutes; fetched again when a token or an event names a key not seen yet
 * (TYDIR changing its key), at most once a minute.
 */
class TydirKeys
{
    /** The raw public key named $kid, or null. */
    public function find(string $kid): ?string
    {
        $keys = Cache::remember('tydir:jwks', (int) config('tydir.keys_seconds', 300), fn () => $this->fetch());
        if (! isset($keys[$kid]) && Cache::add('tydir:jwks:refetched', true, 60)) {
            $keys = $this->fetch();
            Cache::put('tydir:jwks', $keys, (int) config('tydir.keys_seconds', 300));
        }

        return $keys[$kid] ?? null;
    }

    /** @return array<string, string> kid => raw public key */
    private function fetch(): array
    {
        $url = config('tydir.internal_url') ?: config('tydir.url');
        if (! $url) {
            return [];
        }
        $keys = [];
        foreach ((array) Http::timeout(5)->acceptJson()->get("{$url}/.well-known/jwks.json")->json('keys') as $key) {
            if (($key['kty'] ?? null) === 'OKP' && ($key['crv'] ?? null) === 'Ed25519' && isset($key['kid'], $key['x'])) {
                $raw = base64_decode(strtr($key['x'], '-_', '+/'), true);
                if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                    $keys[$key['kid']] = $raw;
                }
            }
        }

        return $keys;
    }
}
