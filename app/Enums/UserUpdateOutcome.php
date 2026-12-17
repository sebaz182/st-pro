<?php

namespace App\Enums;

/**
 * What UpdateUser did besides saving, so the controller can tell the administrator.
 */
enum UserUpdateOutcome
{
    case Updated;
    /** A pending user's email changed: a new invitation was sent (rule 10). */
    case InvitationSent;
    /** An active user's email changed: sessions closed and the old address notified. */
    case EmailChanged;
}
