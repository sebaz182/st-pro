<?php

namespace App\Listeners;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;

/**
 * Authentication events in the "auth" activity log, with IP and user
 * agent. Registered through Laravel's event discovery (handle* methods).
 * Never stores passwords or tokens.
 */
class LogAuthenticationActivity
{
    public function __construct(private Request $request) {}

    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->recordLogin();

        SecurityActivity::log(
            ActivityEvent::Login,
            $event->user,
            [...($event->remember ? ['remember' => true] : []), ...$this->requestContext()],
            $event->user,
        );
    }

    public function handleLogout(Logout $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        SecurityActivity::log(ActivityEvent::Logout, $event->user, $this->requestContext(), $event->user);
    }

    /**
     * Only the attempted email is stored (never the password). The subject is
     * left empty so the entry does not reveal whether the account exists.
     */
    public function handleFailed(Failed $event): void
    {
        SecurityActivity::log(ActivityEvent::LoginFailed, null, [
            'email' => mb_substr((string) ($event->credentials['email'] ?? ''), 0, 255),
            ...$this->requestContext(),
        ]);
    }

    /**
     * @return array{ip: string|null, user_agent: string}
     */
    private function requestContext(): array
    {
        return [
            'ip' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 500),
        ];
    }
}
