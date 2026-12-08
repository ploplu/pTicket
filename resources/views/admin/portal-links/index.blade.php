@extends('admin.layout')

@section('title', __('admin.nav.portal_links'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.portal_links') }}</h1>
        <a class="btn" href="{{ route('admin.portal-links.create') }}">{{ __('admin.add') }}</a>
    </div>
    <p class="muted">{{ __('admin.portal_links.intro') }} <a href="{{ route('admin.languages.index') }}">{{ __('admin.nav.languages') }}</a></p>

    @if ($links->isEmpty())
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @else
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th>{{ __('admin.portal_links.label') }}</th><th>{{ __('admin.portal_links.url') }}</th><th>{{ __('admin.portal_links.placement') }}</th><th class="num">{{ __('admin.position') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($links as $link)
                        <tr @class(['muted' => ! $link->active])>
                            <td><strong>{{ $link->label }}</strong>@unless ($link->active) <span class="role-badge">{{ __('admin.inactive') }}</span>@endunless</td>
                            <td class="small"><code>{{ $link->url }}</code>@if ($link->new_tab) <span class="muted" title="{{ __('admin.portal_links.new_tab') }}">↗</span>@endif</td>
                            <td>{{ __('admin.portal_links.placements.'.$link->placement) }}</td>
                            <td class="num">{{ $link->position }}</td>
                            <td class="row-actions">
                                <a href="{{ route('admin.portal-links.edit', $link) }}">{{ __('admin.edit') }}</a>
                                <form method="POST" action="{{ route('admin.portal-links.destroy', $link) }}" class="inline" data-confirm="{{ __('admin.confirm_delete') }}">
                                    @csrf @method('DELETE')
                                    <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
