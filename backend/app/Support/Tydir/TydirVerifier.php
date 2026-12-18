<?php

namespace App\Support\Tydir;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Checks what TYDIR sends (TYDIR's docs/products.md):
 *
 * - the entry token: an EdDSA JWT, issued by TYDIR_URL for `tydal`, within
 *   its 60 seconds, used once (its `jti` is kept until it expires);
 * - an event's signature: `Tydir-Signature: t=…,kid=…,sig=…` over
 *   "<t>.<body>", not older than 5 minutes.
 *
 * Every failure throws, with a reason for the log; callers answer with a
 * plain refusal.
 */
class TydirVerifier
{
    public function __construct(private TydirKeys $keys) {}

    /** @return array<string, mixed> the token's claims */
    public function entryToken(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Not a JWT.');
        }
        [$h, $p, $s] = $parts;
        $header = json_decode(self::b64($h), true);
        $claims = json_decode(self::b64($p), true);
        if (! is_array($header) || ! is_array($claims) || ($header['alg'] ?? null) !== 'EdDSA' || ! isset($header['kid'])) {
            throw new RuntimeException('Not an EdDSA token.');
        }
        $this->checkSignature((string) $header['kid'], "{$h}.{$p}", self::b64($s));

        $now = time();
        if (($claims['iss'] ?? null) !== config('tydir.url')) {
            throw new RuntimeException('Issued by someone else.');
        }
        if (($claims['aud'] ?? null) !== config('tydir.product')) {
            throw new RuntimeException('Meant for another product.');
        }
        if (($claims['nbf'] ?? PHP_INT_MAX) > $now + 5 || ($claims['exp'] ?? 0) <= $now) {
            throw new RuntimeException('Expired or not valid yet.');
        }
        foreach (['sub', 'jti', 'email', 'name', 'role'] as $claim) {
            if (! is_string($claims[$claim] ?? null) || $claims[$claim] === '') {
                throw new RuntimeException("No {$claim}.");
            }
        }
        if (! is_array($claims['org'] ?? null) || ! isset($claims['org']['id'], $claims['org']['slug'], $claims['org']['name'])) {
            throw new RuntimeException('No organization.');
        }
        // Once: the jti is kept until the token would have expired anyway.
        if (! Cache::add('tydir:jti:'.$claims['jti'], true, max(1, $claims['exp'] - $now + 5))) {
            throw new RuntimeException('Already used.');
        }

        return $claims;
    }

    /** Check an event's signature header against its raw body. */
    public function event(?string $signatureHeader, string $body): void
    {
        parse_str(str_replace(',', '&', (string) $signatureHeader), $sig);
        if (! isset($sig['t'], $sig['kid'], $sig['sig']) || ! ctype_digit((string) $sig['t'])) {
            throw new RuntimeException('No signature.');
        }
        if (abs(time() - (int) $sig['t']) > (int) config('tydir.event_max_age', 300)) {
            throw new RuntimeException('Too old.');
        }
        $this->checkSignature((string) $sig['kid'], $sig['t'].'.'.$body, self::b64((string) $sig['sig']));
    }

    private function checkSignature(string $kid, string $message, string $signature): void
    {
        $key = $this->keys->find($kid);
        if ($key === null) {
            throw new RuntimeException('Unknown key.');
        }
        if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($signature, $message, $key)) {
            throw new RuntimeException('Bad signature.');
        }
    }

    private static function b64(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), false);
    }
}
