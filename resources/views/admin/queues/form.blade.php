@extends('admin.layout')

@section('title', __('admin.nav.queues'))

@section('admin')
    <h1>{{ $queue->exists ? $queue->name : ($path ? __('admin.queues.new_sub') : __('admin.queues.new')) }}</h1>
    @if ($path)
        <p class="queue-path">
            <span>{{ __('admin.queues.inside') }}</span>
            @foreach ($path as $ancestor)
                <span><a href="{{ route('admin.queues.edit', $ancestor) }}">{{ $ancestor->icon }} {{ $ancestor->name }}</a></span>
            @endforeach
            @if ($queue->exists)<span>{{ $queue->name }}</span>@endif
        </p>
    @endif
    @if ($subQueues->isNotEmpty())
        <p class="queue-path">
            <span>{{ __('admin.queues.contains') }}</span>
            @foreach ($subQueues as $sub)
                <a class="chip" href="{{ route('admin.queues.edit', $sub) }}">{{ $sub->icon }} {{ $sub->name }}</a>
            @endforeach
            @if ($queue->exists)
                <a href="{{ route('admin.queues.create', ['parent' => $queue->id]) }}">＋ {{ __('admin.queues.add_sub') }}</a>
            @endif
        </p>
    @elseif ($queue->exists)
        <p class="queue-path"><a href="{{ route('admin.queues.create', ['parent' => $queue->id]) }}">＋ {{ __('admin.queues.add_sub') }}</a></p>
    @endif

    @php
        $mapped = array_map('intval', (array) old('groups', $queue->groups?->pluck('id')->all() ?? []));
        $alerts = array_map('intval', (array) old('alerts', $queue->groups?->filter(fn ($g) => $g->pivot->receives_alerts)->pluck('id')->all() ?? []));
    @endphp

    <form method="POST" class="admin-form"
          action="{{ $queue->exists ? route('admin.queues.update', $queue) : route('admin.queues.store') }}">
        @csrf
        @if ($queue->exists) @method('PUT') @endif

        <section class="card">
            <div class="grid-2">
                <x-form.input name="name" :label="__('admin.name')" :value="$queue->name" required maxlength="80" />
                <x-form.input name="icon" :label="__('admin.icon')" :value="$queue->icon" maxlength="8" :hint="__('admin.icon_hint')" />
                <x-form.select name="parent_id" :label="__('admin.queues.parent')" :value="$queue->parent_id" :placeholder="__('admin.queues.top_level')"
                               :options="$parents->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all()" />
                <x-form.input name="position" type="number" min="0" :label="__('admin.position')" :value="$queue->position" />
                <x-form.select name="signature_id" :label="__('admin.queues.signature')" :value="$queue->signature_id" :placeholder="__('admin.queues.no_signature')" :options="$signatures->all()" />
                <x-form.select name="send_mail_account_id" :label="__('admin.queues.send_account')" :value="$queue->send_mail_account_id"
                               :placeholder="__('admin.queues.default_sender')" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->name.' <'.$a->email.'>'])->all()"
                               :hint="__('admin.queues.send_account_hint')" />
            </div>
            <x-form.textarea name="description" :label="__('admin.queues.description')" :value="$queue->description" rows="3" maxlength="1000" :hint="__('admin.queues.description_hint')" />
            <x-form.checkbox name="alert_on_new" :label="__('admin.queues.alert_on_new')" :checked="$queue->alert_on_new" :hint="__('admin.queues.alert_hint')" />
            <x-form.select name="alert_template_id" :label="__('admin.queues.alert_template')" :value="$queue->alert_template_id"
                           :placeholder="__('admin.queues.alert_template_default')" :options="$templates->all()" :hint="__('admin.queues.alert_template_hint')" />
            <x-form.select name="sla_id" :label="__('admin.queues.sla')" :value="$queue->sla_id"
                           :placeholder="__('tickets.sla.none')" :options="$slas->all()" :hint="__('admin.queues.sla_hint')" />
            <x-form.select name="auto_reply_template_id" :label="__('admin.queues.auto_reply_template')" :value="$queue->auto_reply_template_id"
                           :placeholder="__('admin.queues.auto_reply_none')" :options="$templates->all()" :hint="__('admin.queues.auto_reply_hint')" />
            <x-form.checkbox name="portal_enabled" :label="__('admin.queues.portal_enabled')" :checked="$queue->portal_enabled" :hint="__('admin.queues.portal_enabled_hint')" />
        </section>

        <section class="card">
            <h2>{{ __('admin.queues.headers') }}</h2>
            <p class="muted small">{{ __('admin.queues.headers_intro') }}</p>
            @if ($inheritedHeaders)
                <div class="inherited-headers">
                    <p class="small"><strong>{{ __('admin.queues.headers_inherited') }}</strong></p>
                    <ul class="plain-list small">
                        @foreach ($inheritedHeaders as $header)
                            <li><code>{{ $header['name'] }}: {{ $header['value'] }}</code> <span class="muted">· {{ __('admin.queues.headers_from', ['queue' => $header['queue']]) }}</span></li>
                        @endforeach
                    </ul>
                    <p class="muted small">{{ __('admin.queues.headers_override') }}</p>
                </div>
            @endif
            <x-form.textarea name="mail_headers" :label="__('admin.queues.headers_label')" rows="4" class="mono"
                             :value="\App\Support\MailHeaders::toText($queue->mail_headers)" :placeholder="'X-Department: Support'.PHP_EOL.'X-Helpdesk-Queue: {'.'{queue.name}}'"
                             :hint="__('admin.queues.headers_hint')" />
            @include('admin._placeholders')
        </section>

        <section class="card">
            <h2>{{ __('admin.queues.groups') }}</h2>
            <p class="muted small">{{ __('admin.queues.groups_hint') }}</p>
            @forelse ($groups as $group)
                <div class="check-row">
                    <label class="check"><input type="checkbox" name="groups[]" value="{{ $group->id }}" @checked(in_array($group->id, $mapped, true))> <span>{{ $group->icon }} {{ $group->name }}</span></label>
                    <label class="check small muted"><input type="checkbox" name="alerts[]" value="{{ $group->id }}" @checked(in_array($group->id, $alerts, true))> <span>{{ __('admin.groups.alerts') }}</span></label>
                </div>
            @empty
                <p class="muted">{{ __('admin.queues.no_groups') }}</p>
            @endforelse
        </section>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.queues.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
