{{-- With $insertTarget (one or more field ids, space-separated) the placeholders become buttons that insert into the field last used. --}}
<details class="placeholders small" @isset($open) open @endisset>
    <summary>{{ __('admin.placeholders') }}</summary>
    <ul class="plain-list placeholder-list">
        @foreach (\App\Support\Placeholders::NAMES as $placeholder)
            <li>
                @isset($insertTarget)
                    <button type="button" class="chip" data-insert="&#123;&#123;{{ $placeholder }}&#125;&#125;" data-insert-target="{{ $insertTarget }}"><code>&#123;&#123;{{ $placeholder }}&#125;&#125;</code></button>
                @else
                    <code>&#123;&#123;{{ $placeholder }}&#125;&#125;</code>
                @endisset
                <span class="muted">{{ __('admin.placeholder_labels')[$placeholder] ?? '' }}</span>
            </li>
        @endforeach
    </ul>
</details>
