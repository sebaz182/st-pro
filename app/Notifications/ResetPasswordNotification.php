<?php

namespace App\Notifications;

use App\Models\BusinessProfile;
use App\Support\AppUrl;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Queued, Spanish version of Laravel's password reset notification. The
 * queued job is encrypted, so the jobs table never holds the token in clear.
 */
class ResetPasswordNotification extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Seconds to wait between attempts.
     *
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(#[\SensitiveParameter] $token)
    {
        parent::__construct($token);

        $this->afterCommit();
    }

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        $minutes = (int) config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject(__('passwords.mail.subject', ['app' => BusinessProfile::current()->name]))
            ->line(__('passwords.mail.intro'))
            ->action(__('passwords.mail.action'), $url)
            ->line(trans_choice('passwords.mail.expires', $minutes, ['count' => $minutes]))
            ->line(__('passwords.mail.ignore'));
    }

    /**
     * Public URL of the reset link (used by tests).
     */
    public function url(object $notifiable): string
    {
        return $this->resetUrl($notifiable);
    }

    /**
     * Always built from APP_URL, never from the request's Host header.
     *
     * @param  mixed  $notifiable
     */
    protected function resetUrl($notifiable): string
    {
        return AppUrl::route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
