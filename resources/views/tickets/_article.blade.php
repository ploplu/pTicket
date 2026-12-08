<article class="article article-{{ $article->type }}" id="article-{{ $article->id }}">
    <header class="article-head">
        <div>
            <strong>{{ $article->auto_reply ? __('tickets.auto_reply') : __('tickets.type.'.$article->type) }}</strong>
            @if ($article->author)
                <span class="muted">· {{ $article->author->name }}</span>
            @endif
            @if ($article->type === 'outbound' && $article->send_status)
                <span class="send-status send-{{ $article->send_status }}">{{ __('tickets.send_status.'.$article->send_status) }}</span>
            @endif
        </div>
        <span class="article-tools">
            <time class="muted small" datetime="{{ $article->created_at->toIso8601String() }}">{{ \App\Support\LocalTime::format($article->created_at) }}</time>
            @if (($canSplit ?? false) && $article->ticket_id)
                <form method="POST" action="{{ route('tickets.split', [$article->ticket_id, $article->id]) }}" class="inline" data-confirm="{{ __('tickets.split.confirm') }}">
                    @csrf
                    <button type="submit" class="btn-link small" title="{{ __('tickets.split.hint') }}">⑂ {{ __('tickets.split.button') }}</button>
                </form>
            @endif
        </span>
    </header>

    @if (in_array($article->type, ['inbound', 'outbound'], true))
        <dl class="article-meta small">
            <dt>{{ __('tickets.from') }}</dt><dd>{{ $article->from }}</dd>
            @if ($article->to)<dt>{{ __('tickets.to') }}</dt><dd>{{ $article->to }}</dd>@endif
            @if ($article->cc)<dt>{{ __('tickets.cc') }}</dt><dd>{{ $article->cc }}</dd>@endif
            @if ($article->bcc)<dt>{{ __('tickets.bcc') }}</dt><dd>{{ $article->bcc }}</dd>@endif
        </dl>
    @endif

    @if ($article->send_status === 'failed')
        <div class="alert alert-error small">
            {{ $article->send_error }}
            @if ($canSendMail)
                <form method="POST" action="{{ route('tickets.articles.resend', [$ticket, $article]) }}" class="inline">
                    @csrf
                    <button class="btn-link" type="submit">{{ __('tickets.resend') }}</button>
                </form>
            @endif
        </div>
    @endif

    <div class="article-body">
        @if ($article->is_html && $article->body_html)
            @if ($article->hasRemoteImages())
                <div class="remote-images small">
                    <span class="muted">{{ __('tickets.remote_images') }}</span>
                    <button type="button" class="btn btn-secondary btn-sm" data-show-images="frame-{{ $article->id }}"
                            data-src="{{ route('tickets.articles.body', [$ticket, $article, 'images' => 1]) }}">🖼 {{ __('tickets.remote_images_show') }}</button>
                </div>
            @endif
            <iframe id="frame-{{ $article->id }}" class="mail-frame" src="{{ route('tickets.articles.body', [$ticket, $article]) }}"
                    sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                    title="{{ $article->subject }}" loading="lazy" referrerpolicy="no-referrer"></iframe>
        @else
            <div class="mail-text">{{ $article->body_text }}</div>
        @endif
    </div>

    @if ($article->attachments->isNotEmpty())
        <ul class="attachments">
            @foreach ($article->attachments as $attachment)
                <li><a href="{{ route('attachments.show', $attachment) }}">📎 {{ $attachment->filename }}</a>
                    <span class="muted small">{{ \Illuminate\Support\Number::fileSize($attachment->size) }}</span></li>
            @endforeach
        </ul>
    @endif
</article>
