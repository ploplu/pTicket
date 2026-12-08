{{-- One queue and, recursively, its sub-queues. Expects $queue plus the index view's $children, $counts, $totals, $inherited. --}}
@php
    $kids = $children->get($queue->id, collect());
    $own = (int) ($counts[$queue->id] ?? 0);
@endphp
<li role="treeitem" data-queue-id="{{ $queue->id }}" data-parent-id="{{ $queue->parent_id }}" @if ($kids->isNotEmpty()) aria-expanded="true" @endif>
    @if ($kids->isNotEmpty())
        <details open>
            <summary>@include('admin.queues._card')</summary>
            <ul role="group">
                @foreach ($kids as $child)
                    @include('admin.queues._node', ['queue' => $child])
                @endforeach
            </ul>
        </details>
    @else
        <div class="queue-leaf">@include('admin.queues._card')</div>
    @endif
</li>
