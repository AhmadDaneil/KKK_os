<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class AdminResetPassword extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        return parent::toMail($notifiable)
            ->mailer((string) config('mail.admin_password_reset_mailer'))
            ->from(
                (string) config('customer_reminders.from_address'),
                (string) config('customer_reminders.from_name'),
            );
    }
}
