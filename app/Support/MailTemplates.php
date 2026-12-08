<?php

namespace App\Support;

use App\Models\NotificationTemplate;

/**
 * System mails that can use a notification template instead of their built-in,
 * translated text, chosen in the settings. Each carries a link the mail is
 * useless without, so a template only counts while it contains that link's
 * placeholder; otherwise the built-in text is sent.
 */
class MailTemplates
{
    /** Setting => the placeholder its template must contain. */
    public const SLOTS = [
        'webform_confirm_template' => 'request.link',
        'portal_link_template' => 'portal.link',
        'portal_login_template' => 'login.link',
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * The template chosen for a slot, if it still contains the required link.
     */
    public function get(string $slot): ?NotificationTemplate
    {
        $id = $this->settings->get($slot);
        $template = $id ? NotificationTemplate::find($id) : null;

        return $template && Placeholders::uses($template->body, self::SLOTS[$slot]) ? $template : null;
    }

    /**
     * Slot => chosen template id (null when the built-in text is used).
     *
     * @return array<string, ?int>
     */
    public function ids(): array
    {
        return array_map(fn (string $slot) => ($id = $this->settings->get($slot)) ? (int) $id : null, array_combine(array_keys(self::SLOTS), array_keys(self::SLOTS)));
    }

    /**
     * The slots a template is chosen for.
     *
     * @return list<string>
     */
    public function slotsOf(NotificationTemplate $template): array
    {
        return $template->exists ? array_keys(array_filter($this->ids(), fn (?int $id) => $id === $template->id)) : [];
    }
}
