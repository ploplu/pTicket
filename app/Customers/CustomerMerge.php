<?php

namespace App\Customers;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Merges a duplicate customer into another one: tickets, articles they wrote
 * and portal links move to the target, then the duplicate is removed. The
 * target keeps its own name, address, organization and settings.
 */
class CustomerMerge
{
    /**
     * @return int number of tickets moved
     */
    public function merge(User $source, User $target): int
    {
        if ($source->type !== UserType::Customer || $target->type !== UserType::Customer || $source->is($target)) {
            throw new \InvalidArgumentException('Only two different customers can be merged.');
        }

        return DB::transaction(function () use ($source, $target) {
            $moved = DB::table('tickets')->where('customer_id', $source->id)->update(['customer_id' => $target->id]);
            DB::table('ticket_articles')->where('author_id', $source->id)->update(['author_id' => $target->id]);
            DB::table('magic_links')->where('user_id', $source->id)->update(['user_id' => $target->id]);

            $source->delete();

            return $moved;
        });
    }
}
