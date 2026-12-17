<?php

namespace App\Notifications;

use App\Models\BusinessProfile;
use App\Support\AppUrl;
use App\Support\Markdown;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitation link for a new (pending) user. Contains the plain token, so it
 * is never logged and the queued job is encrypted (the jobs table never holds
 * the token in clear); the tokens table only stores its hash.
 */
class UserInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Seconds to wait between attempts.
     *
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(#[\SensitiveParameter] public string $token)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hours = intdiv((int) config('auth.passwords.invitations.expire'), 60);

        return (new MailMessage)
            ->subject(__('invitations.mail.subject', ['app' => BusinessProfile::current()->name]))
            ->greeting(__('invitations.mail.greeting', ['name' => Markdown::escape($notifiable->name)]))
            // Lines are Markdown: the business name goes escaped (the subject is plain text).
            ->line(__('invitations.mail.intro', ['app' => Markdown::escape(BusinessProfile::current()->name)]))
            ->action(__('invitations.mail.action'), $this->invitationUrl($notifiable))
            ->line(trans_choice('invitations.mail.expires', $hours, ['count' => $hours]))
            ->line(__('invitations.mail.ignore'));
    }

    public function invitationUrl(object $notifiable): string
    {
        return AppUrl::route('invitation.show', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
