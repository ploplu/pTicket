<?php

namespace Tests\Feature\Mail;

use App\Mail\Inbound\InboundProcessor;
use App\Mail\Inbound\MessageParser;
use App\Models\MailAccount;
use App\Models\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

abstract class InboundTestCase extends TestCase
{
    use InstalledApp;

    protected MailAccount $account;

    protected Queue $general;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->general = Queue::where('name', 'General')->firstOrFail();
        $this->account = MailAccount::create([
            'name' => 'Support',
            'email' => 'support@helpdesk.example',
            'active' => true,
            'imap_host' => 'imap.helpdesk.example',
            'default_queue_id' => $this->general->id,
        ]);
    }

    /**
     * @param  array<string, string>  $replace
     */
    protected function receive(string $fixture, array $replace = []): string
    {
        $raw = strtr(file_get_contents(base_path("tests/Fixtures/mail/{$fixture}")), $replace);

        return app(InboundProcessor::class)->process($this->account, app(MessageParser::class)->fromRaw($raw));
    }
}
