<?php
/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */
?>
@extends('layouts/auth')
@section('title', __('socialauth::messages.unlink', ['provider' => $provider->title()]))
@section('content')
    <div class="p-4 sm:p-7">
        <h1 class="text-2xl font-bold text-gray-800 dark:text-white">{{ __('socialauth::messages.unlink', ['provider' => $provider->title()]) }}</h1>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">{{ __('socialauth::messages.unlink_description', ['provider' => $provider->title()]) }}</p>
        @include('shared.alerts')
        <form method="POST" action="{{ route('socialauth.unlink', $provider->name()) }}" class="mt-5 grid gap-y-4">
            @csrf
            @if ($needsPassword)
                <p id="unlink-password-help" class="text-sm text-gray-600 dark:text-gray-400">{{ __('socialauth::messages.unlink_password') }}</p>
                @include('shared.input', ['name' => 'current_password', 'type' => 'password', 'label' => __('global.password'), 'attributes' => ['autocomplete' => 'current-password', 'aria-describedby' => 'unlink-password-help']])
            @endif
            <button type="submit" class="btn-primary w-full">{{ __('socialauth::messages.unlink', ['provider' => $provider->title()]) }}</button>
        </form>
        <a href="{{ route('front.profile.index') }}" class="mt-4 block text-center text-sm text-primary hover:underline">{{ __('global.cancel') }}</a>
    </div>
@endsection
