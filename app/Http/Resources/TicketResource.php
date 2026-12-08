<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Ticket
 */
class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'subject' => $this->subject,
            'web_url' => route('tickets.show', $this->resource),
            'status' => $this->whenLoaded('status', fn () => [
                'id' => $this->status->id,
                'name' => $this->status->name,
                'slug' => $this->status->slug,
                'state' => $this->status->state->value,
            ]),
            'queue' => $this->whenLoaded('queue', fn () => $this->queue?->only(['id', 'name'])),
            'owner' => $this->whenLoaded('owner', fn () => $this->owner?->only(['id', 'name', 'email'])),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer?->only(['id', 'name', 'email'])),
            'priority' => $this->priority,
            'type' => $this->whenLoaded('type', fn () => $this->type?->only(['id', 'slug', 'name'])),
            'sla' => $this->whenLoaded('sla', fn () => $this->sla ? [
                'name' => $this->sla->name,
                'clocks' => array_map(fn ($c) => ['metric' => $c['metric'], 'state' => $c['state'], 'due_at' => $c['due']->toIso8601String()], \App\Tickets\SlaClock::for($this->resource)),
            ] : null),
            'source' => $this->source,
            'fields' => $this->whenLoaded('fieldValues', fn () => $this->fieldValues
                ->mapWithKeys(fn ($value) => [$value->field->key => $value->value])),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->pluck('name')),
            'articles' => ArticleResource::collection($this->whenLoaded('articles')),
            'first_response_at' => $this->first_response_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
