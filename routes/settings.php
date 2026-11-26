<?php

use App\Http\Controllers\RenouvelerMotDePasseController;
use App\Livewire\Settings\Appearance;
use App\Livewire\Settings\NotificationPreferences;
use App\Livewire\Settings\Profile;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', Profile::class)->name('profile.edit');
    Route::livewire('settings/notifications', NotificationPreferences::class)->name('notifications.edit');

    // Impose le renouvellement du mot de passe expiré ou jamais choisi.
    Route::get('mot-de-passe/renouveler', [RenouvelerMotDePasseController::class, 'afficher'])->name('mot-de-passe.renouveler');
    // Vérifie le mot de passe actuel, avec 6 essais par minute.
    Route::post('mot-de-passe/renouveler', [RenouvelerMotDePasseController::class, 'enregistrer'])
        ->middleware('throttle:6,1')->name('mot-de-passe.renouveler.enregistrer');
});

// Retire la page de sécurité et les clés d'accès avec la double authentification.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('settings/appearance', Appearance::class)->name('appearance.edit');
});
