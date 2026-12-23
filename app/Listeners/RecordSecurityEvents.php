<?php

namespace App\Listeners;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Log;

/**
 * Sign-ins, failed sign-ins, lockouts and password resets leave a row in the activity log.
 * Never records a password. A superadmin sign-in is also written to the application log as a warning.
 */
class RecordSecurityEvents
{
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class         => 'onLogin',
            Failed::class        => 'onFailed',
            Lockout::class       => 'onLockout',
            PasswordReset::class => 'onPasswordReset',
        ];
    }

    public function onLogin(Login $event): void
    {
        $this->write('login', $event->user, ['guard' => $event->guard, 'remember' => (bool) $event->remember]);

        if ($event->user->is_superadmin) {
            Log::warning('Superadmin signed in', ['user_id' => $event->user->getAuthIdentifier(), 'ip' => request()->ip()]);
        }
    }

    public function onFailed(Failed $event): void
    {
        $this->write('login_failed', $event->user, ['email' => $this->email($event->credentials['email'] ?? null)]);
    }

    public function onLockout(Lockout $event): void
    {
        $this->write('lockout', null, ['email' => $this->email($event->request->input('email'))]);
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        $this->write('password_reset', $event->user);
    }

    private function email(mixed $email): ?string
    {
        return is_string($email) ? mb_substr($email, 0, 150) : null;
    }

    private function write(string $event, ?object $user, array $details = []): void
    {
        try {
            AuditLog::create([
                'tenant_id'      => $user?->tenant_id,
                'user_id'        => $user?->getAuthIdentifier(),
                'event'          => $event,
                'auditable_type' => User::class,
                'auditable_id'   => (int) ($user?->getAuthIdentifier() ?? 0),
                'new_values'     => $details,
                'ip_address'     => request()->ip(),
                'user_agent'     => mb_substr((string) request()->userAgent(), 0, 250),
                'url'            => request()->path(),
                'tags'           => 'security',
            ]);
        } catch (\Throwable $e) {
            // Logging a sign-in must never stop one.
            Log::error('Could not record security event', ['event' => $event, 'error' => $e->getMessage()]);
        }
    }
}
