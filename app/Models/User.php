<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * A person of the team. The role decides what they (and their agent) can do:
 * admin manages users and scopes too, writer reads and writes, reader reads.
 * A deactivated user cannot log in and their keys stop working.
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'locale'])]
#[Hidden(['password', 'remember_token', 'invite_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = ['admin', 'writer', 'reader'];

    /** The ability of the personal key used by the MCP server. */
    public const MCP_ABILITY = 'mcp';

    /** The same defaults as the table, so a user made in code is active before it is reloaded. */
    protected $attributes = [
        'role' => 'writer',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'invite_expires_at' => 'datetime',
        ];
    }

    /**
     * A new personal invitation link: the old one stops working. Returns the
     * link, which is not stored (only its hash) and is shown to the admin once.
     */
    public function invite(): string
    {
        $token = Str::random(48);

        $this->forceFill([
            'invite_hash' => hash('sha256', $token),
            'invite_expires_at' => now()->addDays(config('mizarel.invite_days')),
        ])->save();

        return route('invite.show', $token);
    }

    /**
     * A new password ends every other session of the person: AuthenticateSession (web group)
     * logs out the sessions made with the old one, and the new remember token stops the
     * «remember me» cookies of the other devices. The caller logs the current device in again.
     */
    public function changePassword(string $password): void
    {
        $this->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
    }

    public static function findByInvite(string $token): ?self
    {
        return self::query()
            ->where('invite_hash', hash('sha256', $token))
            ->where('invite_expires_at', '>', now())
            ->where('is_active', true)
            ->first();
    }

    public function hasPendingInvite(): bool
    {
        return $this->invite_hash !== null && $this->invite_expires_at?->isFuture();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function canWrite(): bool
    {
        return in_array($this->role, ['admin', 'writer'], true);
    }
}
