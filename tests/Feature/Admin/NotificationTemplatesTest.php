<?php

namespace Tests\Feature\Admin;

use App\Events\Rules\EventRuleEngine;
use App\Mail\RuleMail;
use App\Models\EventRule;
use App\Models\NotificationTemplate;
use App\Models\Role;
use App\Models\User;
use App\Notifications\NewTicketAlert;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;

class NotificationTemplatesTest extends AdminTestCase
{
    private function template(): NotificationTemplate
    {
        $this->asAdmin()->post(route('admin.templates.store'), [
            'name' => 'Confirmation',
            'subject' => '[#{{ticket.number}}] We got your message',
            'body' => "Hello {{customer.name}},\nyour ticket \"{{ticket.subject}}\" is in {{queue.name}} ({{ticket.priority_name}}).\n{{agent.name}}",
        ])->assertSessionHasNoErrors();

        return NotificationTemplate::where('name', 'Confirmation')->firstOrFail();
    }

    public function test_admins_write_templates_with_placeholders(): void
    {
        $this->asAdmin()->get(route('admin.templates.create'))->assertOk()
            ->assertSee('data-insert="&#123;&#123;ticket.number&#125;&#125;" data-insert-target="f-body f-subject"', false)
            ->assertSee('Owner name (empty if unassigned)');

        $template = $this->template();
        $this->ticket(['subject' => 'Printer on fire']);

        // The edit page previews it with the newest ticket, as a rule would send it (no agent).
        $this->asAdmin()->get(route('admin.templates.edit', $template))->assertOk()
            ->assertSee('Printer on fire')
            ->assertSee('is in General (3 – Normal).')
            ->assertSee("(3 – Normal).\n</pre>", false); // {{agent.name}} is empty in rule mails

        // Typos are refused instead of reaching the customer as written.
        $this->asAdmin()->put(route('admin.templates.update', $template), ['name' => 'Confirmation', 'subject' => 'x', 'body' => 'Hi {{customer.nmae}}'])
            ->assertSessionHasErrors('body');
        $this->asAdmin()->post(route('admin.templates.store'), ['name' => 'Confirmation', 'subject' => 'x', 'body' => 'y'])
            ->assertSessionHasErrors('name');

        $this->asAdmin()->get(route('admin.templates.index'))->assertOk()->assertSee('Confirmation')->assertSee(__('admin.templates.unused'));
    }

    public function test_rules_send_the_template_and_it_cannot_be_deleted_while_used(): void
    {
        Mail::fake();
        $template = $this->template();

        $this->asAdmin()->get(route('admin.event-rules.create'))->assertOk()->assertSee('<option value="'.$template->id.'" >Confirmation</option>', false);

        // A template replaces subject and text; an unknown template is refused.
        $this->asAdmin()->post(route('admin.event-rules.store'), [
            'name' => 'Confirm', 'trigger' => 'ticket_created', 'active' => '1', 'position' => '0',
            'actions' => [['type' => 'send_mail', 'to' => '{{customer.email}}', 'template_id' => '99999']],
        ])->assertSessionHasErrors('actions.0.type');
        $this->asAdmin()->post(route('admin.event-rules.store'), [
            'name' => 'Confirm', 'trigger' => 'ticket_created', 'active' => '1', 'position' => '0',
            'actions' => [['type' => 'send_mail', 'to' => '{{customer.email}}', 'template_id' => (string) $template->id, 'subject' => 'ignored']],
        ])->assertSessionHasNoErrors();
        $rule = EventRule::with('actions')->firstOrFail();
        $this->assertSame(['to' => '{{customer.email}}', 'template_id' => $template->id], $rule->actions[0]->config);

        // The template is read when sending, so later edits apply.
        $template->update(['subject' => 'Ticket {{ticket.number}} received']);
        $ticket = $this->ticket(['subject' => 'Printer on fire']);
        app(EventRuleEngine::class)->run('ticket_created', $ticket);

        Mail::assertQueued(RuleMail::class, fn (RuleMail $mail) => $mail->hasTo('carl@customer.example')
            && $mail->mailSubject === "Ticket {$ticket->number} received"
            && str_contains($mail->body, 'your ticket "Printer on fire" is in General')
            && ! str_contains($mail->body, '{{'));

        $this->asAdmin()->get(route('admin.templates.index'))->assertSee('Confirm');
        $this->asAdmin()->delete(route('admin.templates.destroy', $template))->assertSessionHasErrors('template');
        $this->assertModelExists($template);

        $rule->delete();
        $this->asAdmin()->delete(route('admin.templates.destroy', $template))->assertSessionHasNoErrors();
        $this->assertModelMissing($template);
    }

