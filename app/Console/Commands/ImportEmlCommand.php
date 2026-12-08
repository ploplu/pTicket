<?php

namespace App\Console\Commands;

use App\Mail\Inbound\InboundProcessor;
use App\Mail\Inbound\MessageParser;
use App\Models\MailAccount;
use Illuminate\Console\Command;
use Throwable;

class ImportEmlCommand extends Command
{
    protected $signature = 'ticket:import-eml {account : Mail account id the mail is treated as received by} {files* : .eml files}';

    protected $description = 'Process raw .eml files exactly like fetched mail (testing rules, migrating archives)';

    public function handle(MessageParser $parser, InboundProcessor $processor): int
    {
        $account = MailAccount::findOrFail($this->argument('account'));
        $failed = false;

        foreach ($this->argument('files') as $file) {
            if (! is_file($file) || ! is_readable($file)) {
                $this->components->error("Cannot read {$file}");
                $failed = true;

                continue;
            }

            try {
                $result = $processor->process($account, $parser->fromRaw(file_get_contents($file)));
                $this->components->twoColumnDetail(basename($file), $result);
            } catch (Throwable $e) {
                $this->components->twoColumnDetail(basename($file), '<fg=red>'.$e->getMessage().'</>');
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
