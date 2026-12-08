<?php

namespace App\Tickets;

use App\Models\CustomField;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * The columns of the ticket list. The checkbox and subject are always shown;
 * admins pick the others (built-in ones and custom fields) and the order of
 * all of them for everyone in the administration. Custom field columns are
 * "field:<id>".
 */
class TicketColumns
{
    /** Built-in columns in display order => shown when nothing was chosen. */
    public const BUILT_IN = [
        'number' => true,
        'customer' => true,
        'queue' => true,
        'status' => true,
        'priority' => false,
        'owner' => true,
        'age' => true,
        'created' => false,
        'activity' => true,
        'source' => false,
        'sla' => false,
        'type' => false,
        'organization' => false,
        'customer_email' => false,
    ];

    public const MAX_FIELDS = 10;

    public const SETTING = 'ticket_columns';

    public function __construct(private readonly Settings $settings) {}

    /**
     * Active custom fields; with a user, only global ones and those of queues they can see.
     *
     * @return Collection<int, CustomField>
     */
    public function fields(?User $user = null): Collection
    {
        return CustomField::query()->with('queue')->where('active', true)
            ->when($user, fn ($q) => $q->where(fn ($q) => $q->whereNull('queue_id')->orWhereIn('queue_id', $user->accessibleQueueIds())))
            ->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Every column that can be shown (to the given user, or at all): key => label.
     * The subject is one of them; it is always shown, but admins choose its place.
     *
     * @return array<string, string>
     */
    public function available(?User $user = null): array
    {
        $columns = ['subject' => __('tickets.subject')];

        foreach (array_keys(self::BUILT_IN) as $key) {
            $columns[$key] = __('tickets.columns.'.$key);
        }

        foreach ($this->fields($user) as $field) {
            $columns['field:'.$field->id] = $field->label;
        }

        return $columns;
    }

    /**
     * The default columns: the number, the subject, then the built-in columns marked as shown.
     *
     * @return list<string>
     */
    public static function defaults(): array
    {
        return ['number', 'subject', ...array_keys(array_diff_key(array_filter(self::BUILT_IN), ['number' => true]))];
    }

    /**
     * The columns the admins chose (or the defaults) in their order, always including the subject.
     * Deleted fields are skipped; with a user, so are fields of queues they cannot see.
     *
     * @return list<string>
     */
    public function selected(?User $user = null): array
    {
        return self::arrange((array) ($this->settings->get(self::SETTING) ?? self::defaults()), $this->available($user));
    }

    /**
     * Known columns in the given order, without repeats, with the subject added
     * after the number (or first) when it is missing.
     *
     * @param  array<int, mixed>  $columns
     * @param  array<string, string>  $available
     * @return list<string>
     */
    public static function arrange(array $columns, array $available): array
    {
        $columns = array_values(array_unique(array_filter($columns, fn ($c) => is_string($c) && isset($available[$c]))));

        if (! in_array('subject', $columns, true)) {
            $at = array_search('number', $columns, true);
            array_splice($columns, $at === false ? 0 : $at + 1, 0, ['subject']);
        }

        return $columns;
    }

    /**
     * Saves the columns, in this order, for everyone; null goes back to the defaults.
     *
     * @param  list<string>|null  $columns
     */
    public function save(?array $columns): void
    {
        $this->settings->set(self::SETTING, $columns);
    }

    /**
     * The ids of the custom fields among the given columns.
     *
     * @param  list<string>  $columns
     * @return list<int>
     */
    public static function fieldIds(array $columns): array
    {
        return array_values(array_map(
            fn ($c) => (int) substr($c, 6),
            array_filter($columns, fn ($c) => str_starts_with($c, 'field:')),
        ));
    }

    /**
     * Ticket age as a short text: "45 min", "5 h", "3 d", "7 w".
     */
    public static function age(?\DateTimeInterface $since): string
    {
        if (! $since) {
            return '—';
        }

        $minutes = max(0, (int) floor((now()->getTimestamp() - $since->getTimestamp()) / 60));

        return match (true) {
            $minutes < 60 => __('tickets.age.minutes', ['n' => $minutes]),
            $minutes < 60 * 48 => __('tickets.age.hours', ['n' => intdiv($minutes, 60)]),
            $minutes < 60 * 24 * 28 => __('tickets.age.days', ['n' => intdiv($minutes, 60 * 24)]),
            default => __('tickets.age.weeks', ['n' => intdiv($minutes, 60 * 24 * 7)]),
        };
    }

    /**
     * How a custom field value is shown in the list.
     */
    public static function fieldValue(CustomField $field, ?string $value): string
    {
        if ($value === null || $value === '') {
            return $field->type === 'checkbox' ? '—' : '';
        }

        return match ($field->type) {
            'checkbox' => $value ? '✓' : '—',
            'date' => rescue(fn () => \Illuminate\Support\Carbon::parse($value)->isoFormat('L'), $value, false),
            default => str_replace(["\r", "\n"], ' ', $value),
        };
    }
}
