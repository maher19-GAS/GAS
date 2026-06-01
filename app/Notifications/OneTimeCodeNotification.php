<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Delivers a one-time code or magic link to a user identity.
 */
final class OneTimeCodeNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $code,
        private readonly string $channel,
    ) {
    }

    /**
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        if ($this->channel === 'magic_link') {
            $url = url('/api/auth/v2/magic-link?token='.$this->code);

            return (new MailMessage())
                ->subject('Your sign-in link')
                ->line('Use the secure link below to continue signing in.')
                ->action('Sign in', $url)
                ->line('This link expires in 5 minutes.');
        }

        return (new MailMessage())
            ->subject('Your verification code')
            ->line('Your one-time verification code is:')
            ->line($this->code)
            ->line('This code expires in 5 minutes. Do not share it with anyone.');
    }
}
