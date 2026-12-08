<?php

namespace App\Http\Controllers\Admin;

use App\Customers\CustomerDeletion;
use App\Customers\CustomerMerge;
use App\Enums\UserClassification;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Customers are created automatically from mail; here admins fix names and
 * addresses (merging duplicates), classify senders (human, non-human,
 * newsletter, spam), disable them or delete them with their tickets.
 * The classification steers the pre-filter for future mail.
 */
class CustomerController extends AdminController
{
    public function index(Request $request): View
    {
        return view('admin.customers.index', [
            'customers' => $this->filtered($request->query('q'), $request->query('classification'))
                ->withCount('customerTickets')->orderBy('email')->paginate(25)->withQueryString(),
        ]);
    }

    /**
     * Changes several customers at once: the ticked ones, or (`scope` = all)
     * every customer matching the list's current search and classification.
     */
    public function bulk(Request $request, CustomerDeletion $deletion): RedirectResponse|View
    {
        $data = $request->validate([
            'action' => ['nullable', 'in:update,delete'],
            'confirmed' => ['nullable', 'boolean'],
            'scope' => ['required', 'in:selected,all'],
            'ids' => ['required_if:scope,selected', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'q' => ['nullable', 'string', 'max:200'],
            'filter_classification' => ['nullable', 'string'],
            'classification' => ['nullable', Rule::enum(UserClassification::class)],
            'is_active' => ['nullable', 'in:0,1'],
            'mfa_enabled' => ['nullable', 'in:0,1'],
        ], ['ids.required_if' => __('admin.customers.bulk_none')]);

        if (($data['action'] ?? 'update') === 'delete') {
            return $this->bulkDelete($request, $data, $deletion);
        }

        $changes = array_filter([
            'classification' => $data['classification'] ?? null,
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : null,
            'mfa_enabled' => isset($data['mfa_enabled']) ? (bool) $data['mfa_enabled'] : null,
        ], fn ($value) => $value !== null);

        if (! $changes) {
            return back()->withErrors(['bulk' => __('admin.customers.bulk_nothing')]);
        }

        $count = $this->bulkQuery($data)->update($changes + ['updated_at' => now()]);

        $this->audit('customer.bulk_updated', null, [
            'count' => $count,
            'scope' => $data['scope'],
            'changes' => $changes,
        ]);

        return back()->with('status', trans_choice('admin.customers.bulk_done', $count, ['count' => $count]));
    }

    /**
     * First shows how many customers and tickets would go; deletes once confirmed there.
     *
     * @param  array<string, mixed>  $data
     */
    private function bulkDelete(Request $request, array $data, CustomerDeletion $deletion): RedirectResponse|View
    {
        $query = $this->bulkQuery($data);

        if (! $request->boolean('confirmed')) {
            return view('admin.customers.confirm-delete', [
                'counts' => $deletion->counts($query),
                'preview' => (clone $query)->withCount('customerTickets')->orderBy('email')->limit(20)->get(),
                'data' => $data,
            ]);
        }

        $result = $deletion->delete($query);
        $this->audit('customer.bulk_deleted', null, $result + ['scope' => $data['scope']]);

        return $this->done('admin.customers.index', __('admin.customers.bulk_deleted', [
            'customers' => trans_choice('admin.customers.customer_count', $result['customers'], ['count' => $result['customers']]),
            'tickets' => trans_choice('admin.customers.ticket_count', $result['tickets'], ['count' => $result['tickets']]),
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function bulkQuery(array $data): Builder
    {
        return $data['scope'] === 'all'
            ? $this->filtered($data['q'] ?? null, $data['filter_classification'] ?? null)
            : User::where('type', UserType::Customer)->whereIn('id', $data['ids']);
    }

    /**
     * Customers matching the list filters (search in name/email, classification).
     */
    private function filtered(?string $search, ?string $classification): Builder
    {
        $query = User::query()->where('type', UserType::Customer);

        if ($search = trim((string) $search)) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('email', 'like', $like)->orWhere('name', 'like', $like));
        }

        if ($class = UserClassification::tryFrom((string) $classification)) {
            $query->where('classification', $class);
        }

        return $query;
    }

    public function edit(User $user): View
    {
        abort_unless($user->type === UserType::Customer, 404);

        $mergeWith = session('merge_with') ? User::where('type', UserType::Customer)->withCount('customerTickets')->find(session('merge_with')) : null;

        return view('admin.customers.form', [
            'user' => $user->loadCount('customerTickets'),
            'mergeWith' => $mergeWith,
            'organizations' => \App\Models\Organization::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, User $user, CustomerMerge $merger): RedirectResponse
    {
        abort_unless($user->type === UserType::Customer, 404);

        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'classification' => ['required', Rule::enum(UserClassification::class)],
            'is_active' => ['boolean'],
            'mfa_enabled' => ['boolean'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
        ]);

        $other = User::where('email', $data['email'])->whereKeyNot($user->id)->first();

        if ($other && $other->type !== UserType::Customer) {
            return back()->withInput()->withErrors(['email' => __('admin.customers.email_staff')]);
        }

        // The address belongs to another customer: offer to merge into it, then merge once confirmed.
        if ($other) {
            if (! $request->boolean('merge')) {
                return back()->withInput()->with('merge_with', $other->id);
            }

            $moved = $merger->merge($user, $other);
            $this->audit('customer.merged', $other, ['from' => $user->email, 'into' => $other->email, 'tickets' => $moved]);

            return $this->done('admin.customers.edit', trans_choice('admin.customers.merged', $moved, ['count' => $moved, 'email' => $other->email]), $other);
        }

        $oldEmail = $user->email;

        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'classification' => UserClassification::from($data['classification']),
            'is_active' => $request->boolean('is_active'),
            'mfa_enabled' => $request->boolean('mfa_enabled'),
            'organization_id' => $data['organization_id'] ?? null,
        ])->save();

        $this->audit('customer.updated', $user, array_filter([
            'email' => $user->email,
            'old_email' => $oldEmail !== $user->email ? $oldEmail : null,
            'classification' => $user->classification->value,
            'active' => $user->is_active,
        ], fn ($value) => $value !== null));

        return $this->done('admin.customers.index', __('admin.saved'));
    }

    /**
     * Deletes the customer with all their tickets (the edit page asks first, naming the ticket count).
     */
    public function destroy(User $user, CustomerDeletion $deletion): RedirectResponse
    {
        abort_unless($user->type === UserType::Customer, 404);

        $email = $user->email;
        $tickets = $deletion->deleteOne($user);
        $this->audit('customer.deleted', null, ['email' => $email, 'tickets' => $tickets]);

        return $this->done('admin.customers.index', trans_choice('admin.customers.deleted', $tickets, ['count' => $tickets, 'email' => $email]));
    }

    /**
     * Quick re-classification from the list.
     */
    public function classify(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->type === UserType::Customer, 404);

        $data = $request->validate(['classification' => ['required', Rule::enum(UserClassification::class)]]);
        $user->forceFill(['classification' => UserClassification::from($data['classification'])])->save();
        $this->audit('customer.classified', $user, ['email' => $user->email, 'classification' => $data['classification']]);

        return back()->with('status', __('admin.saved'));
    }
}
