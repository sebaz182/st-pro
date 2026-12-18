<?php

namespace App\Enums;

/**
 * Events stored in the "event" column of activity_log. Created, updated,
 * deleted and restored are produced automatically by models using
 * LogsActivity; the rest are logged explicitly. Future modules add their own
 * cases here.
 */
enum ActivityEvent: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Restored = 'restored';

    case InvitationSent = 'invitation_sent';
    case InvitationResent = 'invitation_resent';
    case InvitationAccepted = 'invitation_accepted';
    case Deactivated = 'deactivated';
    case Activated = 'activated';
    case RolesChanged = 'roles_changed';
    case PermissionsChanged = 'permissions_changed';
    case PasswordResetSent = 'password_reset_sent';
    case EmailChanged = 'email_changed';
    case PasswordChanged = 'password_changed';
    case AccessRecovered = 'access_recovered';

    // Work orders (workshop log).
    case PasswordViewed = 'password_viewed';
    case EstimatedDeliveryChanged = 'estimated_delivery_changed';
    case DocumentRegenerated = 'document_regenerated';
    case PublicLinkRegenerated = 'public_link_regenerated';

    // Quotes (workshop log).
    case QuoteCreated = 'quote_created';
    case QuoteSent = 'quote_sent';
    case QuoteAccepted = 'quote_accepted';
    case QuoteAcceptedLate = 'quote_accepted_late';
    case QuoteRejected = 'quote_rejected';
    case QuoteExpired = 'quote_expired';
    case QuoteSuperseded = 'quote_superseded';
    case QuoteDiscarded = 'quote_discarded';

    case Login = 'login';
    case Logout = 'logout';
    case LoginFailed = 'login_failed';

    /**
     * Log of the events written explicitly: authentication events go to
     * "auth", everything else (security module, SecurityActivity) to
     * "security", and the ones of the work orders to "workshop". Model events (created, updated, deleted, restored) are
     * written by LogsActivity to the log of each model (useLogName), not here.
     */
    public function log(): ActivityLog
    {
        return match ($this) {
            self::Login, self::Logout, self::LoginFailed => ActivityLog::Auth,
            self::PasswordViewed, self::EstimatedDeliveryChanged, self::DocumentRegenerated, self::PublicLinkRegenerated,
            self::QuoteCreated, self::QuoteSent, self::QuoteAccepted, self::QuoteAcceptedLate,
            self::QuoteRejected, self::QuoteExpired, self::QuoteSuperseded, self::QuoteDiscarded => ActivityLog::Workshop,
            default => ActivityLog::Security,
        };
    }

    public function label(): string
    {
        return __('activity.events.'.$this->value);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $event) => ['value' => $event->value, 'label' => $event->label()],
            self::cases(),
        );
    }
}
