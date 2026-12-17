<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Makes a user from the terminal: the first admin of a new installation,
 * since nobody can log in yet to make one from the page.
 */
#[Signature('mizarel:user {email} {name} {--role=admin : admin, writer o reader}')]
#[Description('Crea un utente di Mizarel e stampa la sua password temporanea')]
class CreateUser extends Command
{
    public function handle(): int
    {
        $role = (string) $this->option('role');

        if (! in_array($role, User::ROLES, true)) {
            $this->error('Ruolo non valido: '.implode(', ', User::ROLES));

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->argument('email')));

        if (User::query()->where('email', $email)->exists()) {
            $this->error("Esiste già un utente {$email}.");

            return self::FAILURE;
        }

        $password = Str::password(16, symbols: false);

        User::query()->create([
            'email' => $email,
            'name' => (string) $this->argument('name'),
            'role' => $role,
            'password' => $password,
            'is_active' => true,
        ]);

        $this->info("Creato {$email} ({$role}). Password temporanea: {$password}");
        $this->line('Si cambia da «Il mio account» dopo il primo accesso.');

        return self::SUCCESS;
    }
}
