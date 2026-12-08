@php($order = ['requirements', 'database', 'site'])
<ol class="steps">
    @foreach ($order as $step)
        <li @class([
            'current' => $step === $current,
            'done' => array_search($step, $order) < array_search($current, $order),
        ])>{{ __('install.steps.'.$step) }}</li>
    @endforeach
</ol>
