<?php

namespace App\Support\Mail;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Mail;

/**
 * Protection of the mail outside production:
 *
 * - every mail is redirected to config('mail.dev_catch_all')
 *   (Mail::alwaysTo, which also drops cc and bcc);
 * - an SMTP mailer whose host is not local (Mailpit) is blocked: guard()
 *   throws before the message leaves, so a development copy never mails a
 *   real person.
 *
 * In production nothing changes. Registered by AppServiceProvider.
 */
final class MailSafety
{
    public static function redirectOutsideProduction(): void
    {
        Mail::alwaysTo((string) config('mail.dev_catch_all', 'mailpit@local.test'));
    }

    /**
     * Listener of MessageSending, outside production.
     *
     * @throws UnsafeMailerException
     */
    public static function guard(MessageSending $event): void
    {
        $mailer = (string) ($event->data['mailer'] ?? config('mail.default'));

        if (! self::isAllowedMailer($mailer)) {
            throw new UnsafeMailerException(__('mail.errors.unsafe_mailer'));
        }
    }

    /**
     * Only an SMTP mailer can deliver to real addresses: it must point to a
     * local host. Other transports (log, array, Mailpit through smtp) pass.
     */
    public static function isAllowedMailer(string $mailer): bool
    {
        $config = (array) config("mail.mailers.{$mailer}", []);

        if (($config['transport'] ?? null) === 'failover' || ($config['transport'] ?? null) === 'roundrobin') {
            foreach ((array) ($config['mailers'] ?? []) as $inner) {
                if (! self::isAllowedMailer((string) $inner)) {
                    return false;
                }
            }

            return true;
        }

        if (($config['transport'] ?? null) !== 'smtp') {
            return in_array($config['transport'] ?? null, ['log', 'array', null], true);
        }

        $host = strtolower(trim((string) ($config['host'] ?? '')));

        return in_array($host, (array) config('mail.dev_allowed_smtp_hosts', ['127.0.0.1', 'localhost']), true);
    }
}
