<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ArticleResource;
use App\Http\Resources\TicketResource;
use App\Models\CustomField;
use App\Models\Queue;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Rules\EmailList;
use App\Tickets\TicketFilters;
use App\Tickets\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * REST API v1. Every request acts as the API key's user, so queue access
 * and lifecycle rules are exactly those of the web interface.
 */
class TicketApiController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function index(Request $request, TicketFilters $filters): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Ticket::class);

        $params = $request->validate([
            'queue_id' => ['nullable', 'integer'],
            'state' => ['nullable', Rule::in(array_keys(TicketFilters::STATES))],
            'q' => ['nullable', 'string', 'max:200'],
            'customer_email' => ['nullable', 'email'],
            'message_id' => ['nullable', 'string', 'max:250'],
            'updated_since' => ['nullable', 'date'],
            'tag' => ['nullable', 'string', 'max:'.Tag::MAX_LENGTH],
            'sort' => ['nullable', Rule::in(array_keys(TicketFilters::SORTS))],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = $filters->apply(Ticket::query(), $request->user(), [
            'filter' => isset($params['queue_id']) ? 'queue-'.$params['queue_id'] : 'all',
            'state' => $params['state'] ?? 'all',
            'q' => $params['q'] ?? null,
            'tag' => $params['tag'] ?? null,
            'sort' => $params['sort'] ?? 'activity',
        ]);

        if (! empty($params['customer_email'])) {
            $query->whereHas('customer', fn ($q) => $q->where('email', strtolower($params['customer_email'])));
        }

        // The ticket an e-mail (inbound or sent by us) belongs to; brackets are optional.
        if (! empty($params['message_id'])) {
            $messageId = trim($params['message_id'], " <>");
            $query->whereHas('articles', fn ($q) => $q->where('message_id', $messageId));
        }

        if (! empty($params['updated_since'])) {
            $query->where('updated_at', '>=', $params['updated_since']);
        }

        return TicketResource::collection(
            $query->with(['status', 'type', 'sla.calendar', 'queue', 'owner', 'customer', 'tags'])->paginate($params['per_page'] ?? 25)->withQueryString()
        );
    }

    public function show(Request $request, Ticket $apiTicket): TicketResource
    {
        $this->authorize('view', $apiTicket);

        return new TicketResource($apiTicket->load(['status', 'type', 'sla.calendar', 'queue', 'owner', 'customer', 'fieldValues.field', 'tags', 'articles.attachments']));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Ticket::class);
        $user = $request->user();

        $data = $request->validate([
            'customer_email' => ['required', 'email:rfc', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:250'],
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:200000'],
            'format' => ['nullable', Rule::in(['html', 'text'])],
            'queue_id' => ['nullable', 'integer', Rule::in($user->accessibleQueueIds())],
            'priority' => ['nullable', 'integer', 'between:1,5'],
            'owner_id' => ['nullable', 'integer'],
            'fields' => ['nullable', 'array'],
        ]);

        $queueId = $data['queue_id'] ?? $this->defaultQueue($user->accessibleQueueIds());

        if (! $queueId) {
            return response()->json(['message' => 'The key\'s user has no queue to create tickets in.'], 422);
        }

        $ticket = $this->tickets->create([
            'source' => 'api',
            'format' => $data['format'] ?? 'text',
            'queue_id' => $queueId,
            'priority' => $data['priority'] ?? 3,
            'fields' => $this->fieldsByKey($data['fields'] ?? [], $queueId),
        ] + $data, $user);

        return (new TicketResource($ticket->load(['status', 'type', 'sla.calendar', 'queue', 'owner', 'customer', 'fieldValues.field', 'tags'])))
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('api.tickets.show', $ticket->id));
    }

    public function update(Request $request, Ticket $apiTicket): TicketResource
    {
        $this->authorize('update', $apiTicket);

        $data = $request->validate([
            'status' => ['nullable', 'string', 'exists:ticket_statuses,slug'],
            'queue_id' => ['nullable', 'integer', 'exists:queues,id'],
            'owner_id' => ['nullable', 'integer'],
            'priority' => ['nullable', 'integer', 'between:1,5'],
            'fields' => ['nullable', 'array'],
            'tags' => ['nullable', 'array', 'max:50'],
            'tags.*' => ['string', 'max:'.Tag::MAX_LENGTH],
        ]);

        $changes = array_filter([
            'status_id' => isset($data['status']) ? TicketStatus::where('slug', $data['status'])->value('id') : null,
            'queue_id' => $data['queue_id'] ?? null,
            'priority' => $data['priority'] ?? null,
            'fields' => isset($data['fields']) ? $this->fieldsByKey($data['fields'], $data['queue_id'] ?? $apiTicket->queue_id) : null,
        ]);

        if ($request->exists('owner_id')) {
            $changes['owner_id'] = $data['owner_id'];
        }

        // Replaces all tags; [] or null removes them.
        if ($request->exists('tags')) {
            $changes['tags'] = $data['tags'] ?? [];
        }

        $this->tickets->update($apiTicket, $changes, $request->user());

        return new TicketResource($apiTicket->fresh(['status', 'queue', 'owner', 'customer', 'fieldValues.field', 'tags']));
    }

    /**
     * Adds a reply (sent by mail) or an internal note.
     */
    public function addArticle(Request $request, Ticket $apiTicket): JsonResponse
    {
        $this->authorize('update', $apiTicket);

        $data = $request->validate([
            'type' => ['required', Rule::in(['reply', 'note'])],
            'body' => ['required', 'string', 'max:200000'],
            'format' => ['nullable', Rule::in(['html', 'text'])],
            'to' => ['required_if:type,reply', 'nullable', 'string', 'max:5000', new EmailList],
            'cc' => ['nullable', 'string', 'max:5000', new EmailList],
            'bcc' => ['nullable', 'string', 'max:5000', new EmailList],
            'subject' => ['nullable', 'string', 'max:250'],
            'status' => ['nullable', 'string', 'exists:ticket_statuses,slug'],
        ]);
        $data['format'] ??= 'text';

        if ($data['type'] === 'note') {
            $article = $this->tickets->note($apiTicket, $data, $request->user());
        } else {
            $data['status_id'] = isset($data['status']) ? TicketStatus::where('slug', $data['status'])->value('id') : null;
            $article = $this->tickets->reply($apiTicket, $data, $request->user());
        }

        return (new ArticleResource($article->fresh('attachments')))->response()->setStatusCode(201);
    }

    public function queues(Request $request): JsonResponse
    {
        return response()->json(['data' => Queue::tree($request->user()->accessibleQueueIds())
            ->map(fn (Queue $q) => ['id' => $q->id, 'name' => $q->name, 'parent_id' => $q->parent_id])->values()]);
    }

    public function statuses(): JsonResponse
    {
        return response()->json(['data' => TicketStatus::orderBy('position')->get()
            ->map(fn (TicketStatus $s) => ['id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'state' => $s->state->value, 'active' => $s->active, 'comment' => $s->comment])]);
    }

    /**
     * Custom fields are addressed by key in the API.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, mixed>
     */
    private function fieldsByKey(array $values, ?int $queueId): array
    {
        $fields = CustomField::forQueue($queueId)->keyBy('key');

        return collect($values)
            ->filter(fn ($value, $key) => $fields->has($key))
            ->mapWithKeys(fn ($value, $key) => [$fields[$key]->id => $value])
            ->all();
    }

    /**
     * @param  list<int>  $accessible
     */
    private function defaultQueue(array $accessible): ?int
    {
        $default = (int) app(\App\Support\Settings::class)->get('default_queue_id');

        return in_array($default, $accessible, true) ? $default : (Queue::tree($accessible)->first()?->id);
    }
}
