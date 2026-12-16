@php
    $amount = $amount ?? null;
    $formatted = $amount;
    if (is_string($amount) && preg_match('/^([0-9]+)(\.[0-9]+)?$/D', $amount, $parts)) {
        $formatted = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[1]).($parts[2] ?? '');
    }
@endphp
{{ $formatted ?? 'Unavailable' }}
