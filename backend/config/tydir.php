<?php

/*
| TYDIR, the Eonity account directory (TYDIR's docs/products.md). With
| TYDIR_URL set, people come into TYDAL through TYDIR: its entry token signs
| them in, and its events keep TYDAL's copies of people, organizations and
| roles current. Empty: TYDAL signs people in with its own passwords, as
| before.
*/
return [
    // TYDIR's address, e.g. https://account.eonity.org. Its public keys are at /.well-known/jwks.json.
    'url' => rtrim((string) env('TYDIR_URL', ''), '/'),

    // Where this server reaches TYDIR, when not at its public address (e.g.
    // http://tydir inside Docker). The tokens still name TYDIR_URL as issuer.
    'internal_url' => rtrim((string) env('TYDIR_INTERNAL_URL', ''), '/'),

    // TYDAL's credential for TYDIR's service API (inviting people, e.g.
    // exhibitions:create's curators): `php artisan tydir:service-client tydal` in TYDIR.
    'service_credential' => env('TYDIR_SERVICE_CREDENTIAL'),

    // This product's name in TYDIR's tokens (`aud`) and events.
    'product' => 'tydal',

    // TYDAL's screens: where the entry sends people once signed in.
    'frontend_url' => rtrim((string) env('TYDAL_FRONTEND_URL', 'http://localhost:3005'), '/'),

    // How long TYDIR's public keys are kept before fetching them again.
    'keys_seconds' => 300,

    // An event older than this (by its signed timestamp) is refused.
    'event_max_age' => 300,
];
