<?php

namespace App\Http\Controllers\Admin;

use App\Models\Organization;
use App\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Customer organizations. Saving one also adds the customers of its domains
 * who have no organization yet. Deleting one keeps its customers (without
 * organization).
 */
class OrganizationController extends AdminController
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        return view('admin.organizations.index', [
            'organizations' => Organization::withCount('members')
                ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('domains', 'like', '%'.addcslashes($search, '%_\\').'%'))
                ->orderBy('name')->paginate(50)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('admin.organizations.form', ['organization' => new Organization, 'members' => collect(), 'tickets' => 0]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = Organization::create($this->validated($request, null));
        $claimed = $organization->claimCustomers();
        $this->audit('organization.created', $organization, ['name' => $organization->name, 'customers_added' => $claimed]);

        return $this->done('admin.organizations.edit', __('admin.organizations.saved', ['count' => $claimed]), $organization);
    }

    public function edit(Organization $organization): View
    {
        return view('admin.organizations.form', [
            'organization' => $organization,
            'members' => $organization->members()->orderBy('name')->limit(200)->get(['id', 'name', 'email']),
            'tickets' => Ticket::whereHas('customer', fn ($q) => $q->where('organization_id', $organization->id))->count(),
        ]);
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $organization->update($this->validated($request, $organization));
        $claimed = $organization->claimCustomers();
        $this->audit('organization.updated', $organization, ['name' => $organization->name, 'shared' => $organization->shared, 'customers_added' => $claimed]);

        return $this->done('admin.organizations.edit', __('admin.organizations.saved', ['count' => $claimed]), $organization);
    }

    public function destroy(Organization $organization): RedirectResponse
    {
        $organization->delete();
        $this->audit('organization.deleted', $organization, ['name' => $organization->name]);

        return $this->done('admin.organizations.index', __('admin.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Organization $organization): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('organizations', 'name')->ignore($organization)],
            'domains' => ['nullable', 'string', 'max:2000'],
            'shared' => ['boolean'],
            'note' => ['nullable', 'string', 'max:5000'],
        ], ['name.unique' => __('admin.organizations.name_taken')]);

        $domains = Organization::parseDomains((string) ($data['domains'] ?? ''));
        foreach ($domains as $domain) {
            if (! preg_match('/^([a-z0-9-]+\.)+[a-z]{2,}$/', $domain)) {
                throw ValidationException::withMessages(['domains' => __('admin.organizations.bad_domain', ['domain' => $domain])]);
            }
            // A domain belongs to one organization, or new customers could not be placed.
            $other = Organization::whereKeyNot($organization?->id)->get()->first(fn (Organization $o) => in_array($domain, $o->domainList(), true));
            if ($other) {
                throw ValidationException::withMessages(['domains' => __('admin.organizations.domain_taken', ['domain' => $domain, 'name' => $other->name])]);
            }
        }

        return [
            'name' => trim($data['name']),
            'domains' => $domains ? implode("\n", $domains) : null,
            'shared' => $request->boolean('shared'),
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
        ];
    }
}
