@extends('layouts.base')

@section('title', $ticket->number)
@section('container-class', 'container-wide')

@section('content')
    <div class="ticket-header">
        <div>
            <div class="muted small">{{ $ticket->number }} · @include('tickets._source', ['source' => $ticket->source]) @if ($ticket->type)· <span class="type-badge">{{ $ticket->type->label() }}</span> @endif· {{ __('tickets.created') }} {{ \App\Support\LocalTime::format($ticket->created_at) }}</div>
            <h1>{{ $ticket->subject }}</h1>
            <div>@include('tickets._badge', ['status' => $ticket->status]) @include('tickets._pending')
                <span class="muted small">{{ $ticket->customer?->name }} &lt;{{ $ticket->customer?->email }}&gt;@if ($ticket->customer?->organization) · 🏢 {{ $ticket->customer->organization->name }}@endif</span>
                @if ($ticket->tags->isNotEmpty())
                    <span class="tag-list">@include('tickets._tags', ['tags' => $ticket->tags])</span>
                @endif
            </div>
        </div>
        @if ($ticket->state()->value !== 'deleted')
            <div class="ticket-actions">
                <form method="POST" action="{{ route('tickets.follow', $ticket) }}">
                    @csrf
                    <button type="submit" @class(['btn', 'btn-secondary', 'is-following' => $following]) title="{{ __('notifications.follow_hint') }}">
                        {{ $following ? '★ '.__('notifications.following_button') : '☆ '.__('notifications.follow') }}
                    </button>
                </form>
                @if ($macros->isNotEmpty() && ! $ticket->merged_into_id)
                    @can('update', $ticket)
                        <details class="merge-menu macro-menu">
                            <summary class="btn btn-secondary">⚡ {{ __('tickets.macros.title') }}</summary>
                            <div class="merge-form card macro-list">
                                @foreach ($macros as $macro)
                                    <form method="POST" action="{{ route('tickets.macro', [$ticket, $macro]) }}">
                                        @csrf
                                        <button type="submit" class="btn-link">{{ $macro->label() }}</button>
                                    </form>
                                @endforeach
                            </div>
                        </details>
                    @endcan
                @endif
                @if (! $ticket->merged_into_id)
                    @can('update', $ticket)
                        <details class="merge-menu">
                            <summary class="btn btn-secondary">⤵ {{ __('tickets.merge.button') }}</summary>
                            <form method="POST" action="{{ route('tickets.merge', $ticket) }}" class="merge-form card" data-confirm="{{ __('tickets.merge.confirm', ['number' => $ticket->number]) }}">
                                @csrf
                                <label for="merge-target">{{ __('tickets.merge.into') }}</label>
                                <input id="merge-target" type="text" name="target" required maxlength="60" autocomplete="off" placeholder="{{ __('tickets.related_number') }}"
                                       data-ticket-suggest="{{ route('tickets.merge.suggest', $ticket) }}" data-empty-label="{{ __('tickets.related_no_match') }}">
                                <p class="hint">{{ __('tickets.merge.hint') }}</p>
                                <button type="submit" class="btn">{{ __('tickets.merge.submit') }}</button>
                            </form>
                        </details>
                    @endcan
                @endif
                @can('delete', $ticket)
                    {{-- Sets the status to "deleted"; that is final. --}}
                    <form method="POST" action="{{ route('tickets.destroy', $ticket) }}" data-confirm="{{ __('tickets.delete_confirm') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">🗑 {{ __('tickets.delete') }}</button>
                    </form>
                @endcan
            </div>
        @endif
    </div>

    @error('merge')<div class="alert alert-error">{{ $message }}</div>@enderror
    @if ($ticket->mergedInto)
        <div class="alert alert-warning">
            {{ __('tickets.merge.banner') }} <a href="{{ route('tickets.show', $ticket->mergedInto) }}">{{ $ticket->mergedInto->number }} – {{ $ticket->mergedInto->subject }}</a>
        </div>
    @endif

    <div class="ticket-layout">
        <section class="ticket-main" aria-label="{{ __('tickets.timeline') }}">
            @php($canSplit = $ticket->articles->count() > 1 && ! $ticket->merged_into_id && auth()->user()->can('update', $ticket))
            @foreach ($ticket->articles as $article)
                @include('tickets._article', ['article' => $article, 'canSplit' => $canSplit])
            @endforeach

            @if ($ticket->state()->value !== 'deleted' && auth()->user()->can('update', $ticket))
                <script type="application/json" id="text-modules">{!! json_encode($textModules, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
                @if ($faqArticles !== null)<script type="application/json" id="faq-articles">{!! json_encode($faqArticles, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>@endif
                <section class="card composer" id="composer">
                    <div class="tabs" role="tablist">
                        @if ($canSendMail)<button type="button" role="tab" data-tab="reply">{{ __('tickets.reply') }}</button>@endif
                        <button type="button" role="tab" data-tab="note">{{ __('tickets.note') }}</button>
                        @if ($canSendMail)<button type="button" role="tab" data-tab="forward">{{ __('tickets.forward') }}</button>@endif
                    </div>

                    @unless ($canSendMail)
                        <div class="alert alert-error" role="status">
                            {{ __('tickets.no_mail_account', ['queue' => $ticket->queue?->name ?? '–']) }}
                            @can('queue:write')
                                @if ($ticket->queue)<a href="{{ route('admin.queues.edit', $ticket->queue) }}">{{ __('tickets.set_mail_account') }}</a>@endif
                            @endcan
                        </div>
                    @endunless
                    @error('mail')<div class="alert alert-error">{{ $message }}</div>@enderror

                    {{-- Reply --}}
                    @if ($canSendMail)
                    <form method="POST" action="{{ route('tickets.reply', $ticket) }}" enctype="multipart/form-data" data-panel="reply">
                        @csrf
                        <h2 class="panel-title">{{ __('tickets.reply') }}</h2>
                        <div class="field">
                            <label for="reply-to">{{ __('tickets.to') }}</label>
                            <input type="text" id="reply-to" name="to" value="{{ old('to', $ticket->customer?->email) }}" required>
                            <div class="chip-row">
                                <button type="button" class="chip" data-add-recipients="{{ $ticket->customer?->email }}" data-target="#reply-to">+ {{ __('tickets.recipients_sender') }}</button>
                                @if ($team->isNotEmpty())
                                    <button type="button" class="chip" data-add-recipients="{{ $team->pluck('email')->implode(', ') }}" data-target="#reply-to">+ {{ __('tickets.recipients_team') }} ({{ $team->count() }})</button>
                                @endif
                                <button type="button" class="chip" data-toggle="#reply-ccbcc">{{ __('tickets.add_cc_bcc') }}</button>
                            </div>
                            @error('to')<div class="error">{{ $message }}</div>@enderror
                        </div>
                        <div class="grid-2" id="reply-ccbcc" @if (! old('cc') && ! old('bcc')) data-collapsed @endif>
                            <div class="field">
                                <label for="reply-cc">{{ __('tickets.cc') }}</label>
                                <input type="text" id="reply-cc" name="cc" value="{{ old('cc') }}">
                                @error('cc')<div class="error">{{ $message }}</div>@enderror
                            </div>
                            <div class="field">
                                <label for="reply-bcc">{{ __('tickets.bcc') }}</label>
                                <input type="text" id="reply-bcc" name="bcc" value="{{ old('bcc') }}">
                                @error('bcc')<div class="error">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="field">
                            <label for="reply-subject">{{ __('tickets.subject') }}</label>
                            <input type="text" id="reply-subject" name="subject" value="{{ old('subject', 'RE: '.$ticket->subject) }}" maxlength="250">
                        </div>
                        @include('tickets._editor', ['id' => 'reply-body', 'faqAnswers' => true])
                        @include('tickets._signature', ['id' => 'reply-signature'])
                        <label class="check"><input type="hidden" name="quote" value="0"><input type="checkbox" name="quote" value="1" checked> <span>{{ __('tickets.quote') }}</span></label>
                        <div class="field">
                            <label for="reply-files">{{ __('tickets.attach') }}</label>
                            <input type="file" id="reply-files" name="attachments[]" multiple>
                        </div>
                        <div class="actions actions-split">
                            <div class="field inline-field">
                                <label for="reply-status">{{ __('tickets.status_after') }}</label>
                                <select id="reply-status" name="status_id">
                                    <option value="">{{ __('tickets.keep_status') }}</option>
                                    @foreach ($statuses->where('state.value', '!=', 'deleted') as $status)
                                        <option value="{{ $status->id }}">{{ $status->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button class="btn" type="submit">{{ __('tickets.send') }}</button>
                        </div>
                    </form>
                    @endif

                    {{-- Internal note --}}
                    <form method="POST" action="{{ route('tickets.note', $ticket) }}" enctype="multipart/form-data" data-panel="note">
                        @csrf
                        <h2 class="panel-title">{{ __('tickets.note') }}</h2>
                        @include('tickets._editor', ['id' => 'note-body', 'format' => 'text'])
                        @php($colleagues = $owners->reject(fn ($u) => $u->id === auth()->id()))
                        @if ($colleagues->isNotEmpty())
                            <details class="mention-picker">
                                <summary>@ {{ __('notifications.mention') }}</summary>
                                <div class="check-row">
                                    @foreach ($colleagues as $colleague)
                                        <label class="check"><input type="checkbox" name="mention_ids[]" value="{{ $colleague->id }}"> <span>{{ $colleague->name }}</span></label>
                                    @endforeach
                                </div>
                                <p class="hint">{{ __('notifications.mention_hint') }}</p>
                            </details>
                        @endif
                        <div class="field">
                            <label for="note-files">{{ __('tickets.attach') }}</label>
                            <input type="file" id="note-files" name="attachments[]" multiple>
                        </div>
                        <div class="actions"><button class="btn" type="submit">{{ __('tickets.add_note') }}</button></div>
                    </form>

                    {{-- Forward --}}
                    @if ($canSendMail)
                    <form method="POST" action="{{ route('tickets.forward', $ticket) }}" enctype="multipart/form-data" data-panel="forward">
                        @csrf
                        <h2 class="panel-title">{{ __('tickets.forward') }}</h2>
                        <div class="grid-2">
                            <div class="field">
                                <label for="fw-to">{{ __('tickets.to') }}</label>
                                <input type="text" id="fw-to" name="to" required>
                            </div>
                            <div class="field">
                                <label for="fw-cc">{{ __('tickets.cc') }}</label>
                                <input type="text" id="fw-cc" name="cc">
                            </div>
                        </div>
                        @if ($mailArticles->isNotEmpty())
                            <div class="field">
                                <label for="fw-article">{{ __('tickets.forward_article') }}</label>
                                <select id="fw-article" name="article_id">
                                    @foreach ($mailArticles->reverse() as $mail)
                                        <option value="{{ $mail->id }}">{{ \App\Support\LocalTime::format($mail->created_at) }} — {{ \Illuminate\Support\Str::limit($mail->from, 50) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        @include('tickets._editor', ['id' => 'fw-body', 'faqAnswers' => true])
                        @include('tickets._signature', ['id' => 'fw-signature'])
                        <div class="actions"><button class="btn" type="submit">{{ __('tickets.forward_send') }}</button></div>
                    </form>
                    @endif
                </section>
            @endif
        </section>

        <aside class="ticket-side">
            @if ($slaClocks)
                <section class="card sla-panel" aria-labelledby="sla-title">
                    <h2 id="sla-title">⏱ {{ $ticket->sla->name }}</h2>
                    <ul class="plain-list">
                        @foreach ($slaClocks as $clock)
                            <li class="sla-row">
                                <span class="sla-metric">{{ __('tickets.sla.metrics.'.$clock['metric']) }} <span class="muted small">({{ __('tickets.sla.hours', ['n' => $clock['hours']]) }})</span></span>
                                @include('tickets._sla_badge', ['clock' => $clock])
                                <span class="muted small sla-due">{{ $clock['done'] ? __('tickets.sla.done_at', ['time' => \App\Support\LocalTime::format($clock['done'])]) : __('tickets.sla.due_at', ['time' => \App\Support\LocalTime::format($clock['due'])]) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($ticket->sla->comment)<p class="muted small">{{ $ticket->sla->comment }}</p>@endif
                </section>
            @endif
            <form class="card" method="POST" action="{{ route('tickets.update', $ticket) }}">
                @csrf
                @method('PATCH')
                <h2>{{ __('tickets.properties') }}</h2>
                {{-- Read-only without ticket:write. --}}
                <fieldset class="plain" @cannot('update', $ticket) disabled @endcannot>

                <div class="field">
                    <label for="p-status">{{ __('tickets.status') }}</label>
                    <select id="p-status" name="status_id">
                        @foreach ($statuses as $status)
                            <option value="{{ $status->id }}" @selected($status->id === $ticket->status_id)>{{ $status->name }}</option>
                        @endforeach
                    </select>
                    @if ($ticket->status->comment)<div class="hint">{{ $ticket->status->comment }}</div>@endif
                    @error('status_id')<div class="error">{{ $message }}</div>@enderror
                </div>
                @php($pendingIds = $statuses->where('state', \App\Enums\TicketState::Paused)->pluck('id')->implode('|'))
                @if ($pendingIds !== '')
                    <div class="field" data-show-when="status_id={{ $pendingIds }}">
                        <label for="p-pending">{{ __('tickets.pending.until') }}</label>
                        <input type="datetime-local" id="p-pending" name="pending_until" value="{{ old('pending_until', \App\Support\LocalTime::format($ticket->pending_until, 'Y-m-d\TH:i')) }}">
                        <div class="hint">{{ __('tickets.pending.hint') }}</div>
                        @error('pending_until')<div class="error">{{ $message }}</div>@enderror
                    </div>
                @endif
                <div class="field">
                    <label for="p-owner">{{ __('tickets.owner') }}</label>
                    <select id="p-owner" name="owner_id">
                        <option value="">{{ __('tickets.unassigned') }}</option>
                        @foreach ($owners as $owner)
                            <option value="{{ $owner->id }}" @selected($owner->id === $ticket->owner_id)>{{ $owner->name }}</option>
                        @endforeach
                    </select>
                    @error('owner_id')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="p-queue">{{ __('tickets.queue') }}</label>
                    <select id="p-queue" name="queue_id">
                        @unless ($ticket->queue_id)<option value="">—</option>@endunless
                        @foreach ($queues as $queue)
                            <option value="{{ $queue->id }}" @selected($queue->id === $ticket->queue_id)>{{ str_repeat('· ', $queue->depth) }}{{ $queue->name }}</option>
                        @endforeach
                    </select>
                    @error('queue_id')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="p-type">{{ __('tickets.type_label') }}</label>
                    <select id="p-type" name="type_id">
                        @unless ($ticket->type_id)<option value="">—</option>@endunless
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}" @selected($type->id === $ticket->type_id)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('type_id')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="p-tags">{{ __('tickets.tags') }}</label>
                    {{-- A comma-separated list; app.js turns it into removable chips with suggestions. --}}
                    <input type="text" id="p-tags" name="tags" value="{{ old('tags', $ticket->tags->pluck('name')->implode(', ')) }}"
                           list="tag-names" autocomplete="off" maxlength="2000" data-tag-input data-remove-label="{{ __('tickets.tag_remove') }}"
                           placeholder="{{ __('tickets.tags_placeholder') }}" aria-describedby="p-tags-hint">
                    <div class="hint" id="p-tags-hint">{{ __('tickets.tags_hint') }}</div>
                    <datalist id="tag-names">
                        @foreach ($tagNames as $name)<option value="{{ $name }}"></option>@endforeach
                    </datalist>
                    @error('tags')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="p-priority">{{ __('tickets.priority') }}</label>
                    <select id="p-priority" name="priority">
                        @foreach (__('tickets.priorities') as $value => $label)
                            <option value="{{ $value }}" @selected($value === $ticket->priority)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="p-sla">{{ __('tickets.sla.label') }}</label>
                    <select id="p-sla" name="sla">
                        <option value="queue" @selected(! $ticket->sla_manual)>{{ __('tickets.sla.from_queue', ['name' => $ticket->queue?->sla?->name ?? __('tickets.sla.none')]) }}</option>
                        <option value="none" @selected($ticket->sla_manual && ! $ticket->sla_id)>{{ __('tickets.sla.none') }}</option>
                        @foreach ($slas as $id => $name)
                            <option value="{{ $id }}" @selected($ticket->sla_manual && $ticket->sla_id === $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('sla')<div class="error">{{ $message }}</div>@enderror
                </div>

                @foreach ($fields as $field)
                    @php($value = old('fields.'.$field->id, $values[$field->id] ?? null))
                    <div class="field">
                        @if ($field->type === 'checkbox')
                            <input type="hidden" name="fields[{{ $field->id }}]" value="0">
                            <label class="check"><input type="checkbox" name="fields[{{ $field->id }}]" value="1" @checked($value)> <span>{{ $field->label }}</span></label>
                        @else
                            <label for="f-{{ $field->id }}">{{ $field->label }}@if ($field->required) *@endif</label>
                            @switch($field->type)
                                @case('textarea')
                                    <textarea id="f-{{ $field->id }}" name="fields[{{ $field->id }}]" rows="3">{{ $value }}</textarea>
                                    @break
                                @case('select')
                                    <select id="f-{{ $field->id }}" name="fields[{{ $field->id }}]">
                                        <option value=""></option>
                                        @foreach ((array) $field->options as $option)
                                            <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                    @break
                                @default
                                    <input id="f-{{ $field->id }}" name="fields[{{ $field->id }}]" value="{{ $value }}"
                                           type="{{ ['number' => 'number', 'date' => 'date'][$field->type] ?? 'text' }}" @if ($field->type === 'number') step="any" @endif>
                            @endswitch
                        @endif
                        @error('fields.'.$field->id)<div class="error">{{ $message }}</div>@enderror
                    </div>
                @endforeach

                </fieldset>
                @can('update', $ticket)
                    <div class="actions"><button class="btn" type="submit">{{ __('tickets.save_properties') }}</button></div>
                @endcan
            </form>


            <section class="card related" aria-labelledby="related-title">
                <h2 id="related-title">🔗 {{ __('tickets.related') }}</h2>
                @php($visibleRelated = $ticket->related->filter(fn ($r) => auth()->user()->can('view', $r)))
                @forelse ($visibleRelated as $other)
                    <div class="related-row">
                        <a href="{{ route('tickets.show', $other) }}"><span class="muted small">{{ $other->number }}</span> {{ $other->subject }}</a>
                        @include('tickets._badge', ['status' => $other->status])
                        @can('update', $ticket)
                            <form method="POST" action="{{ route('tickets.related.destroy', [$ticket, $other]) }}" class="inline">
                                @csrf @method('DELETE')
                                <button class="btn-link danger small" type="submit" title="{{ __('tickets.related_remove') }}" aria-label="{{ __('tickets.related_remove') }}: {{ $other->number }}">✕</button>
                            </form>
                        @endcan
                    </div>
                @empty
                    <p class="muted small">{{ __('tickets.related_none') }}</p>
                @endforelse
                @can('update', $ticket)
                    <form method="POST" action="{{ route('tickets.related.store', $ticket) }}" class="related-add">
                        @csrf
                        <label class="sr-only" for="related-number">{{ __('tickets.related_number') }}</label>
                        <input id="related-number" type="text" name="related" maxlength="60" required autocomplete="off" placeholder="{{ __('tickets.related_number') }}" value="{{ old('related') }}"
                               data-ticket-suggest="{{ route('tickets.related.suggest', $ticket) }}" data-empty-label="{{ __('tickets.related_no_match') }}">
                        <button class="btn btn-secondary btn-sm" type="submit">{{ __('tickets.related_add') }}</button>
                    </form>
                    @error('related')<div class="error">{{ $message }}</div>@enderror
                @endcan
            </section>

            <details class="card history">
                <summary>{{ __('tickets.history') }} ({{ $ticket->history->count() }})</summary>
                @forelse ($ticket->history->reverse() as $entry)
                    @include('tickets._history_entry')
                @empty
                    <p class="muted small">{{ __('tickets.history_empty') }}</p>
                @endforelse
            </details>
        </aside>
    </div>
@endsection
