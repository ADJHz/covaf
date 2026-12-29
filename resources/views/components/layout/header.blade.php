@props(['title' => 'Panel'])

<div
    id="app-header"
    class="app-header-mount"
    data-title="{{ $title }}"
    data-user-name="{{ auth()->check() ? auth()->user()->name : '' }}"
    data-user-email="{{ auth()->check() ? auth()->user()->email : '' }}"
    data-user-id="{{ auth()->check() ? auth()->user()->id : '' }}"
    data-user-avatar="{{ auth()->check() && auth()->user()->avatar_path ? asset('storage/'.auth()->user()->avatar_path) : '' }}"
></div>
