@extends('admin.layout')

@section('title', __('admin.nav.prefilter'))

@section('admin')
    <h1>{{ $rule->exists ? $rule->name : __('admin.prefilter.new') }}</h1>

    @php
        $fields = collect(\App\Models\PrefilterRule::FIELDS)->mapWithKeys(fn ($f) => [$f => __('admin.prefilter.fields.'.$f)])->all();
        $matchTypes = collect(\App\Models\PrefilterRule::MATCH_TYPES)->mapWithKeys(fn ($t) => [$t => __('admin.prefilter.types.'.$t)])->all();
        $queueOptions = $queues->mapWithKeys(fn ($q) => [$q->id => str_repeat('· ', $q->depth).$q->name])->all();
        $classifications = collect(\App\Enums\UserClassification::cases())->mapWithKeys(fn ($c) => [$c->value => __('admin.classifications.'.$c->value)])->all();

        // Stored rows plus empty ones to add more; an empty row is ignored on save.
        $conditions = array_values((array) old('conditions', $rule->conditionList()));
        $conditions = array_merge($conditions, array_fill(0, $rule->exists || old('conditions') ? 2 : 3, ['field' => '', 'type' => 'exact', 'pattern' => '']));

        // One slot per kind of action: a rule routes once, classifies once and adds tags.
        $byType = collect($rule->actionList())->keyBy('type');
        $route = $byType->has('trash') ? 'trash' : ($byType->has('queue') ? 'queue' : '');
    @endphp

    <form method="POST" class="admin-form"
          action="{{ $rule->exists ? route('admin.prefilter.update', $rule) : route('admin.prefilter.store') }}">
        @csrf
        @if ($rule->exists) @method('PUT') @endif

        <section class="card">
            <div class="grid-2">
                <x-form.input name="name" :label="__('admin.name')" :value="$rule->name" required maxlength="80" />
                <x-form.select name="mail_account_id" :label="__('admin.prefilter.account')" :value="$rule->mail_account_id"
                               :placeholder="__('admin.prefilter.all_accounts')" :options="$accounts->all()" />
            </div>
        </section>

        <section class="card">
            <h2>{{ __('admin.prefilter.when') }}</h2>
            <x-form.select name="match" :label="__('admin.prefilter.match')" :value="$rule->match_all === false ? 'any' : 'all'"
                           :options="['all' => __('admin.prefilter.matches.all'), 'any' => __('admin.prefilter.matches.any')]" />
            @error('conditions')<div class="error">{{ $message }}</div>@enderror
            @foreach ($conditions as $i => $condition)
                @php($p = "conditions[{$i}]")
                <div class="row-grid">
                    <div class="stack-tight">
                        <select name="{{ $p }}[field]" aria-label="{{ __('admin.prefilter.field') }}">
                            <option value="">–</option>
                            @foreach ($fields as $value => $label)
                                <option value="{{ $value }}" @selected(($condition['field'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="{{ $p }}[header]" value="{{ $condition['header'] ?? '' }}" maxlength="100" placeholder="{{ __('admin.prefilter.header_name') }}: X-Mailer"
                               aria-label="{{ __('admin.prefilter.header_name') }}" data-show-when="{{ $p }}[field]=header">
                    </div>
                    <select name="{{ $p }}[type]" aria-label="{{ __('admin.prefilter.match_type') }}">
                        @foreach ($matchTypes as $value => $label)
                            <option value="{{ $value }}" @selected(($condition['type'] ?? 'exact') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="{{ $p }}[pattern]" value="{{ $condition['pattern'] ?? '' }}" maxlength="255" aria-label="{{ __('admin.prefilter.pattern') }}">
                </div>
                @foreach (['header', 'pattern'] as $key)
                    @error("conditions.{$i}.{$key}")<div class="error">{{ $message }}</div>@enderror
                @endforeach
            @endforeach
            <p class="muted small">{{ __('admin.prefilter.conditions_hint') }} {{ __('admin.prefilter.pattern_hint') }}</p>
        </section>

        <section class="card">
            <h2>{{ __('admin.prefilter.then') }}</h2>
            <p class="muted small">{{ __('admin.prefilter.actions_hint') }}</p>
            @error('actions')<div class="error">{{ $message }}</div>@enderror
            <div class="grid-2">
                <x-form.select name="route" :label="__('admin.prefilter.route')" :value="$route" :placeholder="__('admin.prefilter.routes.none')"
                               :options="['queue' => __('admin.prefilter.routes.queue'), 'trash' => __('admin.prefilter.routes.trash')]" />
                <div data-show-when="route=queue">
                    <x-form.select name="queue_id" :label="__('admin.prefilter.target_queue')" :value="$byType->get('queue')['queue_id'] ?? null"
                                   :placeholder="'–'" :options="$queueOptions" />
                </div>
            </div>
            <x-form.select name="classification" :label="__('admin.prefilter.classify')" :value="$byType->get('classify')['classification'] ?? null"
                           :placeholder="__('admin.prefilter.classify_none')" :options="$classifications" />
            <div class="field">
                <label for="f-tags">{{ __('admin.prefilter.add_tags') }}</label>
                <input type="text" id="f-tags" name="tags" value="{{ old('tags', implode(', ', (array) ($byType->get('tag')['tags'] ?? []))) }}" list="tag-names" autocomplete="off"
                       maxlength="2000" data-tag-input data-remove-label="{{ __('tickets.tag_remove') }}" placeholder="{{ __('tickets.tags_placeholder') }}">
                @error('tags')<div class="error">{{ $message }}</div>@enderror
            </div>
            <datalist id="tag-names">@foreach ($tagNames as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
        </section>

        <section class="card">
            <x-form.checkbox name="stop_processing" :label="__('admin.prefilter.stop')" :checked="$rule->exists ? $rule->stop_processing : true" :hint="__('admin.prefilter.stop_hint')" />
            <x-form.checkbox name="active" :label="__('admin.active')" :checked="$rule->exists ? $rule->active : true" />
        </section>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.prefilter.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
