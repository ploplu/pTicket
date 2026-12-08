{{-- The ticket source as a one-letter badge; the full name is in the tooltip and for screen readers. --}}
<span class="source-badge source-{{ $source }}" title="{{ __('tickets.source') }}: {{ __('tickets.sources.'.$source) }}"><span aria-hidden="true">{{ __('tickets.source_letters.'.$source) }}</span><span class="sr-only">{{ __('tickets.sources.'.$source) }}</span></span>
