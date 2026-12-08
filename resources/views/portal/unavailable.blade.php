@extends('layouts.base')

@section('title', __('portal.unavailable_title'))
@section('container-class', 'container-auth')

@section('content')
    <div class="card">
        <h1>{{ __('portal.unavailable_title') }}</h1>
        <p class="muted">{{ $reason }}</p>
        <p><a href="{{ route('login') }}">{{ __('portal.sign_in') }}</a></p>
    </div>
@endsection
