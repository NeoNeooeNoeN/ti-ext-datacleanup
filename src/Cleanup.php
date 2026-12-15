<?php

namespace DataCleanup\Retention;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The cleanup rules.
 *
 * Principles:
 *  - "anonymize" keeps the order with its items, totals, payment method, status and status
 *    history and replaces only the customer data (name, email, telephone, address, comments,
 *    IP address, user agent). Statistics and bookkeeping records survive.
 *  - "delete" removes the whole record including items, totals, payment logs, status history,
 *    assignment logs and rows in configured related tables. Use only when a separate
 *    cash register / accounting system holds the fiscal records.
 *  - Never touched: orders and reservations whose day is today or later; customer accounts.
 *    With orders.include_open = false also every order that is not in a final status.
 *  - Every run writes one row without customer data to the table datacleanup_runs.
 *
 * Every selection and every change is done with the query builder on the raw tables.
 * No model events fire, so no mails or notifications are sent while cleaning.
 */
class Cleanup
{
    public const RUNS_TABLE = 'datacleanup_runs';

    public const PARTS = ['orders', 'reservations', 'misc'];

    /** Marker for anonymized rows. The .invalid TLD can never receive mail. */
    public const EMAIL = 'anonymized@datacleanup.invalid';

    public const FIRST_NAME = 'Guest';

    public const LAST_NAME = 'Anonymized';

    /** Table of the TastyIgniter Cart extension (Igniter\Cart\Models\Cart). */
    private const CART_TABLE = 'igniter_cart_cart';

    private const BATCH = 500;

    /**
     * Execute one run.
     *
     * @param bool $dryRun true = count only
     * @param string[]|null $only subset of self::PARTS, null = all
     * @return array{counts: array<string,int>, notes: string[], duration_ms: int, run_id: int}
     */
    public static function run(bool $dryRun, ?array $only = null): array
    {
        $start = hrtime(true);
        $rules = Configuration::rules();
        $counts = [];
        $notes = [];
        $wants = fn(string $part): bool => $only === null || in_array($part, $only, true);

        self::ensureRunsTable();

        if ($wants('orders')) {
            self::orders($rules, $dryRun, $counts, $notes);
        }
        if ($wants('reservations')) {
            self::reservations($rules, $dryRun, $counts);
        }
        if ($wants('misc')) {
            self::misc($rules, $dryRun, $counts);
        }

        $duration = (int)((hrtime(true) - $start) / 1_000_000);
        $runId = (int)DB::table(self::RUNS_TABLE)->insertGetId([
            'ran_at' => now(),
            'dry_run' => $dryRun ? 1 : 0,
            'parts' => implode(',', $only ?? self::PARTS),
            'counts' => json_encode($counts),
            'notes' => $notes ? implode("\n", $notes) : null,
            'duration_ms' => $duration,
        ]);

        Log::info('DataCleanup '.($dryRun ? 'dry run' : 'live run').' #'.$runId, $counts + ['notes' => $notes]);

        return ['counts' => $counts, 'notes' => $notes, 'duration_ms' => $duration, 'run_id' => $runId];
    }

    // ------------------------------------------------------------------
    // Orders
    // ------------------------------------------------------------------

    private static function orders(array $rules, bool $dryRun, array &$counts, array &$notes): void
    {
        $mode = $rules['orders.mode'];
        $includeOpen = $rules['orders.include_open'];
        $finalStatuses = self::finalOrderStatuses();

        if (!$finalStatuses && !$includeOpen) {
            $notes[] = 'Orders skipped: completed_order_status and canceled_order_status are not configured and include_open is false.';
            $mode = Configuration::OFF;
        }

        // 1. When open orders are protected: report old ones, never touch them.
        if (!$includeOpen) {
            $old = DB::table('orders')
                ->where('processed', 1)
                ->whereNotIn('status_id', $finalStatuses ?: [-1])
                ->whereDate('order_date', '<=', self::today()->subDays($rules['orders.report_open_after_days']))
                ->count();
            $counts['orders_open_old'] = $old;
            if ($old > 0) {
                $notes[] = $old.' order(s) older than '.$rules['orders.report_open_after_days'].' day(s) are neither completed nor canceled. Set their status in the admin panel; they are not cleaned until then.';
            }
        }

        // 2. Abandoned checkouts: never paid, never placed. No record worth keeping, only customer data.
        $counts['orders_unfinished_deleted'] = 0;
        if ($rules['orders.unfinished_after_hours'] > 0 && $mode !== Configuration::OFF) {
            $counts['orders_unfinished_deleted'] = self::inBatches(
                DB::table('orders')
                    ->where(fn($q) => $q->whereNull('processed')->orWhere('processed', 0))
                    ->where('created_at', '<=', now()->subHours($rules['orders.unfinished_after_hours'])),
                'order_id',
                $dryRun,
                fn(array $ids) => self::deleteOrders($ids, $rules['orders.related_tables']),
            );
        }

        if ($mode === Configuration::OFF) {
            return;
        }

        // 3. Orders whose pickup/delivery day (order_date) is far enough in the past.
        //    With run_at 00:00 and after_days 1: everything up to and including yesterday,
        //    no matter when the order was placed.
        $due = DB::table('orders')
            ->where('processed', 1)
            ->whereDate('order_date', '<=', self::today()->subDays($rules['orders.after_days']));
        if (!$includeOpen) {
            $due->whereIn('status_id', $finalStatuses);
        }

        if ($mode === Configuration::DELETE) {
            $counts['orders_deleted'] = self::inBatches(clone $due, 'order_id', $dryRun, fn(array $ids) => self::deleteOrders($ids, $rules['orders.related_tables']));

            return;
        }

        $counts['orders_anonymized'] = self::inBatches(
            (clone $due)->where('email', '<>', self::EMAIL),
            'order_id',
            $dryRun,
            fn(array $ids) => self::anonymizeOrders($ids),
        );

        // 4. After the retention period: hard-delete anonymized orders (only if configured).
        if ($rules['orders.purge_anonymized_after_days'] > 0) {
            $counts['orders_purged'] = self::inBatches(
                DB::table('orders')
                    ->where('email', self::EMAIL)
                    ->whereDate('order_date', '<=', self::today()->subDays($rules['orders.purge_anonymized_after_days'])),
                'order_id',
                $dryRun,
                fn(array $ids) => self::deleteOrders($ids, $rules['orders.related_tables']),
            );
        }
    }

