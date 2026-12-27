@extends('layouts.public')
@section('title', 'Not found — XR Radar')
@section('content')
    <section class="hero">
        <h1>This page is not in the public catalog.</h1>
        <p class="lede">The project may be hidden, unverified, private, or unknown. Return to the <a href="{{ route('directory') }}">directory</a>.</p>
    </section>
@endsection
