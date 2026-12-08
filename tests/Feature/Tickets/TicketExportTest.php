<?php

namespace Tests\Feature\Tickets;

use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Tickets\TicketColumns;

class TicketExportTest extends TicketTestCase
{
    public function test_csv_has_the_list_columns_and_defuses_formulas(): void
    {
        $field = CustomField::create(['key' => 'contract', 'label' => 'Contract no.', 'type' => 'text']);
        app(TicketColumns::class)->save(['number', 'status', 'source', 'field:'.$field->id]);

        $ticket = $this->ticket(['subject' => '=HYPERLINK("http://evil")', 'source' => 'phone']);
        CustomFieldValue::create(['ticket_id' => $ticket->id, 'custom_field_id' => $field->id, 'value' => 'C-4711']);
        $this->ticket(['subject' => 'Billing secret', 'queue_id' => $this->billing->id]);

        $response = $this->actingAs($this->operator)->get(route('tickets.export', ['format' => 'csv']))->assertOk();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="tickets-', $response->headers->get('Content-Disposition'));

        $lines = explode("\n", trim($response->getContent()));
        $this->assertSame("\u{FEFF}".'Number;Subject;Status;Source;"Contract no."', $lines[0]);
        $this->assertStringContainsString($ticket->number.';"\'=HYPERLINK(""http://evil"")";', $lines[1]);
        $this->assertStringContainsString(';Phone;C-4711', $lines[1]);
        // Tickets of queues the operator cannot see are never exported.
        $this->assertStringNotContainsString('Billing secret', $response->getContent());
    }

    public function test_text_and_pdf_follow_the_filters(): void
    {
        $this->ticket(['subject' => 'Printer on fire']);
        $this->ticket(['subject' => 'Coffee machine']);

        $text = $this->actingAs($this->operator)->get(route('tickets.export', ['format' => 'txt', 'q' => 'printer']))->assertOk();
        $this->assertStringStartsWith('text/plain', $text->headers->get('Content-Type'));
        $this->assertStringContainsString('Printer on fire', $text->getContent());
        $this->assertStringNotContainsString('Coffee machine', $text->getContent());
        $this->assertStringContainsString(trans_choice('tickets.export.count', 1, ['count' => 1]), $text->getContent());
        // When and by whom.
        $this->assertMatchesRegularExpression('/Exported on \d{4}-\d{2}-\d{2} at \d{2}:\d{2} \(\w+\) by Olivia Operator/', $text->getContent());

        $pdf = $this->actingAs($this->operator)->get(route('tickets.export', ['format' => 'pdf']))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $this->actingAs($this->operator)->get('/tickets/export/xlsx')->assertNotFound();
        $this->actingAs($this->customer)->get(route('tickets.export', ['format' => 'csv']))->assertForbidden();
    }

    public function test_list_offers_the_export_and_shows_the_source_as_a_letter(): void
    {
        app(TicketColumns::class)->save(['number', 'source']);
        $this->ticket(['subject' => 'Called in', 'source' => 'phone']);

        $this->actingAs($this->operator)->get(route('tickets.index', ['q' => 'called']))->assertOk()
            ->assertSee(route('tickets.export', ['format' => 'pdf', 'q' => 'called']), false)
            ->assertSee('<span class="source-badge source-phone" title="Source: Phone"><span aria-hidden="true">P</span>', false);
    }
}
