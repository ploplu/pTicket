@extends('admin.layout')

@section('title', __('admin.nav.event_rules'))

@section('admin')
    <h1>{{ $rule->exists ? $rule->name : __('admin.events.new') }}</h1>

    @php
        $fields = collect(\App\Http\Controllers\Admin\EventRuleController::FIELDS)->mapWithKeys(fn ($f) => [$f => __('admin.events.fields.'.$f)])->all();
        $operators = collect(\App\Http\Controllers\Admin\EventRuleController::OPERATORS)->mapWithKeys(fn ($o) => [$o => __('admin.events.operators.'.$o)])->all();
        $types = collect(\App\Models\EventAction::TYPES)->mapWithKeys(fn ($t) => [$t => __('admin.events.types.'.$t)])->all();
        $queueOptions = $queues->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all();

        $conditions = old('conditions', (array) $rule->conditions);
        $conditions = array_values(array_merge($conditions, array_fill(0, 2, ['field' => '', 'operator' => 'equals', 'value' => ''])));

        $actions = old('actions', $rule->exists ? $rule->actions->map(fn ($a) => ['id' => $a->id, 'type' => $a->type]
            // A webhook's own content is edited in its own field, apart from the mail text.
            + ($a->type === 'webhook' ? ['webhook_body' => $a->config['body'] ?? ''] + collect((array) $a->config)->except(['secret', 'body'])->all() : collect((array) $a->config)->except('secret')->all())
            + ['has_secret' => filled($a->config['secret'] ?? null)])->all() : []);
        $actions = array_values(array_merge($actions, [['type' => '']]));
    @endphp

    <form method="POST" class="admin-form"
          action="{{ $rule->exists ? route('admin.event-rules.update', $rule) : route('admin.event-rules.store') }}">
        @csrf
        @if ($rule->exists) @method('PUT') @endif

        <section class="card">
            <div class="grid-2">
                <x-form.input name="name" :label="__('admin.name')" :value="$rule->name" required maxlength="80" />
                <x-form.select name="trigger" :label="__('admin.events.trigger')" :value="$rule->trigger"
                               :options="collect(\App\Models\EventRule::TRIGGERS)->mapWithKeys(fn ($t) => [$t => __('admin.events.triggers.'.$t)])->all()" />
                <x-form.input name="position" type="number" min="0" :label="__('admin.position')" :value="$rule->position ?? 0" :hint="__('admin.events.position_hint')" />
                <div data-show-when="trigger=ticket_idle">
                    <x-form.input name="hours" type="number" min="1" max="8760" :label="__('admin.events.idle_hours')" :value="$rule->hours" :hint="__('admin.events.idle_hours_hint')" />
                </div>
            </div>
            <p class="muted small" data-show-when="trigger=sla_warning|sla_breached|ticket_idle|pending_reached">{{ __('admin.events.time_hint') }}</p>
            <p class="muted small" data-show-when="trigger=ticket_updated|ticket_trashed">{{ __('admin.events.change_hint') }}</p>
            <x-form.checkbox name="active" :label="__('admin.active')" :checked="$rule->exists ? $rule->active : true" />
        </section>

        <section class="card">
            <h2>{{ __('admin.events.conditions') }}</h2>
            <p class="muted small">{{ __('admin.events.conditions_hint') }}</p>
            @foreach ($conditions as $i => $condition)
                <div class="row-grid">
                    <select name="conditions[{{ $i }}][field]" aria-label="{{ __('admin.events.field') }}">
                        <option value="">–</option>
                        @foreach ($fields as $value => $label)
                            <option value="{{ $value }}" @selected(($condition['field'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="conditions[{{ $i }}][operator]" aria-label="{{ __('admin.events.operator') }}">
                        @foreach ($operators as $value => $label)
                            <option value="{{ $value }}" @selected(($condition['operator'] ?? 'equals') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="conditions[{{ $i }}][value]" value="{{ $condition['value'] ?? '' }}" maxlength="255" aria-label="{{ __('admin.events.value') }}">
                </div>
            @endforeach
            <p class="muted small">{{ __('admin.events.values_hint') }}</p>
        </section>

        <section class="card">
            <h2>{{ __('admin.events.actions') }}</h2>
            <p class="muted small">{{ __('admin.events.actions_hint') }}</p>
            @foreach ($actions as $i => $action)
                @php($p = "actions[{$i}]")
                <fieldset class="action-box">
                    <legend class="sr-only">{{ __('admin.events.action') }} {{ $i + 1 }}</legend>
                    @if (! empty($action['id']))<input type="hidden" name="{{ $p }}[id]" value="{{ $action['id'] }}">@endif
                    <div class="field">
                        <label for="action-{{ $i }}-type">{{ __('admin.events.action') }} {{ $i + 1 }}</label>
                        <select id="action-{{ $i }}-type" name="{{ $p }}[type]">
                            <option value="">{{ empty($action['id']) ? __('admin.events.add_action') : __('admin.events.remove_action') }}</option>
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}" @selected(($action['type'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error("actions.{$i}.type")<div class="error">{{ $message }}</div>@enderror
                    </div>

                    <div data-show-when="{{ $p }}[type]=send_mail">
                        <div class="field"><label for="a{{ $i }}-to">{{ __('admin.events.to') }}</label>
                            <input id="a{{ $i }}-to" type="text" name="{{ $p }}[to]" value="{{ $action['to'] ?? '' }}" placeholder="team@example.com, &#123;&#123;customer.email&#125;&#125;"></div>
                        <div class="field"><label for="a{{ $i }}-template">{{ __('admin.events.template') }}</label>
                            <select id="a{{ $i }}-template" name="{{ $p }}[template_id]">
                                <option value="">{{ __('admin.events.template_none') }}</option>
                                @foreach ($templates as $id => $name)<option value="{{ $id }}" @selected((int) ($action['template_id'] ?? 0) === $id)>{{ $name }}</option>@endforeach
                            </select>
                            <div class="hint">{{ __('admin.events.template_hint') }} @can('template:write')<a href="{{ route('admin.templates.index') }}">{{ __('admin.events.template_manage') }}</a>@endcan</div></div>
                        <div data-show-when="{{ $p }}[template_id]=">
                            <div class="field"><label for="a{{ $i }}-subject">{{ __('tickets.subject') }}</label>
                                <input id="a{{ $i }}-subject" type="text" name="{{ $p }}[subject]" value="{{ $action['subject'] ?? '' }}"></div>
                            <div class="field"><label for="a{{ $i }}-body">{{ __('admin.events.body') }}</label>
                                <textarea id="a{{ $i }}-body" name="{{ $p }}[body]" rows="5">{{ $action['body'] ?? '' }}</textarea></div>
                        </div>
                        <p class="muted small">{{ __('admin.events.send_mail_hint') }}</p>
                    </div>
                    <div data-show-when="{{ $p }}[type]=webhook" class="grid-2">
                        <div class="field"><label for="a{{ $i }}-url">{{ __('admin.events.url') }}</label>
                            <input id="a{{ $i }}-url" type="url" name="{{ $p }}[url]" value="{{ $action['url'] ?? '' }}" placeholder="https://"></div>
                        <div class="field"><label for="a{{ $i }}-secret">{{ __('admin.events.secret') }}</label>
                            <input id="a{{ $i }}-secret" type="password" name="{{ $p }}[secret]" autocomplete="new-password">
                            <div class="hint">{{ ! empty($action['has_secret']) ? __('admin.secret_kept') : __('admin.events.secret_hint') }}</div></div>
                    </div>
                    <div data-show-when="{{ $p }}[type]=webhook">
                        <div class="grid-2">
                            <div class="field"><label for="a{{ $i }}-format">{{ __('admin.events.webhook_format') }}</label>
                                <select id="a{{ $i }}-format" name="{{ $p }}[format]">
                                    @foreach (['standard', 'custom'] as $format)
                                        <option value="{{ $format }}" @selected(($action['format'] ?? 'standard') === $format)>{{ __('admin.events.webhook_formats.'.$format) }}</option>
                                    @endforeach
                                </select></div>
                            <div class="field" data-show-when="{{ $p }}[format]=custom"><label for="a{{ $i }}-ctype">{{ __('admin.events.webhook_content_type') }}</label>
                                <select id="a{{ $i }}-ctype" name="{{ $p }}[content_type]">
                                    @foreach (['json', 'text'] as $ctype)
                                        <option value="{{ $ctype }}" @selected(($action['content_type'] ?? 'json') === $ctype)>{{ __('admin.events.webhook_content_types.'.$ctype) }}</option>
                                    @endforeach
                                </select></div>
                        </div>
                        <p class="muted small" data-show-when="{{ $p }}[format]=standard">{{ __('admin.events.webhook_standard_hint') }}</p>
                        <div class="field" data-show-when="{{ $p }}[format]=custom"><label for="a{{ $i }}-wbody">{{ __('admin.events.webhook_body') }}</label>
                            <textarea id="a{{ $i }}-wbody" name="{{ $p }}[webhook_body]" rows="7" class="mono" spellcheck="false" placeholder="{{ __('admin.events.webhook_body_example') }}">{{ $action['webhook_body'] ?? '' }}</textarea>
                            <div class="hint">{{ __('admin.events.webhook_body_hint') }}</div></div>
                    </div>
                    <div data-show-when="{{ $p }}[type]=set_status" class="field">
                        <label for="a{{ $i }}-status">{{ __('tickets.status') }}</label>
                        <select id="a{{ $i }}-status" name="{{ $p }}[status_id]">
                            @foreach ($statuses as $id => $name)<option value="{{ $id }}" @selected((int) ($action['status_id'] ?? 0) === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div data-show-when="{{ $p }}[type]=set_queue" class="field">
                        <label for="a{{ $i }}-queue">{{ __('tickets.queue') }}</label>
                        <select id="a{{ $i }}-queue" name="{{ $p }}[queue_id]">
                            @foreach ($queueOptions as $id => $name)<option value="{{ $id }}" @selected((int) ($action['queue_id'] ?? 0) === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div data-show-when="{{ $p }}[type]=add_tags|remove_tags" class="field">
                        <label for="a{{ $i }}-tags">{{ __('tickets.tags') }}</label>
                        <input id="a{{ $i }}-tags" type="text" name="{{ $p }}[tags]" value="{{ is_array($action['tags'] ?? null) ? implode(', ', $action['tags']) : ($action['tags'] ?? '') }}"
                               list="tag-names" autocomplete="off" maxlength="2000" data-tag-input data-remove-label="{{ __('tickets.tag_remove') }}" placeholder="{{ __('tickets.tags_placeholder') }}">
                    </div>
                    <div data-show-when="{{ $p }}[type]=set_type" class="field">
                        <label for="a{{ $i }}-ttype">{{ __('tickets.type_label') }}</label>
                        <select id="a{{ $i }}-ttype" name="{{ $p }}[type_id]">
                            @foreach ($ticketTypes as $ticketType)<option value="{{ $ticketType->id }}" @selected((int) ($action['type_id'] ?? 0) === $ticketType->id)>{{ $ticketType->label() }}</option>@endforeach
                        </select>
                    </div>
                    <div data-show-when="{{ $p }}[type]=set_priority" class="field">
                        <label for="a{{ $i }}-priority">{{ __('tickets.priority') }}</label>
                        <select id="a{{ $i }}-priority" name="{{ $p }}[priority]">
                            @foreach (__('tickets.priorities') as $value => $label)<option value="{{ $value }}" @selected((int) ($action['priority'] ?? 3) === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                </fieldset>
            @endforeach
            @include('admin._placeholders')
            <datalist id="tag-names">@foreach ($tagNames as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
        </section>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.event-rules.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
