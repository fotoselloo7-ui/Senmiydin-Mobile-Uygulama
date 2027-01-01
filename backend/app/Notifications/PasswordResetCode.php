<?php

namespace App\Notifications;

use App\Http\Middleware\SetLocale;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class PasswordResetCode extends ResetPassword implements \Illuminate\Contracts\Queue\ShouldQueue, \Illuminate\Contracts\Queue\ShouldBeEncrypted
{
    use \Illuminate\Bus\Queueable;

    public function toMail($notifiable): MailMessage
    {
        $locale = SetLocale::forUser($notifiable);
        $site = rtrim((string) config('website.url'), '/');

        return (new MailMessage)
            ->subject(__('reset.subject', locale: $locale))
            ->view(['mail.reset_code', 'mail.reset_code_text'], [
                'locale' => $locale, 'name' => $notifiable->name, 'code' => $this->token,
                'minutes' => config('auth.passwords.users.expire'),
                // After "#", so the code never reaches a server or its logs.
                'copyUrl' => $site.($locale === 'en' ? '/en/code' : '/kod').'#'.$this->token,
                'logo' => $site.'/web/logo-primary-light.png',
            ]);
    }
}
