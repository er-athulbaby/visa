<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

trait LinksToDashboard
{
    /** Guests have no password yet, so the dashboard would only show them a login they can't use. */
    private function linkToDashboard(MailMessage $mail, User $account): MailMessage
    {
        return $account->isGuest()
            ? $mail->line('To open your dashboard, first set a password: click the button and enter the email address you applied with.')
                ->action('Set your password', route('password.request'))
            : $mail->action('Open your dashboard', route('dashboard'));
    }
}
