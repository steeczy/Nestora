@extends('layouts.base')

@section('body_class', 'nestora-public')

@section('body')
@include('publik.partials.navbar')

@if (session('error') || session('status'))
    <div class="container" style="padding-top:6.5rem">
        @if (session('error'))
            <div class="alert alert-danger mb-0" role="alert" style="font-size:.875rem">{{ session('error') }}</div>
        @endif
        @if (session('status'))
            <div class="alert alert-success mb-0" role="status" style="font-size:.875rem">{{ session('status') }}</div>
        @endif
    </div>
@endif

<main>
    @include('publik.partials.hero')
    @include('publik.partials.about')
    @include('publik.partials.rooms')
    @include('publik.partials.facilities')
    @include('publik.partials.location')
    @include('publik.partials.booking-steps')
    @include('publik.partials.faq')
</main>

@include('publik.partials.footer')
@include('publik.partials.whatsapp-float')
@endsection
