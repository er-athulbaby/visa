<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;

/** Behind-the-scenes accounts for people who apply without signing in. */
class GuestAccount
{
    /**
     * The guest account for this email, created if new. Null when the email belongs to anyone else
     * (an account with a password, staff, or a deactivated user): they must sign in instead.
     */
    public function forEmail(string $email, string $name): ?User
    {
        $email = strtolower(trim($email));
        $existing = User::whereRaw('lower(email) = ?', [$email])->first();

        if ($existing) {
            return $existing->isGuest() && $existing->is_active ? $existing : null;
        }

        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => null,
            'role' => Role::Applicant,
            'is_active' => true,
        ]);
    }
}
