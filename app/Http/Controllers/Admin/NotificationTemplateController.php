<?php

namespace App\Http\Controllers\Admin;

use App\Models\NotificationTemplate;
use App\Models\Ticket;
use App\Support\MailTemplates;
use App\Support\Placeholders;
use App\Tickets\WebForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Notification templates: subject + text with placeholders, used by the
 * "Send a mail" action of event rules, queue alerts and automatic answers,
 * and system mails (MailTemplates). A template in use cannot be deleted.
 */
class NotificationTemplateController extends AdminController
{
    public function index(MailTemplates $mailTemplates): View
    {
        return view('admin.templates.index', [
            'templates' => NotificationTemplate::orderBy('name')->get(),
            'usage' => NotificationTemplate::usage(),
            'queueUsage' => NotificationTemplate::queueUsage(),
            'slotIds' => $mailTemplates->ids(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new NotificationTemplate);
    }

    public function store(Request $request): RedirectResponse
    {
        $template = NotificationTemplate::create($this->validated($request, null));
        $this->audit('notification_template.created', $template, ['name' => $template->name]);

        return $this->done('admin.templates.edit', __('admin.saved'), $template);
    }

    public function edit(NotificationTemplate $template, Placeholders $placeholders): View
    {
        // System mail links are filled in with examples.
        $usesLinks = collect(MailTemplates::SLOTS)->contains(fn ($link) => Placeholders::uses($template->body, $link));
        $examples = $usesLinks ? [
            'request.name' => __('admin.templates.example.name'),
            'request.email' => 'alex@example.com',
            'request.topic' => (string) app(WebForm::class)->topics()->first()?->portalName(),
            'request.text' => __('admin.templates.example.text'),
            'request.link' => route('request.confirm', str_repeat('x', 48)),
            'request.hours' => (string) WebForm::CONFIRM_HOURS,
            'portal.link' => route('portal.magic', str_repeat('x', 48)),
            'login.link' => route('password.reset', ['token' => str_repeat('x', 48), 'email' => 'alex@example.com']),
            'login.minutes' => (string) config('auth.passwords.users.expire'),
        ] : [];

        // A web form confirmation goes out before there is a ticket.
        if (Placeholders::uses($template->body, 'request.link')) {
            return $this->form($template, [
                'ticket' => null,
                'subject' => $placeholders->render($template->subject, extra: $examples),
                'body' => $placeholders->render($template->body, extra: $examples),
            ]);
        }

        // Else with the newest ticket the admin can see, as a rule would send it (no agent).
        $ticket = Ticket::visibleTo(request()->user())->with(['queue', 'status', 'customer', 'owner'])->latest('id')->first();
        $article = $ticket?->articles()->oldest('id')->first();

        return $this->form($template, $ticket ? [
            'ticket' => $ticket,
            'subject' => $placeholders->render($template->subject, $ticket, $article, extra: $examples),
            'body' => $placeholders->render($template->body, $ticket, $article, extra: $examples),
        ] : null);
    }

    public function update(Request $request, NotificationTemplate $template): RedirectResponse
    {
        $template->update($this->validated($request, $template));
        $this->audit('notification_template.updated', $template, ['name' => $template->name]);

        return $this->done('admin.templates.edit', __('admin.saved'), $template);
    }

    public function destroy(NotificationTemplate $template): RedirectResponse
    {
        $users = $template->rules()->map(fn ($rule) => __('admin.templates.usage_rule', ['name' => $rule->name]))
            ->merge($template->alertQueues()->orderBy('name')->pluck('name')->map(fn ($name) => __('admin.templates.usage_queue', ['name' => $name])))
            ->merge($template->autoReplyQueues()->orderBy('name')->pluck('name')->map(fn ($name) => __('admin.templates.usage_auto_reply', ['name' => $name])))
            ->merge(array_map(fn ($slot) => __('admin.templates.slots.'.$slot), $template->slots()));
        if ($users->isNotEmpty()) {
            return back()->withErrors(['template' => __('admin.templates.in_use', ['list' => $users->join(', ')])]);
        }

        $template->delete();
        $this->audit('notification_template.deleted', $template, ['name' => $template->name]);

        return $this->done('admin.templates.index', __('admin.deleted'));
    }

    /**
     * @param  array{ticket: ?Ticket, subject: string, body: string}|null  $preview
     */
    private function form(NotificationTemplate $template, ?array $preview = null): View
    {
        return view('admin.templates.form', [
            'template' => $template,
            'preview' => $preview,
            'rules' => $template->exists ? $template->rules() : collect(),
            'queues' => $template->exists ? $template->alertQueues()->orderBy('name')->pluck('name') : collect(),
            'autoReplyQueues' => $template->exists ? $template->autoReplyQueues()->orderBy('name')->pluck('name') : collect(),
            'slots' => $template->slots(),
        ]);
    }

    /**
     * @return array{name: string, subject: string, body: string}
     */
    private function validated(Request $request, ?NotificationTemplate $template): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('notification_templates', 'name')->ignore($template)],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ], ['name.unique' => __('admin.templates.name_taken')]);

        // A typo like {{ticket.numbr}} would reach the recipient as written.
        $errors = [];
        foreach (['subject', 'body'] as $field) {
            if ($unknown = Placeholders::unknown($data[$field])) {
                $errors[$field] = __('admin.templates.unknown_placeholders', ['list' => collect($unknown)->map(fn ($p) => '{{'.$p.'}}')->join(', ')]);
            }
        }
        // A system mail is useless without its link.
        foreach ($template?->slots() ?? [] as $slot) {
            if (! isset($errors['body']) && ! Placeholders::uses($data['body'], MailTemplates::SLOTS[$slot])) {
                $errors['body'] = __('admin.templates.needs_link', ['use' => __('admin.templates.slots.'.$slot), 'placeholder' => '{{'.MailTemplates::SLOTS[$slot].'}}']);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['name' => trim($data['name']), 'subject' => trim($data['subject']), 'body' => $data['body']];
    }
}
