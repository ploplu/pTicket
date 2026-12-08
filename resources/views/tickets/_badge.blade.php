{{-- Status badge. Customers and visitors see the status name in their language (Administration → Languages); staff also get the status comment as a tooltip. --}}
@php($staff = (bool) auth()->user()?->isStaff())
@php($label = $staff ? $status->name : app(\App\Support\Translations::class)->content('status', $status->id, 'name', $status->name))
<span class="badge badge-{{ $status->state->value }}" data-color="{{ $status->color }}" @if ($staff && $status->comment) title="{{ $status->comment }}" @endif>{{ $label }}</span>