    public function test_queue_alerts_use_the_chosen_template(): void
    {
        $template = $this->template();
        $ticket = $this->ticket(['subject' => 'Printer on fire']);

        // Without a template: the built-in alert, now linking to the ticket.
        $builtIn = (new NewTicketAlert($ticket))->toMail($this->operator);
        $this->assertInstanceOf(MailMessage::class, $builtIn);
        $this->assertSame(route('tickets.show', $ticket), $builtIn->actionUrl);

        $this->asAdmin()->get(route('admin.queues.edit', $this->general))->assertOk()
            ->assertSee('<option value="'.$template->id.'"', false);
        $this->asAdmin()->put(route('admin.queues.update', $this->general), [
            'name' => 'General', 'position' => '0', 'alert_on_new' => '1', 'alert_template_id' => '99999',
        ])->assertSessionHasErrors('alert_template_id');
        $this->asAdmin()->put(route('admin.queues.update', $this->general), [
            'name' => 'General', 'position' => '0', 'alert_on_new' => '1', 'alert_template_id' => (string) $template->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($template->id, $this->general->fresh()->alert_template_id);

        $mail = (new NewTicketAlert($ticket->fresh()))->toMail($this->operator);
        $this->assertInstanceOf(RuleMail::class, $mail);
        $this->assertTrue($mail->hasTo($this->operator->email));
        $this->assertSame("[#{$ticket->number}] We got your message", $mail->mailSubject);
        $this->assertStringContainsString('your ticket "Printer on fire" is in General', $mail->body);
        $this->assertSame('auto-generated', $mail->headers()->text['Auto-Submitted']);

        // Sent through the normal notification channel.
        config(['mail.default' => 'array']);
        $this->operator->notify(new NewTicketAlert($ticket->fresh()));
        $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame($this->operator->email, $sent->getTo()[0]->getAddress());
        $this->assertSame("[#{$ticket->number}] We got your message", $sent->getSubject());
        $this->assertStringContainsString('Printer on fire', $sent->getTextBody());

        // In use by a queue: listed, and cannot be deleted.
        $this->asAdmin()->get(route('admin.templates.index'))->assertSee(__('admin.templates.alert_of').': General');
        $this->asAdmin()->delete(route('admin.templates.destroy', $template))
            ->assertSessionHasErrors(['template' => __('admin.templates.in_use', ['list' => __('admin.templates.usage_queue', ['name' => 'General'])])]);
        $this->assertModelExists($template);
    }

    public function test_default_templates_are_ready_to_use(): void
    {
        $defaults = NotificationTemplate::whereIn('name', ['Customer: request received', 'Staff: new ticket alert', 'Staff: customer replied', 'Web form: confirm your request', 'Portal: link below answers', 'Portal: create your login'])->get()->keyBy('name');
        $this->assertCount(6, $defaults);

        foreach ($defaults as $template) {
            $this->assertSame([], \App\Support\Placeholders::unknown($template->subject.' '.$template->body), $template->name);
        }
        $this->assertTrue(\App\Support\Placeholders::uses($defaults['Web form: confirm your request']->body, 'request.link'));
        $this->assertTrue(\App\Support\Placeholders::uses($defaults['Portal: link below answers']->body, 'portal.link'));
        $this->assertTrue(\App\Support\Placeholders::uses($defaults['Portal: create your login']->body, 'login.link'));

        // Usable as they are: e.g. as a system mail in the settings.
        $this->asAdmin()->get(route('admin.templates.edit', $defaults['Staff: new ticket alert']))->assertOk();
    }

    public function test_templates_need_their_permission(): void
    {
        $this->actingAs($this->operator)->get(route('admin.templates.index'))->assertForbidden();

        $writers = Role::create(['name' => 'Writers', 'kind' => 'staff', 'permissions' => ['template:write']]);
        $writer = User::factory()->operator()->create(['mfa_enabled' => false, 'role_id' => $writers->id]);
        $this->actingAs($writer)->get(route('admin.templates.index'))->assertOk();
        $this->actingAs($writer)->get(route('admin.event-rules.index'))->assertForbidden();
    }
}
