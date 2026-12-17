<?php

namespace App\Notifications;

use App\Models\BusinessProfile;
use App\Support\Markdown;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notice sent to the PREVIOUS address when an administrator changes the email
 * of an active user. It has no links (nothing to click, no tokens): it only
 * says what changed and when, so the owner can react if they do not recognize it.
 * The new address is masked, so a compromised old mailbox does not learn it.
 */
class EmailChangedNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Seconds to wait between attempts.
     *
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(
        public string $name,
        public string $newEmail,
        public CarbonImmutable $changedAt,
    ) {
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
        $changedAt = $this->changedAt->setTimezone(config('app.timezone'));

        return (new MailMessage)
            ->subject(__('users.mail.email_changed.subject', ['app' => BusinessProfile::current()->name]))
            ->greeting(__('users.mail.email_changed.greeting', ['name' => Markdown::escape($this->name)]))
            ->line(__('users.mail.email_changed.intro', [
                'app' => Markdown::escape(BusinessProfile::current()->name),
                'email' => self::mask($this->newEmail),
            ]))
            ->line(__('users.mail.email_changed.when', [
                'date' => $changedAt->format('d/m/Y'),
                'time' => $changedAt->format('H:i'),
                'timezone' => $changedAt->getTimezone()->getName(),
            ]))
            ->line(__('users.mail.email_changed.sessions'))
            ->line(__('users.mail.email_changed.not_you'));
    }

    /**
     * "ana.perez@example.com" -> "a***@example.com".
     */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
