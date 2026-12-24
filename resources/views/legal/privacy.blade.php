@extends('layouts.app')

@section('title', __('privacy.title'))

@section('content')
    <article class="panel stack">
        <h1>{{ __('privacy.title') }}</h1>
        @if(config('commerce.guest_mode'))
            <p>{{ __('privacy.showcase') }}</p>
        @endif
        @foreach(config('commerce.guest_mode') ? ['visitor', 'admin', 'sharing', 'contact'] : ['visitor', 'member', 'sharing', 'contact'] as $section)
            <h2>{{ __("privacy.{$section}_title") }}</h2>
            <p>{{ __("privacy.{$section}_body", ['days' => config('commerce.guest_data_retention_days'), 'minutes' => config('session.lifetime')]) }}</p>
        @endforeach
        <a href="https://github.com/Honguan/CoverShopping/issues">github.com/Honguan/CoverShopping</a>
    </article>
@endsection
