@props(['status'])

<span {{ $attributes->merge(['class' => 'badge rounded-pill fw-medium ' . $status->badgeClass()]) }}>
    {{ $status->label() }}
</span>
