@extends('layouts.base')

@section('title', __('tickets.tickets'))
@section('container-class', 'container-wide')

@section('content')
    <form class="toolbar" method="GET" action="{{ route('tickets.index') }}">
        <input type="hidden" name="filter" value="{{ $params['filter'] }}">
        <label class="sr-only" for="q">{{ __('tickets.search') }}</label>
        <input type="search" id="q" name="q" value="{{ $params['q'] }}" placeholder="{{ __('tickets.search') }}" class="toolbar-search">
        <label class="sr-only" for="state">{{ __('tickets.state') }}</label>
        <select id="state" name="state" data-autosubmit>
            @foreach (__('tickets.states') as $key => $label)
                <option value="{{ $key }}" @selected($params['state'] === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @if ($tags->isNotEmpty() || $params['tag'] !== '')
            <label class="sr-only" for="tag">{{ __('tickets.tag') }}</label>
            <select id="tag" name="tag" data-autosubmit>
                <option value="">{{ __('tickets.all_tags') }}</option>
                @foreach ($tags as $tag)
                    <option value="{{ $tag->slug }}" @selected(\App\Models\Tag::slugFor($params['tag']) === $tag->slug)>{{ $tag->name }}</option>
                @endforeach
            </select>
        @endif
        <label class="sr-only" for="sort">{{ __('tickets.sort') }}</label>
        @php([$sortKey, $sortDir] = \App\Tickets\TicketFilters::sortOf($params['sort']))
        <select id="sort" name="sort" data-autosubmit>
            @foreach (__('tickets.sorts') as $key => $label)
                <option value="{{ $key }}" @selected($params['sort'] === $key)>{{ $label }}</option>
            @endforeach
            {{-- Sorted by a click on a column header. --}}
            @unless (array_key_exists($params['sort'], __('tickets.sorts')))
                <option value="{{ $params['sort'] }}" selected>{{ $availableColumns[$sortKey] ?? $sortKey }} {{ $sortDir === 'asc' ? '▲' : '▼' }}</option>
            @endunless
        </select>
        <button class="btn btn-secondary" type="submit">{{ __('tickets.apply') }}</button>
        @can('export', \App\Models\Ticket::class)
            <details class="export-menu">
                <summary class="btn btn-secondary">⤓ {{ __('tickets.export.button') }}</summary>
                <div class="export-options card">
                    @php($exportQuery = array_filter(request()->only(['filter', 'state', 'q', 'tag', 'sort']), fn ($v) => $v !== null && $v !== ''))
                    @foreach (__('tickets.export.formats') as $format => $label)
                        <a href="{{ route('tickets.export', ['format' => $format] + $exportQuery) }}" download>{{ $label }}</a>
                    @endforeach
                    <p class="muted small">{{ __('tickets.export.hint') }}</p>
                </div>
            </details>
        @endcan
    </form>

    <form method="POST" action="{{ route('tickets.bulk') }}" id="bulk-form">
        @csrf

        {{-- Shown by app.js as soon as a ticket is checked (only with ticket:write). --}}
        @can('ticket:write')
        <details class="card bulk-panel" data-bulk-panel @unless ($errors->any()) hidden @endunless>
            <summary>{{ __('tickets.bulk') }} <span class="muted small" data-selected-count></span></summary>
            @error('ids')<div class="error">{{ $message }}</div>@enderror
            <div class="bulk-grid">
                <div class="field">
                    <label for="bulk-status">{{ __('tickets.status') }}</label>
                    <select id="bulk-status" name="status_id">
                        <option value="">{{ __('tickets.bulk_unchanged') }}</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->id }}">{{ $status->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="bulk-owner">{{ __('tickets.owner') }}</label>
                    <select id="bulk-owner" name="owner_id">
                        <option value="">{{ __('tickets.bulk_unchanged') }}</option>
                        <option value="none">{{ __('tickets.bulk_unassign') }}</option>
                        @foreach ($owners as $owner)
                            <option value="{{ $owner->id }}">{{ $owner->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="bulk-queue">{{ __('tickets.queue') }}</label>
                    <select id="bulk-queue" name="queue_id">
                        <option value="">{{ __('tickets.bulk_unchanged') }}</option>
                        @foreach ($queues as $queue)
                            <option value="{{ $queue->id }}">{{ str_repeat('· ', $queue->depth) }}{{ $queue->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="bulk-priority">{{ __('tickets.priority') }}</label>
                    <select id="bulk-priority" name="priority">
                        <option value="">{{ __('tickets.bulk_unchanged') }}</option>
                        @foreach (__('tickets.priorities') as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($fields->isNotEmpty())
                    <div class="field">
                        <label for="bulk-field">{{ __('tickets.bulk_field') }}</label>
                        <select id="bulk-field" name="field_id">
                            <option value="">{{ __('tickets.bulk_unchanged') }}</option>
                            @foreach ($fields as $field)
                                <option value="{{ $field->id }}">{{ $field->label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk-field-value">{{ __('tickets.bulk_value') }}</label>
                        <input type="text" id="bulk-field-value" name="field_value">
                    </div>
                @endif
                <div class="field">
                    <label for="bulk-add-tags">{{ __('tickets.bulk_add_tags') }}</label>
                    <input type="text" id="bulk-add-tags" name="add_tags" list="tag-names" autocomplete="off" placeholder="{{ __('tickets.tags_placeholder') }}">
                </div>
                @if ($tags->isNotEmpty())
                    <div class="field">
                        <label for="bulk-remove-tags">{{ __('tickets.bulk_remove_tags') }}</label>
                        <select id="bulk-remove-tags" name="remove_tags">
                            <option value="">{{ __('tickets.bulk_unchanged') }}</option>
                            @foreach ($tags as $tag)
                                <option value="{{ $tag->name }}">{{ $tag->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>
            <datalist id="tag-names">
                @foreach ($tagNames as $name)<option value="{{ $name }}"></option>@endforeach
            </datalist>
            <div class="actions"><button class="btn" type="submit">{{ __('tickets.apply') }}</button></div>
            @if ($macros->isNotEmpty())
                {{-- Or run a macro on the selected tickets instead of the fields above. --}}
                <div class="bulk-macro">
                    <label for="bulk-macro">⚡ {{ __('tickets.macros.title') }}</label>
                    <select id="bulk-macro" name="macro_id">
                        @foreach ($macros as $macro)<option value="{{ $macro->id }}">{{ $macro->label() }}</option>@endforeach
                    </select>
                    <button class="btn btn-secondary" type="submit" formaction="{{ route('tickets.macro.bulk') }}">{{ __('tickets.macros.run') }}</button>
                </div>
            @endif
        </details>
        @endcan

        @if ($tickets->isEmpty())
            <div class="card muted">{{ __('tickets.none_found') }}</div>
        @else
            {{-- Columns in the order the admins chose; the subject is always among them. --}}
            <div class="ticket-table">
                <div class="ticket-grid" role="table">
                    <div class="ticket-row ticket-head" role="row">
                        <span class="cell-check" role="columnheader"><input type="checkbox" data-select-all aria-label="{{ __('tickets.select_all') }}"></span>
                        @php($sortQuery = array_filter(['filter' => $params['filter'], 'state' => $params['state'], 'q' => $params['q'], 'tag' => $params['tag']], fn ($v) => $v !== null && $v !== ''))
                        @foreach ($columns as $column)
                            @php($sorted = $column === $sortKey)
                            <span @if ($column === 'subject') class="cell-subject" @endif role="columnheader" @if ($sorted) aria-sort="{{ $sortDir === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                @if (\App\Tickets\TicketFilters::sortable($column))
                                    <a @class(['sort-link', 'active' => $sorted]) href="{{ route('tickets.index', $sortQuery + ['sort' => \App\Tickets\TicketFilters::sortLink($column, $params['sort'])]) }}">{{ $availableColumns[$column] }}<span class="sort-arrow" aria-hidden="true">{{ $sorted ? ($sortDir === 'asc' ? '▲' : '▼') : '↕' }}</span></a>
                                @else
                                    {{ $availableColumns[$column] }}
                                @endif
                            </span>
                        @endforeach
                    </div>
                    @foreach ($tickets as $ticket)
                        @php($fieldValues = $ticket->fieldValues->pluck('value', 'custom_field_id'))
                        <div class="ticket-row prio-{{ $ticket->priority }}" role="row">
                            <span class="cell-check" role="cell"><input type="checkbox" name="ids[]" value="{{ $ticket->id }}" data-select-item aria-label="{{ $ticket->number }}"></span>
                            @foreach ($columns as $column)
                                @include('tickets._cell')
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </form>

    {{ $tickets->links() }}
@endsection
