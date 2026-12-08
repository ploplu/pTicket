<?php

namespace App\Customers;

use App\Enums\UserType;
use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Deletes customers together with their tickets. The database removes what
 * hangs off a ticket (articles, history, tags, links, magic links, ...);
 * attachment files are deleted here first, through the Attachment model,
 * because a cascade in the database does not touch the files.
 */
class CustomerDeletion
{
    /**
     * How many customers and tickets a deletion would remove.
     *
     * @param  Builder<User>  $customers
     * @return array{customers: int, tickets: int}
     */
    public function counts(Builder $customers): array
    {
        $ids = (clone $customers)->where('type', UserType::Customer)->select('id');

        return [
            'customers' => (clone $customers)->where('type', UserType::Customer)->count(),
            'tickets' => Ticket::whereIn('customer_id', $ids)->count(),
        ];
    }

    /**
     * @param  Builder<User>  $customers
     * @return array{customers: int, tickets: int}
     */
    public function delete(Builder $customers): array
    {
        $result = ['customers' => 0, 'tickets' => 0];

        (clone $customers)->where('type', UserType::Customer)->chunkById(100, function ($chunk) use (&$result) {
            foreach ($chunk as $customer) {
                $result['tickets'] += $this->deleteOne($customer);
                $result['customers']++;
            }
        });

        return $result;
    }

    /**
     * @return int number of deleted tickets
     */
    public function deleteOne(User $customer): int
    {
        if ($customer->type !== UserType::Customer) {
            throw new \InvalidArgumentException('Only customers can be deleted here.');
        }

        return DB::transaction(function () use ($customer) {
            $tickets = Ticket::where('customer_id', $customer->id);

            Attachment::whereHas('article', fn ($q) => $q->whereIn('ticket_id', (clone $tickets)->select('id')))
                ->chunkById(200, fn ($attachments) => $attachments->each->delete());

            $count = (clone $tickets)->delete();
            $customer->delete();

            return $count;
        });
    }
}
