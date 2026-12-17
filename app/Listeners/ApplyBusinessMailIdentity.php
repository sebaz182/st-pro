<?php

namespace App\Listeners;

use App\Models\BusinessProfile;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * Sender identity of every outgoing mail: the sender NAME is the business's
 * (the address stays MAIL_FROM_ADDRESS, which depends on the SMTP account)
 * and replies go to the business contact email, when it is loaded.
 * Registered through Laravel's event discovery.
 */
class ApplyBusinessMailIdentity
{
    public function handle(MessageSending $event): void
    {
        $business = BusinessProfile::current();
        $message = $event->message;

        $from = $message->getFrom();

        if ($from !== []) {
            $message->from(...array_map(
                fn (Address $address) => new Address($address->getAddress(), $business->name),
                $from,
            ));
        }

        $contact = is_string($business->email) ? trim($business->email) : '';

        if ($contact !== '' && $message->getReplyTo() === []) {
            $message->replyTo($contact);
        }
    }
}
