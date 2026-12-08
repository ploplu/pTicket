@extends('admin.layout')

@section('title', __('admin.nav.signatures'))

@section('admin')
    <h1>{{ $signature->exists ? $signature->name : __('admin.signatures.new') }}</h1>

    <form method="POST" class="card admin-form-narrow"
          action="{{ $signature->exists ? route('admin.signatures.update', $signature) : route('admin.signatures.store') }}">
        @csrf
        @if ($signature->exists) @method('PUT') @endif

        <x-form.input name="name" :label="__('admin.name')" :value="$signature->name" required maxlength="80" />
        <div class="field">
            <label for="signature-body" aria-hidden="true">{{ __('admin.signatures.body') }}</label>
            @include('tickets._editor', [
                'id' => 'signature-body',
                'format' => $signature->exists ? $signature->format : 'html',
                'editorValue' => $signature->body,
                'editorRows' => 8,
                'editorLabel' => __('admin.signatures.body'),
                'editorImages' => true,
                'editorCode' => true,
            ])
            <div class="hint">{{ __('admin.signatures.format_hint') }}</div>
        </div>
        @include('admin._placeholders')

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('admin.signatures.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
