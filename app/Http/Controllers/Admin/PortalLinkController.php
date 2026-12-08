<?php

namespace App\Http\Controllers\Admin;

use App\Models\PortalLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Links in the portal's header and footer (website, privacy policy, imprint, …).
 */
class PortalLinkController extends AdminController
{
    public function index(): View
    {
        return view('admin.portal-links.index', ['links' => PortalLink::orderBy('placement')->orderBy('position')->orderBy('id')->get()]);
    }

    public function create(): View
    {
        return view('admin.portal-links.form', ['link' => new PortalLink(['position' => (PortalLink::max('position') ?? 0) + 10])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $link = PortalLink::create($this->validated($request));
        $this->audit('portal_link.created', $link, $link->only(['label', 'url', 'placement']));

        return $this->done('admin.portal-links.index', __('admin.saved'));
    }

    public function edit(PortalLink $portalLink): View
    {
        return view('admin.portal-links.form', ['link' => $portalLink]);
    }

    public function update(Request $request, PortalLink $portalLink): RedirectResponse
    {
        $portalLink->update($this->validated($request));
        $this->audit('portal_link.updated', $portalLink, $portalLink->only(['label', 'url', 'placement', 'active']));

        return $this->done('admin.portal-links.index', __('admin.saved'));
    }

    public function destroy(PortalLink $portalLink): RedirectResponse
    {
        $portalLink->delete();
        $this->audit('portal_link.deleted', $portalLink, ['label' => $portalLink->label]);

        return $this->done('admin.portal-links.index', __('admin.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'max:500', 'regex:'.PortalLink::URL_PATTERN],
            'placement' => ['required', Rule::in(PortalLink::PLACEMENTS)],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
            'new_tab' => ['boolean'],
            'active' => ['boolean'],
        ], ['url.regex' => __('admin.portal_links.bad_url')]);

        return [
            'label' => trim($data['label']),
            'url' => trim($data['url']),
            'placement' => $data['placement'],
            'position' => (int) $data['position'],
            'new_tab' => $request->boolean('new_tab'),
            'active' => $request->boolean('active'),
        ];
    }
}
