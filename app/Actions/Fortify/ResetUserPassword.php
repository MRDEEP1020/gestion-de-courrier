<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Valide et réinitialise le mot de passe oublié d'un utilisateur.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        // Fait repartir le délai d'expiration à partir du mot de passe choisi.
        $user->forceFill([
            'password' => $input['password'],
            'mot_de_passe_change_le' => now(),
        ])->save();
    }
}
