{{-- Invisible captcha for a public form ($captchaForm: request, login or password); see ProofOfWork. --}}
@if (app(\App\Support\Captcha\ProofOfWork::class)->enabledFor($captchaForm))
    <input type="hidden" name="{{ \App\Support\Captcha\ProofOfWork::FIELD }}" value=""
           data-captcha="{{ route('captcha') }}"
           data-worker="{{ asset('js/captcha-worker.js') }}?v={{ @filemtime(public_path('js/captcha-worker.js')) }}"
           data-working="{{ __('account.captcha_working') }}">
    <noscript><div class="alert alert-error small">{{ __('account.captcha_noscript') }}</div></noscript>
@endif
@error(\App\Support\Captcha\ProofOfWork::FIELD)<div class="alert alert-error small" role="alert">{{ $message }}</div>@enderror
