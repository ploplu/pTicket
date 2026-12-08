<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ready-made notification templates, one per use. They are not switched on
 * anywhere: admins pick them for a queue, an event rule or a system mail.
 * Templates whose name already exists are left alone.
 */
return new class extends Migration
{
    private const TEMPLATES = [
        'Customer: request received' => [
            'Ticket {{ticket.number}}: we received your request',
            <<<'TXT'
            Hello {{customer.name}},

            thank you for contacting {{app.name}}. We received your request and registered it as ticket {{ticket.number}}.

            Subject: {{ticket.subject}}

            We will get back to you as soon as possible. To add something, simply reply to this email and keep the ticket number in the subject.

            Kind regards
            {{app.name}}
            TXT,
        ],
        'Staff: new ticket alert' => [
            '[{{queue.name}}] New ticket {{ticket.number}}: {{ticket.subject}}',
            <<<'TXT'
            A new ticket arrived in {{queue.name}}.

            Number:   {{ticket.number}}
            Subject:  {{ticket.subject}}
            From:     {{customer.name}} <{{customer.email}}>
            Type:     {{ticket.type}}
            Priority: {{ticket.priority_name}}
            Received: {{ticket.created}}

            {{article.text}}

            Open the ticket: {{ticket.url}}
            TXT,
        ],
        'Staff: customer replied' => [
            'Reply on {{ticket.number}}: {{ticket.subject}}',
            <<<'TXT'
            {{customer.name}} <{{customer.email}}> answered ticket {{ticket.number}} ({{queue.name}}).

            Owner:  {{owner.name}}
            Status: {{ticket.status}}

            {{article.text}}

            Open the ticket: {{ticket.url}}
            TXT,
        ],
        'Web form: confirm your request' => [
            'Please confirm your request: {{request.topic}}',
            <<<'TXT'
            Hello {{request.name}},

            we received your request about "{{request.topic}}". Please confirm it by opening this link:

            {{request.link}}

            The link works for {{request.hours}} hours. Your message:

            {{request.text}}

            If you did not send this request, simply ignore this email. Nothing will happen.

            {{app.name}}
            TXT,
        ],
        'Portal: link below answers' => [
            '(not used: only the text is added below answers)',
            'View and answer this request online: {{portal.link}}',
        ],
        'Portal: create your login' => [
            'Create your {{app.name}} login',
            <<<'TXT'
            Hello {{customer.name}},

            use this link to choose a password for your support account:

            {{login.link}}

            The link expires in {{login.minutes}} minutes. If you did not ask for this, you can ignore this email.

            {{app.name}}
            TXT,
        ],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::TEMPLATES as $name => [$subject, $body]) {
            if (DB::table('notification_templates')->where('name', $name)->doesntExist()) {
                DB::table('notification_templates')->insert(['name' => $name, 'subject' => $subject, 'body' => $body, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        // Leave them: admins may have changed or started using them.
    }
};
