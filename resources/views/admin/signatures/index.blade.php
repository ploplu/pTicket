@extends('admin.layout')

@section('title', __('admin.nav.signatures'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.signatures') }}</h1>
        <a class="btn" href="{{ route('admin.signatures.create') }}">{{ __('admin.add') }}</a>
    </div>

    @forelse ($signatures as $signature)
        <div class="card list-card">
            <div class="list-card-head">
                <strong>{{ $signature->name }} @if ($signature->isHtml())<span class="badge">{{ __('admin.signatures.html') }}</span>@endif</strong>
                <span class="row-actions">
                    <a href="{{ route('admin.signatures.edit', $signature) }}">{{ __('admin.edit') }}</a>
                    <form method="POST" action="{{ route('admin.signatures.destroy', $signature) }}" class="inline" data-confirm="{{ __('admin.confirm_delete') }}">
                        @csrf @method('DELETE')
                        <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                    </form>
                </span>
            </div>
            <pre class="mail-text small">{{ $signature->plainText() }}</pre>
            <p class="muted small">{{ __('admin.signatures.used_by') }}: {{ $usage->get($signature->id)?->pluck('name')->join(', ') ?: __('admin.signatures.unused') }}</p>
        </div>
    @empty
        <p class="card muted">{{ __('admin.none_yet') }}</p>
    @endforelse
@endsection
