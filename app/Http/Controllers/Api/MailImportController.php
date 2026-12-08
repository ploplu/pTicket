<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketState;
use App\Http\Controllers\Controller;
use App\Http\Resources\TicketResource;
use App\Mail\Inbound\InboundProcessor;
use App\Mail\Inbound\MessageParser;
use App\Models\ApiKey;
use App\Models\MailAccount;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Mail handed over by an agent's mail client (the Thunderbird add-on): the raw
 * message goes through the normal inbound pipeline, as a new ticket or onto
 * an existing one.
 */
class MailImportController extends Controller
{
    private const RELATIONS = ['status', 'type', 'queue', 'owner', 'customer', 'tags'];

    public function import(Request $request, MessageParser $parser, InboundProcessor $processor, Audit $audit): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'message' => ['required', 'file', 'max:'.(50 * 1024)],
            'ticket' => ['nullable', 'string', 'max:50'],
            'queue_id' => ['nullable', 'integer', Rule::in($user->accessibleQueueIds())],
            'mail_account_id' => ['nullable', 'integer', 'exists:mail_accounts,id'],
        ]);

        $target = null;

        if (! empty($data['ticket'])) {
            // Ticket number first (formats may be digits only), then the numeric id.
            $target = Ticket::findByNumber($data['ticket'])
                ?? (ctype_digit($data['ticket']) ? Ticket::find((int) $data['ticket'])?->mergeTarget() : null);

            if (! $target) {
                return response()->json(['message' => 'Ticket not found.'], 404);
            }

            $this->authorize('update', $target);

            if ($target->state() === TicketState::Deleted) {
                return response()->json(['message' => 'The ticket is deleted.'], 422);
            }
        } else {
            $this->authorize('create', Ticket::class);
        }

        try {
            $message = $parser->fromRaw((string) file_get_contents($request->file('message')->getRealPath()));
        } catch (Throwable) {
            return response()->json(['message' => 'The file is not a readable e-mail message.'], 422);
        }

        if ($message->messageId && $existing = TicketArticle::where('message_id', $message->messageId)->latest('id')->first()?->ticket) {
            return response()->json([
                'message' => 'This e-mail is already in the helpdesk.',
                'result' => InboundProcessor::DUPLICATE,
                'data' => $user->can('view', $existing) ? new TicketResource($existing->load(self::RELATIONS)) : null,
            ], 409);
        }

        $queueId = $target ? null : ($data['queue_id'] ?? $this->defaultQueue($user->accessibleQueueIds()));

        if (! $target && ! $queueId) {
            return response()->json(['message' => 'The key\'s user has no queue to create tickets in.'], 422);
        }

        $account = $this->account($data['mail_account_id'] ?? null, $target, $queueId);

        if (! $account) {
            return response()->json(['message' => 'No mail account is configured.'], 422);
        }

        $result = $processor->import($account, $message, $queueId, $target);
        $ticket = $processor->lastTicket;

        if (! $ticket) {
            return response()->json([
                'message' => 'The e-mail was not imported: it has no valid sender or was sent from a helpdesk address.',
                'result' => $result,
            ], 422);
        }

        /** @var ApiKey|null $key */
        $key = $request->attributes->get('api_key');
        $audit->record('ticket.mail_imported', $ticket, ['result' => $result, 'message_id' => $message->messageId, 'api_key' => $key?->name], $user);

        return response()->json([
            'result' => $result,
            'data' => new TicketResource($ticket->fresh(self::RELATIONS)),
        ], $result === InboundProcessor::CREATED ? 201 : 200);
    }

    /**
     * Who the key belongs to and what it may do: used by clients to test their settings.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');

        return response()->json(['data' => [
            'user' => $user->only(['id', 'name', 'email']),
            'key' => ['name' => $key->name, 'scopes' => $key->scopes, 'expires_at' => $key->expires_at?->toIso8601String()],
            'queues' => Queue::tree($user->accessibleQueueIds())
                ->map(fn (Queue $q) => ['id' => $q->id, 'name' => $q->name, 'parent_id' => $q->parent_id])->values(),
            'web_url' => url('/tickets'),
        ]]);
    }

    private function account(?int $accountId, ?Ticket $target, ?int $queueId): ?MailAccount
    {
        if ($accountId) {
            return MailAccount::find($accountId);
        }

        $id = $target?->mail_account_id
            ?? ($queueId ? Queue::whereKey($queueId)->value('send_mail_account_id') : null);

        return ($id ? MailAccount::find($id) : null)
            ?? MailAccount::orderByDesc('active')->orderBy('id')->first();
    }

    /**
     * @param  list<int>  $accessible
     */
    private function defaultQueue(array $accessible): ?int
    {
        $default = (int) app(Settings::class)->get('default_queue_id');

        return in_array($default, $accessible, true) ? $default : (Queue::tree($accessible)->first()?->id);
    }
}
