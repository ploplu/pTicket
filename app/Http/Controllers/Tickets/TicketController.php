<?php

namespace App\Http\Controllers\Tickets;

use App\Enums\TicketState;
use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Models\Macro;
use App\Models\Queue;
use App\Models\Signature;
use App\Models\Sla;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\FaqArticle;
use App\Models\TextModule;
use App\Models\TicketType;
use App\Models\User;
use App\Support\Audit;
use App\Support\Placeholders;
use App\Tickets\TicketColumns;
use App\Tickets\TicketExport;
use App\Tickets\TicketFilters;
use App\Tickets\SlaClock;
use App\Tickets\TicketService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $tickets,
        private readonly Placeholders $placeholders,
    ) {}

    public function index(Request $request, TicketFilters $filters, TicketColumns $columnSet): View
    {
        $this->authorize('viewAny', Ticket::class);

        $params = $this->listParams($request);
        $user = $request->user();
        $columns = $columnSet->selected($user);
        $fieldIds = TicketColumns::fieldIds($columns);

        $tickets = $this->listQuery($filters, $request, $params, $fieldIds)
            ->paginate(25)
            ->withQueryString();

        $queueIds = $user->accessibleQueueIds();

        return view('tickets.index', [
            'tickets' => $tickets,
            'columns' => $columns,
            'availableColumns' => $columnSet->available($user),
            'columnFields' => CustomField::whereIn('id', $fieldIds)->get()->keyBy('id'),
            // Empty query values arrive as null; drop them so the defaults apply.
            'params' => array_filter($params, fn ($v) => $v !== null) + ['filter' => 'all', 'state' => 'active', 'sort' => 'activity', 'q' => '', 'tag' => ''],
            'tags' => Tag::query()->whereHas('tickets', fn ($q) => $q->visibleTo($user))->orderBy('slug')->get(),
            'tagNames' => Tag::namesFor($user),
            'statuses' => TicketStatus::selectable()->orderBy('position')->get()
                ->reject(fn (TicketStatus $s) => $s->state === TicketState::Deleted && ! $user->hasPermission('ticket:delete'))->values(),
            'queues' => Queue::tree($queueIds),
            'macros' => Macro::where('active', true)->orderBy('position')->orderBy('name')->get(),
            'owners' => $this->staff(),
            'fields' => CustomField::where('active', true)
                ->where(fn ($q) => $q->whereNull('queue_id')->orWhereIn('queue_id', $queueIds))
                ->orderBy('position')->get(),
        ]);
    }

    /**
     * The current list (same filters, search, sort and columns, every page) as CSV, text or PDF.
     */
    public function export(Request $request, string $format, TicketFilters $filters, TicketColumns $columnSet, TicketExport $export): Response
    {
        $this->authorize('export', Ticket::class);

        $params = $this->listParams($request);
        $columns = $columnSet->selected($request->user());
        $limit = TicketExport::LIMITS[$format];

        $tickets = $this->listQuery($filters, $request, $params, TicketColumns::fieldIds($columns))
            ->limit($limit + 1)->get();

        app(Audit::class)->record('tickets.exported', null, [
            'format' => $format, 'tickets' => min($tickets->count(), $limit), 'filters' => array_filter($params, fn ($v) => $v !== null && $v !== ''),
        ]);

        return $export->download($format, $tickets->take($limit), $columns, $columnSet->available($request->user()), $tickets->count() > $limit, $request->user());
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $this->authorize('view', $ticket);
        abort_unless($request->user()->isStaff(), 403);

        $ticket->load(['status', 'type', 'queue.sla', 'owner', 'customer.organization', 'sla.calendar', 'related.status', 'mergedInto', 'fieldValues', 'tags', 'history.user', 'articles.attachments', 'articles.author']);

        return view('tickets.show', [
            'ticket' => $ticket,
            'statuses' => $ticket->allowedStatuses(),
            'queues' => Queue::tree($request->user()->accessibleQueueIds()),
            'owners' => $this->staff()->filter(fn (User $u) => $u->canAccessQueue($ticket->queue_id)),
            'fields' => CustomField::forQueue($ticket->queue_id),
            'values' => $ticket->fieldValues->pluck('value', 'custom_field_id'),
            'team' => $ticket->queue?->team() ?? collect(),
            'mailArticles' => $ticket->articles->whereIn('type', ['inbound', 'outbound']),
            'canSendMail' => $this->tickets->canSendMail($ticket),
            'signatures' => Signature::orderBy('name')->pluck('name', 'id'),
            'tagNames' => Tag::namesFor($request->user()),
            'types' => TicketType::choices($ticket->type_id),
            'macros' => Macro::where('active', true)->orderBy('position')->orderBy('name')->get(),
            'following' => $ticket->followers()->whereKey($request->user()->id)->exists(),
            // Canned replies, already filled in for this ticket and this agent.
            'textModules' => TextModule::forQueue($ticket->queue_id)->map(fn (TextModule $m) => [
                'name' => $m->name,
                'keyword' => $m->keyword,
                'text' => $this->placeholders->render($m->body, $ticket, $ticket->articles->where('type', 'inbound')->last(), $request->user()),
            ])->values()->all(),
            // FAQ articles that may go into answers (text loaded on demand); null = no FAQ access.
            'faqArticles' => $request->user()->can('faq:read')
                ? FaqArticle::forAnswers()->with('category')->orderBy('title')->get()->map(fn (FaqArticle $a) => [
                    'title' => $a->title,
                    'category' => $a->category?->name,
                    'keywords' => (string) $a->keywords,
                    'url' => route('faq.answer', $a),
                ])->values()->all()
                : null,
            'slas' => Sla::where('active', true)->orWhere('id', $ticket->sla_id)->orderBy('name')->pluck('name', 'id'),
            'slaClocks' => SlaClock::for($ticket),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Ticket::class);

        return view('tickets.create', [
            'queues' => Queue::tree($request->user()->accessibleQueueIds()),
            'owners' => $this->staff(),
            'types' => TicketType::choices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Ticket::class);
        $user = $request->user();

        $data = $request->validate([
            'customer_email' => ['required', 'email:rfc', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:250'],
            'subject' => ['required', 'string', 'max:250'],
            'queue_id' => ['required', 'integer', Rule::in($user->accessibleQueueIds())],
            'priority' => ['required', 'integer', 'between:1,5'],
            'source' => ['required', Rule::in(['manual', 'phone'])],
            'type_id' => ['nullable', 'integer', Rule::exists('ticket_types', 'id')->where('active', true)],
            'format' => ['required', Rule::in(['html', 'text'])],
            'body' => ['required', 'string', 'max:200000'],
            'owner_id' => ['nullable', 'integer'],
            'attachments' => ['array', 'max:20'],
            'attachments.*' => ['file', 'max:'.(config('ticket.mail.max_attachment_mb') * 1024)],
        ]);

        $ticket = $this->tickets->create($data + ['attachments' => $request->file('attachments', [])], $user);

        return redirect()->route('tickets.show', $ticket)->with('status', __('tickets.created_flash', ['number' => $ticket->number]));
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $data = $request->validate([
            'status_id' => ['nullable', 'integer', 'exists:ticket_statuses,id'],
            'owner_id' => ['nullable', 'integer'],
            'queue_id' => ['nullable', 'integer', 'exists:queues,id'],
            'priority' => ['nullable', 'integer', 'between:1,5'],
            'fields' => ['nullable', 'array'],
            'tags' => ['nullable', 'string', 'max:2000'],
            'sla' => ['nullable', 'string', 'max:20', 'regex:/^(queue|none|[0-9]+)$/'],
            'type_id' => ['nullable', 'integer', 'exists:ticket_types,id'],
            'pending_until' => ['nullable', 'date'],
        ]);

        // Only keys that were submitted count as changes; an empty owner means "unassign", empty tags "remove all".
        $changes = array_filter($data, fn ($value, $key) => $request->has($key) && ($value !== null || in_array($key, ['owner_id', 'tags'], true)), ARRAY_FILTER_USE_BOTH);

        $this->tickets->update($ticket, $changes, $request->user());

        return redirect()->route('tickets.show', $ticket)->with('status', __('tickets.saved'));
    }

    public function destroy(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('delete', $ticket);

        $deleted = TicketStatus::where('state', 'deleted')->orderBy('position')->firstOrFail();
        $this->tickets->update($ticket, ['status_id' => $deleted->id], $request->user());
        app(Audit::class)->record('ticket.deleted', $ticket, ['subject' => $ticket->subject]);

        return redirect()->route('tickets.index')->with('status', __('tickets.saved'));
    }

    /**
     * @return array<string, string|null>
     */
    private function listParams(Request $request): array
    {
        return $request->validate([
            'filter' => ['nullable', 'string', 'max:30'],
            'state' => ['nullable', Rule::in(array_keys(TicketFilters::STATES))],
            'q' => ['nullable', 'string', 'max:200'],
            'tag' => ['nullable', 'string', 'max:'.Tag::MAX_LENGTH],
            // A preset of the sort menu, or a column with a direction ("queue:asc", "field:3:desc").
            'sort' => ['nullable', 'string', 'max:40', 'regex:/^(oldest|field:\d+|[a-z_]+)(:(asc|desc))?$/'],
        ]);
    }

    /**
     * @param  array<string, string|null>  $params
     * @param  list<int>  $fieldIds  custom fields shown as columns
     */
    private function listQuery(TicketFilters $filters, Request $request, array $params, array $fieldIds): Builder
    {
        return $filters->apply(Ticket::query(), $request->user(), $params)
            ->with(['status', 'type', 'queue', 'owner', 'customer.organization', 'tags', 'sla.calendar', 'fieldValues' => fn ($q) => $q->whereIn('custom_field_id', $fieldIds)]);
    }

    /**
     * @return Collection<int, User>
     */
    private function staff(): Collection
    {
        return User::query()->whereIn('type', ['admin', 'operator'])->where('is_active', true)->with('role')->orderBy('name')->get();
    }
}
