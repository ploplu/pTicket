{{-- Signature for a reply or forward; preselected with the queue's signature. 0 = none. --}}
@if ($signatures->isNotEmpty())
    @php($default = (int) ($ticket->queue?->signature_id ?? 0))
    @php($chosen = (int) old('signature_id', $default))
    <div class="field inline-field">
        <label for="{{ $id }}">{{ __('tickets.signature') }}</label>
        <select id="{{ $id }}" name="signature_id">
            <option value="0" @selected($chosen === 0)>{{ __('tickets.signature_none') }}</option>
            @foreach ($signatures as $signatureId => $signatureName)
                <option value="{{ $signatureId }}" @selected($chosen === (int) $signatureId)>
                    {{ $signatureName }}@if ((int) $signatureId === $default) ({{ __('tickets.signature_queue_default') }})@endif
                </option>
            @endforeach
        </select>
    </div>
@endif
