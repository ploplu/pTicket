@extends('admin.layout')

@section('title', __('admin.nav.customers'))

@section('admin')
    <h1>{{ __('admin.nav.customers') }}</h1>
    <p class="muted">{{ __('admin.customers.intro') }}</p>

    @php($classes = collect(\App\Enums\UserClassification::cases())->mapWithKeys(fn ($c) => [$c->value => __('admin.classifications.'.$c->value)])->all())

    <form method="GET" class="toolbar">
        <input type="search" name="q" value="{{ request('q') }}" class="toolbar-search" placeholder="{{ __('admin.customers.search') }}" aria-label="{{ __('admin.customers.search') }}">
        <select name="classification" aria-label="{{ __('admin.customers.classification') }}">
            <option value="">{{ __('admin.customers.all_classes') }}</option>
            @foreach ($classes as $value => $label)
                <option value="{{ $value }}" @selected(request('classification') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary" type="submit">{{ __('tickets.apply') }}</button>
    </form>

    @error('bulk')<div class="alert alert-error">{{ $message }}</div>@enderror
    @error('ids')<div class="alert alert-error">{{ $message }}</div>@enderror

    @if ($customers->total())
        {{-- The row checkboxes join this form through form="customer-bulk": the table holds its own per-row forms. --}}
        <form method="POST" action="{{ route('admin.customers.bulk') }}" id="customer-bulk">
            @csrf
            <input type="hidden" name="q" value="{{ request('q') }}">
            <input type="hidden" name="filter_classification" value="{{ request('classification') }}">
            {{-- Hidden until a customer is ticked (public/js/app.js); kept open after a failed change. --}}
            <details class="card bulk-panel" data-bulk-panel @if ($errors->has('bulk') || $errors->has('ids')) open data-bulk-errors @else hidden @endif>
                <summary>{{ __('admin.customers.bulk') }} <span class="muted small" data-selected-count></span></summary>
                <p class="muted small">{{ __('admin.customers.bulk_hint') }}</p>
                <div class="bulk-grid">
                    <div class="field">
                        <label for="bulk-classification">{{ __('admin.customers.classification') }}</label>
                        <select id="bulk-classification" name="classification">
                            <option value="">{{ __('admin.customers.bulk_unchanged') }}</option>
                            @foreach ($classes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk-active">{{ __('admin.customers.bulk_active_label') }}</label>
                        <select id="bulk-active" name="is_active">
                            <option value="">{{ __('admin.customers.bulk_unchanged') }}</option>
                            <option value="1">{{ __('admin.customers.bulk_activate') }}</option>
                            <option value="0">{{ __('admin.customers.bulk_deactivate') }}</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk-mfa">{{ __('admin.customers.bulk_mfa_label') }}</label>
                        <select id="bulk-mfa" name="mfa_enabled">
                            <option value="">{{ __('admin.customers.bulk_unchanged') }}</option>
                            <option value="1">{{ __('admin.customers.bulk_mfa_on') }}</option>
                            <option value="0">{{ __('admin.customers.bulk_mfa_off') }}</option>
                        </select>
                    </div>
                </div>
                <fieldset class="bulk-scope">
                    <label class="check"><input type="radio" name="scope" value="selected" checked> <span>{{ __('admin.customers.bulk_selected') }} <span class="muted" data-selected-count></span></span></label>
                    <label class="check"><input type="radio" name="scope" value="all"> <span>{{ trans_choice('admin.customers.bulk_all', $customers->total(), ['count' => $customers->total()]) }}</span></label>
                </fieldset>
                <div class="actions">
                    {{-- Delete first shows how many customers and tickets would go (confirm-delete view). --}}
                    <button class="btn btn-danger" type="submit" name="action" value="delete">{{ __('admin.customers.bulk_delete') }}</button>
                    <button class="btn" type="submit" name="action" value="update">{{ __('admin.customers.bulk_apply') }}</button>
                </div>
            </details>
        </form>
    @endif

    <div class="table-wrap">
        <table class="admin-table compact slim-rows">
            <thead><tr>
                <th class="num"><input type="checkbox" data-select-all aria-label="{{ __('admin.customers.select_all') }}"></th>
                <th>{{ __('admin.name') }}</th><th>{{ __('admin.customers.classification') }}</th>
                <th class="num">{{ __('admin.customers.tickets') }}</th><th>{{ __('admin.customers.login') }}</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($customers as $customer)
                    <tr @class(['inactive' => ! $customer->is_active])>
                        <td class="num"><input type="checkbox" name="ids[]" value="{{ $customer->id }}" form="customer-bulk" data-select-item
                                               aria-label="{{ __('admin.customers.select', ['email' => $customer->email]) }}"></td>
                        <td class="cell-person"><span class="person-name">{{ $customer->name }}</span> <span class="muted small">{{ $customer->email }}</span></td>
                        <td>
                            <form method="POST" action="{{ route('admin.customers.classify', $customer) }}" class="inline">
                                @csrf @method('PATCH')
                                <select class="select-sm" name="classification" data-autosubmit aria-label="{{ __('admin.customers.classification') }}: {{ $customer->email }}">
                                    @foreach ($classes as $value => $label)
                                        <option value="{{ $value }}" @selected($customer->classification->value === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <noscript><button class="btn btn-sm btn-secondary" type="submit">{{ __('admin.save') }}</button></noscript>
                            </form>
                        </td>
                        <td class="num"><a href="{{ route('tickets.index', ['filter' => 'all', 'state' => 'all', 'q' => $customer->email]) }}">{{ $customer->customer_tickets_count }}</a></td>
                        <td class="small">{{ $customer->password ? __('admin.yes') : __('admin.no') }}@unless ($customer->is_active) · {{ __('admin.inactive') }}@endunless</td>
                        <td class="row-actions"><a href="{{ route('admin.customers.edit', $customer) }}">{{ __('admin.edit') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('admin.customers.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $customers->links() }}
@endsection