    /** Both settings may be stored as a single id or as an array of ids. */
    private static function finalOrderStatuses(): array
    {
        $ids = [];
        foreach (['completed_order_status', 'canceled_order_status'] as $key) {
            foreach ((array)setting($key, []) as $id) {
                $ids[] = (int)$id;
            }
        }

        return array_values(array_unique(array_filter($ids, fn(int $id): bool => $id > 0)));
    }

    private static function anonymizeOrders(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            self::deleteGuestAddresses($ids);

            $fields = [
                'first_name' => self::FIRST_NAME,
                'last_name' => self::LAST_NAME,
                'email' => self::EMAIL,
                'telephone' => '',
                'comment' => '',
                'ip_address' => '',
                'user_agent' => '',
                'address_id' => 0,
                'updated_at' => now(),
            ];
            if (self::hasColumn('orders', 'delivery_comment')) {
                $fields['delivery_comment'] = null;
            }
            DB::table('orders')->whereIn('order_id', $ids)->update($fields);

            // Status history comments may contain names or email addresses.
            DB::table('status_history')->where('object_type', 'orders')->whereIn('object_id', $ids)->update(['comment' => '']);

            // Gateway requests/responses contain name and address; the message stays.
            DB::table('payment_logs')->whereIn('order_id', $ids)->update(['request' => null, 'response' => null]);
        });
    }

    private static function deleteOrders(array $ids, array $relatedTables): void
    {
        DB::transaction(function () use ($ids, $relatedTables): void {
            self::deleteGuestAddresses($ids);

            DB::table('order_menu_options')->whereIn('order_id', $ids)->delete();
            DB::table('order_menus')->whereIn('order_id', $ids)->delete();
            DB::table('order_totals')->whereIn('order_id', $ids)->delete();
            DB::table('payment_logs')->whereIn('order_id', $ids)->delete();
            DB::table('status_history')->where('object_type', 'orders')->whereIn('object_id', $ids)->delete();
            DB::table('assignable_logs')->where('assignable_type', 'orders')->whereIn('assignable_id', $ids)->delete();
            foreach ($relatedTables as $table => $column) {
                if (self::hasTable($table)) {
                    DB::table($table)->whereIn($column, $ids)->delete();
                }
            }
            DB::table('orders')->whereIn('order_id', $ids)->delete();
        });
    }

    /** Addresses of guests without an account belong to this order only. Account addresses stay. */
    private static function deleteGuestAddresses(array $orderIds): void
    {
        $addressIds = DB::table('orders')->whereIn('order_id', $orderIds)->where('address_id', '>', 0)->pluck('address_id')->all();
        if (!$addressIds) {
            return;
        }
        DB::table('addresses')->whereIn('address_id', $addressIds)
            ->where(fn($q) => $q->whereNull('customer_id')->orWhere('customer_id', 0))
            ->delete();
    }

    // ------------------------------------------------------------------
    // Reservations
    // ------------------------------------------------------------------

    private static function reservations(array $rules, bool $dryRun, array &$counts): void
    {
        $mode = $rules['reservations.mode'];
        if ($mode === Configuration::OFF) {
            return;
        }

        // Only dates far enough in the past. Today and the future always stay.
        $due = DB::table('reservations')->whereDate('reserve_date', '<=', self::today()->subDays($rules['reservations.after_days']));

        if ($mode === Configuration::DELETE) {
            $counts['reservations_deleted'] = self::inBatches(clone $due, 'reservation_id', $dryRun, fn(array $ids) => self::deleteReservations($ids));

            return;
        }

        $counts['reservations_anonymized'] = self::inBatches(
            (clone $due)->where(fn($q) => $q->whereNull('email')->orWhere('email', '<>', self::EMAIL)),
            'reservation_id',
            $dryRun,
            fn(array $ids) => self::anonymizeReservations($ids),
        );

        if ($rules['reservations.purge_anonymized_after_days'] > 0) {
            $counts['reservations_purged'] = self::inBatches(
                DB::table('reservations')
                    ->where('email', self::EMAIL)
                    ->whereDate('reserve_date', '<=', self::today()->subDays($rules['reservations.purge_anonymized_after_days'])),
                'reservation_id',
                $dryRun,
                fn(array $ids) => self::deleteReservations($ids),
            );
        }
    }

    private static function anonymizeReservations(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            DB::table('reservations')->whereIn('reservation_id', $ids)->update([
                'first_name' => self::FIRST_NAME,
                'last_name' => self::LAST_NAME,
                'email' => self::EMAIL,
                'telephone' => '',
                'comment' => '',
                'ip_address' => '',
                'user_agent' => '',
                'updated_at' => now(),
            ]);
            DB::table('status_history')->where('object_type', 'reservations')->whereIn('object_id', $ids)->update(['comment' => '']);
        });
    }

    private static function deleteReservations(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            DB::table('reservation_tables')->whereIn('reservation_id', $ids)->delete();
            DB::table('status_history')->where('object_type', 'reservations')->whereIn('object_id', $ids)->delete();
            DB::table('assignable_logs')->where('assignable_type', 'reservations')->whereIn('assignable_id', $ids)->delete();
            DB::table('reservations')->whereIn('reservation_id', $ids)->delete();
        });
    }

    // ------------------------------------------------------------------
    // Misc: carts, admin notifications, expired table holds
    // ------------------------------------------------------------------

    private static function misc(array $rules, bool $dryRun, array &$counts): void
    {
        // Stored carts of logged-in customers. Guest carts live in the PHP session and expire with it.
        if ($rules['carts_after_hours'] > 0 && self::hasTable(self::CART_TABLE)) {
            $q = DB::table(self::CART_TABLE)->where('updated_at', '<=', now()->subHours($rules['carts_after_hours']));
            $counts['carts_deleted'] = $dryRun ? $q->count() : $q->delete();
        }

        if ($rules['notifications_after_days'] > 0 && self::hasTable('notifications')) {
            $q = DB::table('notifications')->where('created_at', '<=', now()->subDays($rules['notifications_after_days']));
            $counts['notifications_deleted'] = $dryRun ? $q->count() : $q->delete();
        }

        if ($rules['table_holds_after_hours'] > 0 && self::hasTable('reservation_table_holds')) {
            $q = DB::table('reservation_table_holds')->where('expires_at', '<=', now()->subHours($rules['table_holds_after_hours']));
            $counts['table_holds_deleted'] = $dryRun ? $q->count() : $q->delete();
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Processes a query in id-ordered batches so large tables do not exhaust memory or hold
     * long locks. In dry-run mode only counts. Returns the number of affected rows.
     */
    private static function inBatches($query, string $key, bool $dryRun, callable $action): int
    {
        if ($dryRun) {
            return (clone $query)->count();
        }

        $total = 0;
        $last = 0;
        while (true) {
            $ids = (clone $query)
                ->where($key, '>', $last)
                ->orderBy($key)
                ->limit(self::BATCH)
                ->pluck($key)
                ->map(fn($v) => (int)$v)
                ->all();
            if (!$ids) {
                break;
            }
            $action($ids);
            $total += count($ids);
            $last = max($ids);
        }

        return $total;
    }

    /** Today's date in the restaurant's timezone, see Configuration::timezone(). */
    private static function today(): Carbon
    {
        return Carbon::today(Configuration::timezone());
    }

    private static function hasTable(string $name): bool
    {
        static $cache = [];

        return $cache[$name] ??= Schema::hasTable($name);
    }

    private static function hasColumn(string $table, string $column): bool
    {
        static $cache = [];

        return $cache[$table.'.'.$column] ??= Schema::hasColumn($table, $column);
    }

    /** Creates the run history table. Called by every run and by `datacleanup:run --install`. */
    public static function install(): void
    {
        self::ensureRunsTable();
    }

    private static function ensureRunsTable(): void
    {
        if (self::hasTable(self::RUNS_TABLE)) {
            return;
        }
        Schema::create(self::RUNS_TABLE, function (Blueprint $t): void {
            $t->id();
            $t->dateTime('ran_at');
            $t->boolean('dry_run')->default(1);
            $t->string('parts', 64);
            $t->text('counts');
            $t->text('notes')->nullable();
            $t->unsignedInteger('duration_ms')->default(0);
        });
    }

    /** Most recent runs, newest first. */
    public static function history(int $limit = 30): array
    {
        if (!self::hasTable(self::RUNS_TABLE)) {
            return [];
        }

        return DB::table(self::RUNS_TABLE)->orderByDesc('id')->limit($limit)->get()->map(fn($row) => (array)$row)->all();
    }
}
