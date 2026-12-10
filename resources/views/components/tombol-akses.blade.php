@props(['class' => 'btn btn-public-outline btn-sm rounded-pill px-4'])

@auth
    @if (auth()->user()->isPenghuni())
        <a href="{{ route('penghuni.dashboard') }}" {{ $attributes->merge(['class' => $class]) }}>Portal Penghuni</a>
    @elseif (auth()->user()->isPengelola())
        <a href="{{ route('pengelola.dashboard') }}" {{ $attributes->merge(['class' => $class]) }}>Dashboard Pengelola</a>
    @endif
@else
    <a href="{{ route('login') }}" {{ $attributes->merge(['class' => $class]) }}>Login</a>
@endauth
