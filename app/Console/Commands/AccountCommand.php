<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates the single Filament account, or updates it (decision 0014).
 *
 * The password is only typed interactively: it never lands in .env or in the shell history.
 */
#[Signature('app:account')]
#[Description('Create the single Filament account, or change its name, e-mail and password')]
class AccountCommand extends Command
{
    public function handle(): int
    {
        $users = User::query()->orderBy('id')->get();

        if ($users->count() > 1) {
            $this->error('Plusieurs comptes existent alors que JobBrew n\'en prévoit qu\'un. Supprimez les comptes en trop avant de continuer.');

            return self::FAILURE;
        }

        $user = $users->first();

        $this->info($user === null
            ? 'Création du compte JobBrew.'
            : "Modification du compte {$user->email}.");

        $name = text(
            label: 'Nom affiché',
            default: $user->name ?? '',
            required: true,
        );

        $email = text(
            label: 'Adresse e-mail de connexion',
            default: $user->email ?? '',
            required: true,
            validate: fn (string $value): ?string => filter_var($value, FILTER_VALIDATE_EMAIL) === false
                ? 'Adresse e-mail invalide.'
                : null,
        );

        $password = password(
            label: 'Mot de passe (12 caractères minimum, avec majuscules, minuscules et chiffres)',
            required: true,
            validate: fn (string $value): ?string => $this->passwordError($value),
        );

        $confirmation = password(
            label: 'Confirmez le mot de passe',
            required: true,
        );

        if ($password !== $confirmation) {
            $this->error('Les deux mots de passe ne correspondent pas. Rien n\'a été modifié.');

            return self::FAILURE;
        }

        $user ??= new User;
        $user->fill([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ])->save();

        $this->info('Compte enregistré. Connexion : '.config('app.url'));

        return self::SUCCESS;
    }

    private function passwordError(string $value): ?string
    {
        $validator = Validator::make(
            ['password' => $value],
            ['password' => [Password::min(12)->letters()->mixedCase()->numbers()]],
        );

        return $validator->fails() ? $validator->errors()->first('password') : null;
    }
}
