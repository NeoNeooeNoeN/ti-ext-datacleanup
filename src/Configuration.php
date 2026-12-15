<?php

namespace DataCleanup\Retention;

use RuntimeException;

/**
 * Reads and validates config.php. Invalid values throw, so a typo never silently
 * turns into "delete everything".
 */
class Configuration
{
    public const DELETE = 'delete';

    public const ANONYMIZE = 'anonymize';

    public const OFF = 'off';

    public const MODES = [self::DELETE, self::ANONYMIZE, self::OFF];

    public static function enabled(): bool
    {
        return self::bool('enabled');
    }

    public static function dryRun(): bool
    {
        return self::bool('dry_run');
    }

    public static function runAt(): string
    {
        $value = config('datacleanup.run_at', '00:00');
        if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
            throw new RuntimeException('datacleanup.run_at must be HH:MM, got '.var_export($value, true));
        }

        return $value;
    }

    /**
     * Timezone for "today" and for run_at: the TastyIgniter setting "timezone", falling back to
     * the application timezone. The application usually runs in UTC, but "yesterday" must be
     * judged in local time, otherwise a 00:00 run would miss the last hour of the day.
     */
    public static function timezone(): string
    {
        $tz = setting('timezone', '');

        return is_string($tz) && $tz !== '' && in_array($tz, timezone_identifiers_list(), true)
            ? $tz
            : (string)config('app.timezone', 'UTC');
    }

    /** All rules, validated and with minimums applied. */
    public static function rules(): array
    {
        return [
            'enabled' => self::enabled(),
            'dry_run' => self::dryRun(),
            'run_at' => self::runAt(),
            'timezone' => self::timezone(),
            'orders.mode' => self::mode('orders.mode'),
            'orders.after_days' => self::int('orders.after_days', 1),
            'orders.include_open' => self::bool('orders.include_open'),
            'orders.unfinished_after_hours' => self::int('orders.unfinished_after_hours', 0),
            'orders.report_open_after_days' => self::int('orders.report_open_after_days', 1),
            'orders.purge_anonymized_after_days' => self::int('orders.purge_anonymized_after_days', 0),
            'orders.related_tables' => self::relatedTables(),
            'reservations.mode' => self::mode('reservations.mode'),
            'reservations.after_days' => self::int('reservations.after_days', 1),
            'reservations.purge_anonymized_after_days' => self::int('reservations.purge_anonymized_after_days', 0),
            'carts_after_hours' => self::int('carts_after_hours', 0),
            'notifications_after_days' => self::int('notifications_after_days', 0),
            'table_holds_after_hours' => self::int('table_holds_after_hours', 0),
        ];
    }

    private static function bool(string $key): bool
    {
        $value = config('datacleanup.'.$key, false);
        if (!is_bool($value)) {
            throw new RuntimeException('datacleanup.'.$key.' must be true or false, got '.var_export($value, true));
        }

        return $value;
    }

    private static function int(string $key, int $minimum): int
    {
        $value = config('datacleanup.'.$key, $minimum);
        if (!is_int($value) || $value < 0) {
            throw new RuntimeException('datacleanup.'.$key.' must be a non-negative integer, got '.var_export($value, true));
        }
        if ($value < $minimum) {
            throw new RuntimeException('datacleanup.'.$key.' must be at least '.$minimum.', got '.$value);
        }

        return $value;
    }

    private static function mode(string $key): string
    {
        $value = config('datacleanup.'.$key, self::OFF);
        if (!is_string($value) || !in_array($value, self::MODES, true)) {
            throw new RuntimeException('datacleanup.'.$key.' must be one of '.implode(', ', self::MODES).', got '.var_export($value, true));
        }

        return $value;
    }

    private static function relatedTables(): array
    {
        $value = config('datacleanup.orders.related_tables', []);
        if (!is_array($value)) {
            throw new RuntimeException('datacleanup.orders.related_tables must be an array of table => column');
        }
        foreach ($value as $table => $column) {
            if (!is_string($table) || !is_string($column) || !preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
                throw new RuntimeException('datacleanup.orders.related_tables contains an invalid entry: '.var_export($table, true).' => '.var_export($column, true));
            }
        }

        return $value;
    }
}
