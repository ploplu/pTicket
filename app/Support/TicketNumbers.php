<?php

namespace App\Support;

use App\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Ticket numbers follow an admin-defined format such as "{year}{month}{day}-{number}":
 * date placeholders, one running {number} and literal characters. The counter
 * restarts with every new period the format contains (day, month or year), so
 * numbers stay unique. Outgoing subjects carry "[#<number>]" for threading.
 *
 * When the format changes every ticket is renumbered; the previous numbers stay
 * known as aliases so replies to older mails still find their ticket.
 */
class TicketNumbers
{
    public const FORMAT_SETTING = 'ticket_number_format';

    public const DIGITS_SETTING = 'ticket_number_digits';

    /** Placeholder => example, in the order they are offered in the administration. */
    public const TOKENS = [
        '{year}' => '2026',
        '{yy}' => '26',
        '{month}' => '10',
        '{day}' => '22',
        '{number}' => '0001',
    ];

    /** Characters allowed between placeholders. */
    public const LITERALS = 'A-Za-z0-9._\/-';

    public const MAX_LENGTH = 40;

    public function __construct(private readonly Settings $settings) {}

    public function format(): string
    {
        return (string) ($this->settings->get(self::FORMAT_SETTING) ?: self::defaultFormat());
    }

    public function digits(): int
    {
        return (int) ($this->settings->get(self::DIGITS_SETTING) ?: 4);
    }

    /**
     * The original "<prefix>20261022-0007" scheme.
     */
    public static function defaultFormat(): string
    {
        $prefix = preg_replace('/[^'.self::LITERALS.']/', '', (string) config('ticket.ticket_number_prefix'));

        return $prefix.'{year}{month}{day}-{number}';
    }

    /**
     * The problem with a format (a translation key), or null when it is usable.
     */
    public static function problem(string $format, int $digits): ?string
    {
        $rest = str_replace(array_keys(self::TOKENS), '', $format);

        return match (true) {
            substr_count($format, '{number}') !== 1 => 'admin.numbers.needs_number',
            ! preg_match('/^['.self::LITERALS.']*$/', $rest) => 'admin.numbers.bad_characters',
            mb_strlen(self::render($format, $digits, now(), 1)) > self::MAX_LENGTH => 'admin.numbers.too_long',
            default => null,
        };
    }

    /**
     * The counter period a date falls into: per day, month or year, or one counter forever.
     * Only periods the format fully shows count, so equal numbers can never repeat.
     */
    public static function period(string $format, CarbonInterface $date): string
    {
        $year = str_contains($format, '{year}') || str_contains($format, '{yy}');
        $month = $year && str_contains($format, '{month}');
        $day = $month && str_contains($format, '{day}');

        return match (true) {
            $day => $date->format('Ymd'),
            $month => $date->format('Ym'),
            $year => $date->format('Y'),
            default => '',
        };
    }

    public static function render(string $format, int $digits, CarbonInterface $date, int $sequence): string
    {
        return strtr($format, [
            '{year}' => $date->format('Y'),
            '{yy}' => $date->format('y'),
            '{month}' => $date->format('m'),
            '{day}' => $date->format('d'),
            '{number}' => str_pad((string) $sequence, $digits, '0', STR_PAD_LEFT),
        ]);
    }

    /**
     * Number, period and sequence for a new ticket, ready to merge into Ticket::create().
     *
     * @return array{number: string, number_period: string, number_seq: int}
     */
    public function assign(): array
    {
        $format = $this->format();
        $digits = $this->digits();
        $now = LocalTime::now();
        $period = self::period($format, $now);
        $sequence = (int) Ticket::where('number_period', $period)->max('number_seq');

        // Skip numbers that are taken anyway (tickets imported or created before counters were kept).
        do {
            $number = self::render($format, $digits, $now, ++$sequence);
        } while (Ticket::where('number', $number)->exists());

        return ['number' => $number, 'number_period' => $period, 'number_seq' => $sequence];
    }

    public function next(): string
    {
        return $this->assign()['number'];
    }

    /**
     * Saves a new format and gives every ticket a number in it, counting in creation order.
     *
     * @return int the number of tickets renumbered
     */
    public function change(string $format, int $digits): int
    {
        return DB::transaction(function () use ($format, $digits) {
            $this->settings->set(self::FORMAT_SETTING, $format);
            $this->settings->set(self::DIGITS_SETTING, $digits);

            $old = Ticket::query()->pluck('number', 'id');

            // Park every ticket on a temporary number first, so the unique index never trips.
            foreach ($old as $id => $number) {
                DB::table('tickets')->where('id', $id)->update(['number' => '~'.$id]);
            }

            $counters = [];
            $count = 0;

            foreach (Ticket::query()->orderBy('created_at')->orderBy('id')->get(['id', 'created_at']) as $ticket) {
                $date = LocalTime::of($ticket->created_at) ?? LocalTime::now();
                $period = self::period($format, $date);
                $sequence = $counters[$period] = ($counters[$period] ?? 0) + 1;
                $number = self::render($format, $digits, $date, $sequence);

                DB::table('tickets')->where('id', $ticket->id)->update([
                    'number' => $number, 'number_period' => $period, 'number_seq' => $sequence,
                ]);

                if ($old[$ticket->id] !== $number) {
                    DB::table('ticket_number_aliases')->insertOrIgnore([
                        'ticket_id' => $ticket->id, 'number' => $old[$ticket->id], 'created_at' => now(),
                    ]);
                }

                $count++;
            }

            return $count;
        });
    }

    public function tag(string $number): string
    {
        return "[#{$number}]";
    }

    /**
     * Ticket number found in a "[#...]" subject tag, if any (current or any earlier format).
     */
    public function fromSubject(string $subject): ?string
    {
        return preg_match('/\[#(['.self::LITERALS.']{1,'.self::MAX_LENGTH.'})\]/', $subject, $match) ? $match[1] : null;
    }
}
