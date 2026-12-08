<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A named set of ticket changes applied with one click, on one ticket or many.
 *
 * changes: {status_id?, owner?: "me"|"none"|user id, queue_id?, priority?, type_id?, add_tags?: [], note?: text}
 */
class Macro extends Model
{
    protected $fillable = ['name', 'icon', 'changes', 'position', 'active'];

    protected $attributes = [
        'icon' => null,
        'position' => 0,
        'active' => true,
    ];

    protected function casts(): array
    {
        return ['changes' => 'array', 'active' => 'boolean', 'position' => 'integer'];
    }

    public function label(): string
    {
        return trim(($this->icon ? $this->icon.' ' : '').$this->name);
    }

    /**
     * The changes for TicketService::update, for this agent ("me" becomes their id).
     *
     * @return array<string, mixed>
     */
    public function changesFor(User $agent): array
    {
        // Not $this->changes: that is Eloquent's own record of changed attributes.
        $c = (array) $this->getAttribute('changes');
        $changes = array_filter([
            'status_id' => $c['status_id'] ?? null,
            'queue_id' => $c['queue_id'] ?? null,
            'priority' => $c['priority'] ?? null,
            'type_id' => $c['type_id'] ?? null,
            'add_tags' => $c['add_tags'] ?? [],
        ]);

        if (isset($c['owner']) && $c['owner'] !== '') {
            $changes['owner_id'] = match ((string) $c['owner']) {
                'me' => $agent->id,
                'none' => null,
                default => (int) $c['owner'],
            };
        }

        return $changes;
    }
}
