@extends('layouts.base')

@section('title', __('tickets.create_title'))
@section('container-class', 'container-narrow')

@section('content')
    <h1>{{ __('tickets.create_title') }}</h1>

    <form class="card" method="POST" action="{{ route('tickets.store') }}" enctype="multipart/form-data">
        @csrf

        <fieldset class="format-switch">
            <legend class="sr-only">{{ __('tickets.source') }}</legend>
            <label><input type="radio" name="source" value="phone" @checked(old('source', 'phone') === 'phone')> {{ __('tickets.sources.phone') }}</label>
            <label><input type="radio" name="source" value="manual" @checked(old('source') === 'manual')> {{ __('tickets.sources.manual') }}</label>
        </fieldset>

        <div class="grid-2">
            <div class="field">
                <label for="customer_email">{{ __('tickets.customer_email') }}</label>
                <input type="email" id="customer_email" name="customer_email" value="{{ old('customer_email') }}" required>
                @error('customer_email')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="customer_name">{{ __('tickets.customer_name') }}</label>
                <input type="text" id="customer_name" name="customer_name" value="{{ old('customer_name') }}">
            </div>
        </div>

        <div class="field">
            <label for="subject">{{ __('tickets.subject') }}</label>
            <input type="text" id="subject" name="subject" value="{{ old('subject') }}" required maxlength="250">
            @error('subject')<div class="error">{{ $message }}</div>@enderror
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="queue_id">{{ __('tickets.queue') }}</label>
                <select id="queue_id" name="queue_id" required>
                    @foreach ($queues as $queue)
                        <option value="{{ $queue->id }}" @selected((int) old('queue_id') === $queue->id)>{{ str_repeat('· ', $queue->depth) }}{{ $queue->name }}</option>
                    @endforeach
                </select>
                @error('queue_id')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="type_id">{{ __('tickets.type_label') }}</label>
                <select id="type_id" name="type_id">
                    @foreach ($types as $type)
                        <option value="{{ $type->id }}" @selected((int) old('type_id', $types->firstWhere('is_default', true)?->id) === $type->id)>{{ $type->label() }}</option>
                    @endforeach
                </select>
                @error('type_id')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="priority">{{ __('tickets.priority') }}</label>
                <select id="priority" name="priority">
                    @foreach (__('tickets.priorities') as $value => $label)
                        <option value="{{ $value }}" @selected((int) old('priority', 3) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="owner_id">{{ __('tickets.owner') }}</label>
                <select id="owner_id" name="owner_id">
                    <option value="">{{ __('tickets.unassigned') }}</option>
                    @foreach ($owners as $owner)
                        <option value="{{ $owner->id }}" @selected((int) old('owner_id', auth()->id()) === $owner->id)>{{ $owner->name }}</option>
                    @endforeach
                </select>
                @error('owner_id')<div class="error">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="field">
            <span class="label">{{ __('tickets.description') }}</span>
            @include('tickets._editor', ['id' => 'create-body', 'format' => 'text'])
        </div>

        <div class="field">
            <label for="create-files">{{ __('tickets.attach') }}</label>
            <input type="file" id="create-files" name="attachments[]" multiple>
        </div>

        <div class="actions"><button class="btn" type="submit">{{ __('tickets.create') }}</button></div>
    </form>
@endsection
