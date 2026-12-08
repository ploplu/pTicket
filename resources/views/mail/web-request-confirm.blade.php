{{ __('landing.confirm_mail.greeting', ['name' => $name]) }}

{{ __('landing.confirm_mail.intro', ['subject' => $subject]) }}

{!! $url !!}

{{ __('landing.confirm_mail.expires', ['hours' => $hours]) }}

{{ __('landing.confirm_mail.ignore') }}
