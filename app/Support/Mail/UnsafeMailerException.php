<?php

namespace App\Support\Mail;

use RuntimeException;

/**
 * Thrown outside production when a mail would leave through a non-local SMTP host.
 */
final class UnsafeMailerException extends RuntimeException {}
