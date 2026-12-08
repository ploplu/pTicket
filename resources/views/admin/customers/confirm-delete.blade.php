@extends('admin.layout')

@section('title', __('admin.customers.bulk_delete_title'))

@section('admin')
    <h1>{{ __('admin.customers.bulk_delete_title') }}</h1>

    @if ($counts['customers'] === 0)
        <div class="alert alert-warning">{{ __('admin.customers.bulk_delete_nothing') }}</div>
        <div class="actions"><a class="btn btn-secondary" href="{{ route('admin.customers.index') }}">{{ __('admin.cancel') }}</a></div>
    @else
        <form method="POST" action="{{ route('admin.customers.bulk') }}" class="card admin-form-narrow">
            @csrf
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="confirmed" value="1">
            <input type="hidden" name="scope" value="{{ $data['scope'] }}">
            <input type="hidden" name="q" value="{{ $data['q'] ?? '' }}">
            <input type="hidden" name="filter_classification" value="{{ $data['filter_classification'] ?? '' }}">
            @foreach ($data['ids'] ?? [] as $id)
                <input type="hidden" name="ids[]" value="{{ $id }}">
            @endforeach

            <div class="alert alert-error">
                {{ __('admin.customers.bulk_delete_text', [
                    'customers' => trans_choice('admin.customers.customer_count', $counts['customers'], ['count' => $counts['customers']]),
                    'tickets' => trans_choice('admin.customers.ticket_count', $counts['tickets'], ['count' => $counts['tickets']]),
                ]) }}
            </div>
            <p class="muted small">{{ __('admin.customers.bulk_delete_hint') }}</p>

            <h2 class="small">{{ __('admin.customers.bulk_delete_list') }}</h2>
            <ul class="plain-list">
                @foreach ($preview as $customer)
                    <li><span class="person-name">{{ $customer->name }}</span> <span class="muted small">{{ $customer->email }} · {{ trans_choice('admin.customers.ticket_count', $customer->customer_tickets_count, ['count' => $customer->customer_tickets_count]) }}</span></li>
                @endforeach
                @if ($counts['customers'] > $preview->count())
                    <li class="muted small">{{ __('admin.customers.bulk_delete_more', ['count' => $counts['customers'] - $preview->count()]) }}</li>
                @endif
            </ul>

            <div class="actions">
                <a class="btn btn-secondary" href="{{ route('admin.customers.index', array_filter(['q' => $data['q'] ?? null, 'classification' => $data['filter_classification'] ?? null])) }}">{{ __('admin.cancel') }}</a>
                <button class="btn btn-danger" type="submit">{{ __('admin.customers.bulk_delete_confirm') }}</button>
            </div>
        </form>
    @endif
@endsection
