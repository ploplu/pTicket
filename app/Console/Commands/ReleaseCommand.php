<?php

namespace App\Console\Commands;

use App\Release\ReleaseBuilder;
use Illuminate\Console\Command;
use Throwable;

class ReleaseCommand extends Command
{
    protected $signature = 'ticket:release
        {--from= : Build a small update package from this earlier version (only changed files)}
        {--keys : Create the signing key pair (once)}
        {--force : Overwrite the signing key, or rebuild a version whose files changed}';

    protected $description = 'Build a signed update package of this version (number in VERSION) for Administration → Updates';

    public function handle(ReleaseBuilder $builder): int
    {
        try {
            if ($this->option('keys')) {
                $keys = $builder->createKeys((bool) $this->option('force'));
                $this->info('Signing key created.');
                $this->line("  Private key: {$keys['private']} (keep it safe and never upload it; back it up)");
                $this->line("  Public key:  {$keys['public']} (part of every release)");
                $this->line('Copy the installation to the server once more so it gets release-key.pub; it then accepts packages signed with this key.');

                return self::SUCCESS;
            }

            $this->line('Building... (a full package with vendor takes a minute)');
            $result = $builder->build($this->option('from') ?: null, (bool) $this->option('force'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Version %s: %s', $result['version'], $result['path']));
        $this->line(sprintf('  %s, %d files%s, %.1f MB',
            $result['from'] ? "update from {$result['from']}" : 'full package',
            $result['files'],
            $result['deleted'] ? ", {$result['deleted']} deleted" : '',
            $result['size'] / 1048576));

        return self::SUCCESS;
    }
}
