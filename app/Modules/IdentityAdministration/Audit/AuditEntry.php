<?php

namespace App\Modules\IdentityAdministration\Audit;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * One audit log entry in words, the same on the Audit log screen and in its
 * CSV download. The IP address, browser and channel are their own columns,
 * so the details leave them out.
 */
final class AuditEntry
{
    private const array OWN_COLUMNS = ['ip', 'user_agent', 'via'];

    public static function what(Activity $entry): string
    {
        return AuditEvent::tryFrom((string) $entry->event)?->description() ?? (string) $entry->description;
    }

    public static function by(Activity $entry): string
    {
        if ($entry->causer instanceof Model) {
            return self::name($entry->causer);
        }

        return $entry->getProperty('via') === 'console' ? 'The server console' : 'Nobody signed in';
    }

    public static function about(Activity $entry): string
    {
        if ($entry->subject instanceof Model) {
            return self::name($entry->subject);
        }

        return $entry->subject_type === null ? '' : class_basename((string) $entry->subject_type).' #'.$entry->subject_id;
    }

    /** What the entry records beyond who and what: "Role: Data clerk → Agency staff; Projects: none → 4512". */
    public static function details(Activity $entry): string
    {
        $properties = $entry->properties->except(self::OWN_COLUMNS)->all();
        $parts = [];

        $before = $properties['before'] ?? null;
        $after = $properties['after'] ?? null;

        if (is_array($before) && is_array($after)) {
            foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
                if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                    $parts[] = self::label((string) $key).': '.self::value($before[$key] ?? null, (string) $key).' → '.self::value($after[$key] ?? null, (string) $key);
                }
            }

            unset($properties['before'], $properties['after']);
        }

        foreach ($properties as $key => $value) {
            $parts[] = self::label((string) $key).': '.self::value($value, (string) $key);
        }

        return implode('; ', $parts);
    }

    public static function ip(Activity $entry): string
    {
        $ip = $entry->getProperty('ip');

        return is_string($ip) ? $ip : '';
    }

    public static function browser(Activity $entry): string
    {
        $browser = $entry->getProperty('user_agent');

        return is_string($browser) ? $browser : '';
    }

    public static function via(Activity $entry): string
    {
        $via = $entry->getProperty('via');

        return is_string($via) ? $via : '';
    }

    private static function name(Model $model): string
    {
        return match (true) {
            $model instanceof User => "{$model->name} ({$model->email})",
            $model instanceof Project => 'GEF '.$model->gef_project_id.' · '.Str::limit((string) $model->gef_title, 60),
            default => class_basename($model).' #'.$model->getKey(),
        };
    }

    private static function label(string $key): string
    {
        return Str::ucfirst(str_replace('_', ' ', $key));
    }

    private static function value(mixed $value, string $key = ''): string
    {
        if ($key === 'role' && is_string($value) && Role::tryFrom($value) !== null) {
            return Role::from($value)->label();
        }

        return match (true) {
            $value === null, $value === [] => 'none',
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) && array_is_list($value) => implode(', ', array_map(fn (mixed $item): string => self::value($item), $value)),
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
