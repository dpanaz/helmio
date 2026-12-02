@php
    $current = (int) ($current ?? 1);
    $steps = [1 => 'About you', 2 => 'Link accounts', 3 => 'Choose a plan'];
@endphp
<nav aria-label="Setup progress">
    <ol class="setup-steps">
        @foreach ($steps as $number => $label)
            <li @class(['is-complete' => $number < $current]) @if ($number === $current) aria-current="step" @endif>
                <span class="setup-step-number">{{ $number < $current ? '✓' : $number }}</span>{{ $label }}
            </li>
        @endforeach
    </ol>
</nav>
