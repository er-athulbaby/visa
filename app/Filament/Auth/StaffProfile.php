<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Components\Component;

/**
 * Staff profile: name and email are shown read-only (admins manage staff accounts and the
 * email is the login); staff can change their own password (current password required).
 */
class StaffProfile extends EditProfile
{
    protected function getNameFormComponent(): Component
    {
        return parent::getNameFormComponent()->disabled()->dehydrated(false);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->disabled()->dehydrated(false);
    }
}
