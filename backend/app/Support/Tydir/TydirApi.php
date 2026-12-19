<?php

namespace App\Support\Tydir;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TYDAL's calls to TYDIR's service API (TYDIR's docs/products.md, "The
 * service API"), with TYDAL's product credential (TYDIR_SERVICE_CREDENTIAL,
 * made in TYDIR with `php artisan tydir:service-client tydal`).
 */
class TydirApi
{
    /**
     * Invite someone to an organization on a member's behalf, by that
     * member's rights in TYDIR. They get TYDIR's email and make their
     * Eonity account from it.
     *
     * @return array{email: string, role: string} what TYDIR sent
     */
    public function invite(string $organizationId, string $email, string $role, string $invitedBy, ?string $note = null): array
    {
        $response = $this->client()->post("/api/v1/service/organizations/{$organizationId}/invitations", array_filter([
            'email' => $email,
            'role' => $role,
            'invited_by' => $invitedBy,
            'note' => $note,
        ]));

        if (! $response->successful()) {
            throw new RuntimeException('TYDIR did not send the invitation: '.($response->json('message') ?? "HTTP {$response->status()}"));
        }

        return ['email' => (string) $response->json('data.invitation.email'), 'role' => (string) $response->json('data.invitation.role')];
    }

    private function client(): PendingRequest
    {
        $base = config('tydir.internal_url') ?: config('tydir.url');
        $credential = config('tydir.service_credential');
        if (! $base || ! $credential) {
            throw new RuntimeException('TYDIR is not configured: set TYDIR_URL and TYDIR_SERVICE_CREDENTIAL (docs/architecture/TYDIR.md).');
        }

        return Http::baseUrl($base)->withToken($credential)->acceptJson()->timeout(10);
    }
}
