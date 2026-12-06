@extends('layouts.base')

@section('body_class', 'nestora-public')

@section('body')
@include('publik.partials.navbar')

<main>
    @include('publik.partials.hero')
    @include('publik.partials.about')
    @include('publik.partials.rooms')
    @include('publik.partials.facilities')
    @include('publik.partials.booking-steps')
    @include('publik.partials.faq')
</main>

@include('publik.partials.footer')
@endsection
