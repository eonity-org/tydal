<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Moving this install's people and organizations to TYDIR (TYDIR plan 3.7):
 * a file TYDIR's `php artisan tydal:import` reads, keeping every id (so
 * collections, workspaces and vaults keep pointing at the same people and
 * organizations) and every password hash (so nobody resets a password).
 *
 * The file holds password hashes: it is written readable by its owner only.
 * Move it to TYDIR's machine directly and delete it once imported.
 */
class TydirExport extends Command
{
    protected $signature = 'tydir:export {file : Where to write the export (JSON)}';

    protected $description = "Export people, organizations and memberships for TYDIR's tydal:import";

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if (file_exists($file)) {
            $this->error("{$file} exists already: choose another name.");

            return self::FAILURE;
        }

        $users = User::query()->orderBy('created_at')->get()->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'password' => $u->getAttributes()['password'],
            'email_verified_at' => $u->email_verified_at?->toIso8601String(),
            'is_superadmin' => (bool) $u->is_superadmin,
            'is_active' => (bool) $u->is_active,
            'last_organization_id' => $u->last_organization_id,
            'created_at' => $u->created_at?->toIso8601String(),
        ])->values();

        $organizations = Organization::query()->orderBy('created_at')->get()->map(fn (Organization $o) => [
            'id' => $o->id,
            'name' => $o->name,
            'slug' => $o->slug,
            'type' => $o->type instanceof \BackedEnum ? $o->type->value : $o->type,
            'description' => $o->description,
            'is_active' => (bool) $o->is_active,
            'created_at' => $o->created_at?->toIso8601String(),
        ])->values();

        $memberships = DB::table('organization_user')->get(['organization_id', 'user_id', 'role'])
            ->map(fn ($m) => (array) $m)->values();

        $json = json_encode([
            'format' => 'tydal-people/1',
            'exported_at' => now()->toIso8601String(),
            'source' => config('app.url'),
            'users' => $users,
            'organizations' => $organizations,
            'memberships' => $memberships,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $old = umask(0077);
        file_put_contents($file, $json);
        umask($old);
        chmod($file, 0600);

        $this->info("Exported {$users->count()} people, {$organizations->count()} organizations and {$memberships->count()} memberships to {$file}.");
        $this->warn('It holds password hashes: copy it straight to TYDIR, run `php artisan tydal:import` there, then delete it.');

        return self::SUCCESS;
    }
}
