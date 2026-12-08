<?php

namespace App\Console\Commands;

use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Console\Command;

class ApiKeyCommand extends Command
{
    protected $signature = 'ticket:api-key
        {action=list : list | create | revoke}
        {prefix? : Key prefix (for revoke)}
        {--user= : Email of the staff user the key acts as (create)}
        {--name= : Label, e.g. the integration using it (create)}
        {--scopes=tickets:read,tickets:write : Comma-separated scopes (create)}
        {--days= : Expire after this many days (create; default never)}';

    protected $description = 'Create, list or revoke REST API keys';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'create' => $this->create(),
            'revoke' => $this->revoke(),
            'list' => $this->list(),
            default => $this->reject('Unknown action. Use list, create or revoke.'),
        };
    }

    private function create(): int
    {
        $user = User::where('email', strtolower((string) $this->option('user')))->first();

        if (! $user || ! $user->isStaff() || ! $user->is_active) {
            return $this->reject('--user must be the email of an active admin or agent.');
        }

        $scopes = array_map('trim', explode(',', (string) $this->option('scopes')));

        if ($unknown = array_diff($scopes, ApiKey::SCOPES)) {
            return $this->reject('Unknown scope(s): '.implode(', ', $unknown).'. Valid: '.implode(', ', ApiKey::SCOPES));
        }

        $days = $this->option('days');
        [$key, $plain] = ApiKey::generate($user, $this->option('name') ?: 'API key', $scopes, $days ? now()->addDays((int) $days) : null);

        $this->components->info("API key \"{$key->name}\" created for {$user->email}.");
        $this->line("  <fg=yellow>{$plain}</>");
        $this->line('  Store it now: it cannot be shown again.');

        return self::SUCCESS;
    }

    private function revoke(): int
    {
        $key = ApiKey::where('key_prefix', (string) $this->argument('prefix'))->first();

        if (! $key) {
            return $this->reject('No key with that prefix.');
        }

        $key->forceFill(['revoked_at' => now()])->save();
        $this->components->info("Key {$key->key_prefix} revoked.");

        return self::SUCCESS;
    }

    private function list(): int
    {
        $this->table(
            ['Prefix', 'Name', 'User', 'Scopes', 'Last used', 'Expires', 'State'],
            ApiKey::with('user')->orderBy('id')->get()->map(fn (ApiKey $k) => [
                $k->key_prefix,
                $k->name,
                $k->user?->email,
                implode(', ', (array) $k->scopes),
                $k->last_used_at?->diffForHumans() ?? 'never',
                $k->expires_at?->toDateString() ?? 'never',
                $k->isActive() ? 'active' : ($k->revoked_at ? 'revoked' : 'inactive'),
            ]),
        );

        return self::SUCCESS;
    }

    private function reject(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
