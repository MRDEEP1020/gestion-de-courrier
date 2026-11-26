{{-- Explique à l'utilisateur une page d'erreur : ce qui s'est passé, les causes probables et quoi faire. --}}
@props([
    'code',
    'titre',
    'message',
    'causes' => [],
    'conseils' => [],
    'icone' => 'exclamation-triangle',
    'ton' => '#B45309',
    'sidebar' => false,
    'reessayer' => false,
    'details' => null,
])
@php
    // Lit les erreurs partagées par le middleware web, comme dans la page 403.
    if (! app('view')->shared('errors')) {
        \Illuminate\Support\Facades\View::share('errors', new \Illuminate\Support\ViewErrorBag);
    }

    // Ne lève jamais d'exception, la session pouvant elle-même être en cause.
    $connecte = false;
    try {
        $connecte = auth()->check();
    } catch (\Throwable) {
    }

    $versAccueil = $connecte ? route('dashboard') : route('login');
    $libelleAccueil = $connecte ? __('Retour au tableau de bord') : __('Se connecter');
    $retour = url()->previous(url('/'));
    $ici = request()->isMethod('GET') ? request()->fullUrl() : null;
@endphp

@if ($sidebar && $connecte)
    <x-layouts::app.sidebar :title="$titre">
        <flux:main class="bg-brand-surface dark:bg-zinc-800">
            @include('errors.partials.corps')
        </flux:main>
    </x-layouts::app.sidebar>
@else
    <!DOCTYPE html>
    <html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
        <head>
            @include('partials.head', ['title' => $titre])
        </head>
        <body class="min-h-screen bg-brand-surface antialiased dark:bg-zinc-800">
            @include('errors.partials.corps')
        </body>
    </html>
@endif
