<?php

namespace App\Tickets;

use App\Models\CustomField;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Branding;
use App\Support\LocalTime;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exports the ticket list with the columns it shows: CSV (for spreadsheets),
 * plain text (an aligned table) or PDF (landscape A4).
 */
class TicketExport
{
    /** Format => most tickets per file (a PDF of thousands of pages helps nobody). */
    public const LIMITS = ['csv' => 5000, 'txt' => 5000, 'pdf' => 1000];

    private const MIME = [
        'csv' => 'text/csv; charset=UTF-8',
        'txt' => 'text/plain; charset=UTF-8',
        'pdf' => 'application/pdf',
    ];

    /** Widest a text-table cell may get before it is shortened. */
    private const TXT_WIDTH = 50;

    /** "Exported on … at … by …", for the file header and every PDF page. */
    private string $exported = '';

    public function __construct(private readonly Branding $branding) {}

    /**
     * @param  Collection<int, Ticket>  $tickets
     * @param  list<string>  $columns  chosen columns (see TicketColumns)
     * @param  array<string, string>  $labels  column key => label
     */
    public function download(string $format, Collection $tickets, array $columns, array $labels, bool $truncated, ?User $by = null): Response
    {
        [$head, $rows] = $this->table($tickets, $columns, $labels);
        $now = LocalTime::now();
        $this->exported = __($by ? 'tickets.export.exported_by' : 'tickets.export.exported', [
            'date' => $now->format('Y-m-d'), 'time' => $now->format('H:i'), 'tz' => $now->format('T'), 'name' => $by?->name,
        ]);
        $note = $truncated ? __('tickets.export.truncated', ['max' => self::LIMITS[$format]]) : null;

        $body = match ($format) {
            'csv' => $this->csv($head, $rows),
            'txt' => $this->txt($head, $rows, $note),
            'pdf' => $this->pdf($head, $rows, $note),
        };

        $name = 'tickets-'.LocalTime::now()->format('Ymd-Hi').'.'.$format;

        return new Response($body, 200, [
            'Content-Type' => self::MIME[$format],
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Header and rows as plain strings, in the list's column order.
     *
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    public function table(Collection $tickets, array $columns, array $labels): array
    {
        $fields = CustomField::whereIn('id', TicketColumns::fieldIds($columns))->get()->keyBy('id');

        $head = array_map(fn ($c) => $labels[$c] ?? $c, $columns);
        $rows = [];

        foreach ($tickets as $ticket) {
            $values = $ticket->fieldValues->pluck('value', 'custom_field_id');
            $rows[] = array_map(fn (string $column) => $this->value($ticket, $column, $fields, $values), $columns);
        }

        return [$head, $rows];
    }

    private function value(Ticket $ticket, string $column, Collection $fields, Collection $values): string
    {
        return match ($column) {
            'subject' => (string) $ticket->subject,
            'number' => (string) $ticket->number,
            'customer' => (string) $ticket->customer?->name,
            'customer_email' => (string) $ticket->customer?->email,
            'queue' => (string) ($ticket->queue?->name ?? '—'),
            'status' => (string) $ticket->status?->name,
            'priority' => __('tickets.priorities.'.$ticket->priority),
            'owner' => $ticket->owner?->name ?? __('tickets.unassigned'),
            'age' => TicketColumns::age($ticket->created_at),
            'created' => LocalTime::format($ticket->created_at),
            'activity' => LocalTime::format($ticket->last_activity_at),
            'source' => __('tickets.sources.'.$ticket->source),
            'type' => (string) $ticket->type?->name,
            'organization' => (string) $ticket->customer?->organization?->name,
            'sla' => ($clock = SlaClock::mostUrgent($ticket)) ? __('tickets.sla.metrics.'.$clock['metric']).': '.__('tickets.sla.states.'.$clock['state']).' ('.SlaClock::duration($clock['minutes']).')' : '',
            default => ($field = $fields[(int) substr($column, 6)] ?? null)
                ? TicketColumns::fieldValue($field, $values[$field->id] ?? null)
                : '',
        };
    }

    /**
     * Semicolon-separated with a BOM, which is what Excel expects in most European locales.
     */
    private function csv(array $head, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\u{FEFF}");

        foreach ([$head, ...$rows] as $row) {
            fputcsv($out, array_map($this->defuse(...), $row), ';', '"', '');
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * Spreadsheets run cells starting with = + - @ as formulas; a leading apostrophe keeps them text.
     */
    private function defuse(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return preg_match('/^[=+\-@\t]/', $value) ? "'".$value : $value;
    }

    private function txt(array $head, array $rows, ?string $note): string
    {
        $clean = fn (string $v) => $this->shorten(trim(preg_replace('/\s+/u', ' ', $v)));
        $head = array_map($clean, $head);
        $rows = array_map(fn ($row) => array_map($clean, $row), $rows);

        $widths = array_map(fn ($i) => max(array_map(fn ($row) => mb_strwidth($row[$i]), [$head, ...$rows])), array_keys($head));
        $line = fn (array $row) => rtrim(implode('  ', array_map(fn ($v, $w) => $v.str_repeat(' ', $w - mb_strwidth($v)), $row, $widths)));

        $lines = [
            $this->title(),
            $this->exported,
            '',
            $line($head),
            implode('  ', array_map(fn ($w) => str_repeat('-', $w), $widths)),
            ...array_map($line, $rows),
            '',
            trans_choice('tickets.export.count', count($rows), ['count' => count($rows)]),
        ];

        if ($note) {
            $lines[] = $note;
        }

        return implode("\r\n", $lines)."\r\n";
    }

    private function shorten(string $value): string
    {
        return mb_strwidth($value) > self::TXT_WIDTH ? mb_strimwidth($value, 0, self::TXT_WIDTH, '…') : $value;
    }

    private function pdf(array $head, array $rows, ?string $note): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir(storage_path('framework/cache'));
        $options->setFontCache(storage_path('framework/cache'));
        $options->setChroot([base_path('vendor/dompdf/dompdf')]);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('tickets.export-pdf', [
            'title' => $this->title(),
            'exported' => $this->exported,
            'head' => $head,
            'rows' => $rows,
            'note' => $note,
        ])->render());
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        // On every page: when and by whom (bottom left), the page number (bottom right).
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text(34, $canvas->get_height() - 24, $this->exported, $font, 7, [0.4, 0.4, 0.4]);
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 24, __('tickets.export.page'), $font, 7, [0.4, 0.4, 0.4]);

        return (string) $dompdf->output();
    }

    private function title(): string
    {
        return $this->branding->name().' · '.__('tickets.tickets');
    }
}
