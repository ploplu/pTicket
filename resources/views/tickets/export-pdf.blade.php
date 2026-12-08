{{-- Rendered by dompdf only (App\Tickets\TicketExport), never sent to a browser. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 14mm 12mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 7.5pt; color: #1f2933; }
    h1 { font-size: 11pt; margin: 0 0 1mm; }
    .meta { margin: 0 0 3mm; color: #616e7c; }
    table { width: 100%; border-collapse: collapse; }
    thead { display: table-header-group; }
    th { text-align: left; font-weight: bold; border-bottom: 1px solid #616e7c; padding: 1.2mm 1.5mm; background: #f0f2f5; }
    td { padding: 1mm 1.5mm; border-bottom: 1px solid #dde1e6; vertical-align: top; }
    tr { page-break-inside: avoid; }
    .foot { margin-top: 3mm; color: #616e7c; }
</style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p class="meta">{{ $exported }}</p>
    <table>
        <thead><tr>@foreach ($head as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>@foreach ($row as $value)<td>{{ $value }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
    <p class="foot">{{ trans_choice('tickets.export.count', count($rows), ['count' => count($rows)]) }}@if ($note) · {{ $note }}@endif</p>
</body>
</html>
