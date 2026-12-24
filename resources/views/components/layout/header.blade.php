@props(['title' => 'Panel'])

<div
    id="app-header"
    data-title="{{ $title }}"
    data-user-name="{{ auth()->check() ? auth()->user()->name : '' }}"
    data-user-email="{{ auth()->check() ? auth()->user()->email : '' }}"
    data-user-id="{{ auth()->check() ? auth()->user()->id : '' }}"
></div>
