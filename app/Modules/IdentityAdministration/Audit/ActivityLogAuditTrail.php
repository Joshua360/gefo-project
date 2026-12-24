<?php

namespace App\Modules\IdentityAdministration\Audit;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;
use Spatie\Activitylog\Support\ActivityLogger;

/**
 * Writes audit entries with spatie/laravel-activitylog. Each entry also gets
 * the IP address and browser of the request, or "console" for a command.
 */
final class ActivityLogAuditTrail implements AuditTrail
{
    /** Detail keys that would hold a secret. Recording one is a bug, so it throws. */
    private const array SECRET_KEYS = [
        'password', 'password_confirmation', 'current_password', 'token', 'remember_token', 'secret',
        'code', 'recovery_code', 'recovery_codes', 'app_authentication_secret', 'app_authentication_recovery_codes',
    ];

    private const int USER_AGENT_LENGTH = 255;

    public function __construct(private readonly Application $app) {}

    public function record(AuditEvent $event, ?Model $subject = null, array $details = [], ?Model $causer = null): void
    {
        $this->refuseSecrets($details);

        $logger = $this->app->make(ActivityLogger::class)
            ->useLog(AuditEvent::LOG_NAME)
            ->event($event->value)
            ->withProperties([...$details, ...$this->origin()]);

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($causer !== null) {
            $logger->causedBy($causer);
        }

        $logger->log($event->description());
    }

    /** @return array{ip: string|null, user_agent: string|null, via: string} */
    private function origin(): array
    {
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            return ['ip' => null, 'user_agent' => null, 'via' => 'console'];
        }

        $request = $this->app->make(Request::class);
        $agent = $request->userAgent();

        return [
            'ip' => $request->ip(),
            'user_agent' => is_string($agent) ? mb_substr($agent, 0, self::USER_AGENT_LENGTH) : null,
            'via' => 'web',
        ];
    }

    /** @param  array<array-key, mixed>  $details */
    private function refuseSecrets(array $details): void
    {
        foreach ($details as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, true)) {
                throw new LogicException("Audit details must not hold a secret: remove \"{$key}\".");
            }

            if (is_array($value)) {
                $this->refuseSecrets($value);
            }
        }
    }
}
