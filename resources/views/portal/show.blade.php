@extends('layouts.base')

@section('title', $ticket->subject)
@section('container-class', 'container-narrow')

@section('content')
    @if ($signedIn)
        <p class="small"><a href="{{ route('portal.index') }}">← {{ __('portal.my_tickets') }}</a></p>
    @endif

    <div class="ticket-header">
        <div class="muted small">{{ $ticket->number }}</div>
        <h1>{{ $ticket->subject }}</h1>
        @include('tickets._badge', ['status' => $ticket->status])
    </div>

    <section aria-label="{{ __('portal.conversation') }}">
        @foreach ($ticket->articles as $article)
            @php($mine = $article->type === 'inbound')
            <article class="article {{ $mine ? 'article-customer' : 'article-'.$article->type }}">
                <header class="article-head">
                    <strong>{{ $mine ? __('portal.you') : __('portal.support') }}</strong>
                    <time class="muted small" datetime="{{ $article->created_at->toIso8601String() }}">{{ \App\Support\LocalTime::format($article->created_at) }}</time>
                </header>
                <div class="article-body">
                    @if ($article->is_html && $article->body_html)
                        <iframe class="mail-frame" src="{{ route('tickets.articles.body', [$ticket, $article]) }}"
                                sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                                title="{{ $article->subject }}" loading="lazy" referrerpolicy="no-referrer"></iframe>
                    @else
                        <div class="mail-text">{{ $article->body_text }}</div>
                    @endif
                </div>
                @if ($article->attachments->isNotEmpty())
                    <ul class="attachments">
                        @foreach ($article->attachments as $attachment)
                            <li><a href="{{ route('attachments.show', $attachment) }}">📎 {{ $attachment->filename }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @endforeach
    </section>

    <form class="card" method="POST" action="{{ route('portal.reply', $ticket) }}" enctype="multipart/form-data">
        @csrf
        <h2>{{ __('portal.reply_title') }}</h2>
        <div class="field">
            <label for="body" class="sr-only">{{ __('portal.reply_title') }}</label>
            <textarea id="body" name="body" rows="6" required placeholder="{{ __('portal.reply_placeholder') }}">{{ old('body') }}</textarea>
            @error('body')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="files">{{ __('portal.attach') }}</label>
            <input type="file" id="files" name="attachments[]" multiple>
            @error('attachments.*')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="actions"><button class="btn" type="submit">{{ __('portal.send') }}</button></div>
    </form>

    @inject('localLogin', 'App\Support\LocalLogin')
    @if (! $signedIn && ! $localLogin->customersAllowed())
        {{-- Sign-in with a password is switched off for customers: the magic link is the way in. --}}
    @elseif (! $signedIn && ! $customer->password)
        <section class="card">
            <h2>{{ __('portal.create_login_title') }}</h2>
            <p class="muted">{{ __('portal.create_login_text') }}</p>
            <form method="POST" action="{{ route('portal.login', $ticket) }}">
                @csrf
                <button class="btn btn-secondary" type="submit">{{ __('portal.create_login') }}</button>
            </form>
        </section>
    @elseif (! $signedIn)
        <p class="center small"><a href="{{ route('login') }}">{{ __('portal.sign_in') }}</a></p>
    @endif
@endsection
