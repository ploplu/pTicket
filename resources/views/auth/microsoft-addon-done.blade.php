@extends('layouts.base')

@section('title', __('account.microsoft_addon_title'))
@section('container-class', 'container-auth')

@section('content')
    <div class="card">
        <h1>{{ __('account.microsoft_addon_title') }}</h1>

        @if ($user)
            <div class="alert alert-success">{{ __('account.microsoft_addon_done', ['name' => $user->name]) }}</div>
        @else
            <div class="alert alert-error">{{ __('account.microsoft_addon_failed') }} {{ $error }}</div>
        @endif
    </div>
@endsection
