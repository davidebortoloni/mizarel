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
#[Signature('mizarel:user {email} {name} {--role=admin : admin, writer or reader}')]
#[Description('Creates a Mizarel user and prints their temporary password')]
class CreateUser extends Command
{
    public function handle(): int
    {
        $role = (string) $this->option('role');

        if (! in_array($role, User::ROLES, true)) {
            $this->error('Invalid role: '.implode(', ', User::ROLES));

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->argument('email')));

        if (User::query()->where('email', $email)->exists()) {
            $this->error("A user {$email} already exists.");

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

        $this->info("Created {$email} ({$role}). Temporary password: {$password}");
        $this->line('It can be changed from «My account» after the first login.');

        return self::SUCCESS;
    }
}
