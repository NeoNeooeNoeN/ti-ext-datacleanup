<?php
/*
 * DataCleanup check suite. Runs inside `php artisan tinker --execute='require "tests/checks.php";'`
 * against a development installation with synthetic data only.
 *
 * Everything happens inside one database transaction that is rolled back at the end, so the
 * installation is left exactly as it was. The run history table must exist beforehand
 * (`php artisan datacleanup:run --install`), because creating it would commit the transaction.
 *
 * Configuration is overridden in memory with config([...]); config.php is not touched.
 */

use DataCleanup\Retention\Cleanup;
use DataCleanup\Retention\Configuration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$results = [];
$check = function (string $name, callable $test) use (&$results): void {
    try {
        $results[$name] = $test() === true;
    } catch (\Throwable $e) {
        $results[$name] = false;
        echo '  ERROR in '.$name.': '.get_class($e).': '.$e->getMessage().PHP_EOL;
    }
};

$tz = Configuration::timezone();
$today = \Carbon\Carbon::today($tz);
$day = fn (int $daysAgo) => $today->copy()->subDays($daysAgo)->toDateString();
$counts = fn () => [
    'orders' => DB::table('orders')->count(),
    'order_menus' => DB::table('order_menus')->count(),
    'order_totals' => DB::table('order_totals')->count(),
    'payment_logs' => DB::table('payment_logs')->count(),
    'addresses' => DB::table('addresses')->count(),
    'status_history' => DB::table('status_history')->count(),
    'reservations' => DB::table('reservations')->count(),
    'reservation_tables' => DB::table('reservation_tables')->count(),
    'cart' => DB::table('igniter_cart_cart')->count(),
    'notifications' => DB::table('notifications')->count(),
    'runs' => DB::table(Cleanup::RUNS_TABLE)->count(),
];
$before = $counts();

$final = (array) setting('completed_order_status', []);
$finalStatus = (int) ($final[0] ?? 0);
$canceled = (array) setting('canceled_order_status', []);
$canceledStatus = (int) ($canceled[0] ?? 0);
$openStatus = (int) DB::table('statuses')->where('status_for', 'order')->whereNotIn('status_id', array_filter([$finalStatus, $canceledStatus]))->value('status_id');

$order = function (string $date, int $status, int $processed, array $extra = []) use ($day): int {
    $id = DB::table('orders')->insertGetId([
        'customer_id' => null, 'first_name' => 'Test', 'last_name' => 'Person', 'email' => 'person@example.test',
        'telephone' => '+4900000', 'location_id' => 1, 'address_id' => null, 'cart' => '[]', 'total_items' => 1,
        'comment' => 'no onions', 'payment' => 'cod', 'order_type' => 'collection', 'order_time' => '18:00',
        'order_date' => $date, 'order_total' => 12.5, 'status_id' => $status, 'ip_address' => '203.0.113.5',
        'user_agent' => 'checks', 'hash' => bin2hex(random_bytes(16)), 'processed' => $processed,
        'created_at' => now(), 'updated_at' => now(),
    ] + $extra);
    DB::table('order_menus')->insert(['order_id' => $id, 'menu_id' => 1, 'name' => 'Burger', 'quantity' => 1, 'price' => 12.5, 'subtotal' => 12.5]);
    DB::table('order_totals')->insert(['order_id' => $id, 'code' => 'total', 'title' => 'Total', 'value' => 12.5, 'priority' => 1]);
    DB::table('payment_logs')->insert(['order_id' => $id, 'payment_name' => 'Stripe', 'payment_code' => 'stripe', 'message' => 'ok', 'request' => '{"name":"Test Person"}', 'response' => '{"card":"4242"}', 'is_success' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('status_history')->insert(['object_type' => 'orders', 'object_id' => $id, 'status_id' => $status, 'notify' => 0, 'comment' => 'mail to person@example.test', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
};
$guestAddress = function (int $orderId): int {
    $aid = DB::table('addresses')->insertGetId(['customer_id' => null, 'address_1' => 'Teststr. 1', 'city' => 'Bad Toelz', 'postcode' => '83646', 'country_id' => 81, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('orders')->where('order_id', $orderId)->update(['address_id' => $aid]);

    return $aid;
};
$reservation = function (string $date, string $email = 'guest@example.test'): int {
    $id = DB::table('reservations')->insertGetId([
        'location_id' => 1, 'table_id' => 0, 'guest_num' => 2, 'occasion_id' => 0, 'customer_id' => null,
        'first_name' => 'Res', 'last_name' => 'Guest', 'email' => $email, 'telephone' => '1', 'comment' => 'window',
        'reserve_time' => '19:00', 'reserve_date' => $date, 'status_id' => 1, 'hash' => bin2hex(random_bytes(16)),
        'ip_address' => '203.0.113.6', 'user_agent' => 'checks', 'processed' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('status_history')->insert(['object_type' => 'reservations', 'object_id' => $id, 'status_id' => 1, 'notify' => 0, 'comment' => 'link to '.$email, 'created_at' => now(), 'updated_at' => now()]);

    return $id;
};
$rules = function (array $override): void {
    config(array_merge([
        'datacleanup.enabled' => true, 'datacleanup.dry_run' => false, 'datacleanup.run_at' => '00:00',
        'datacleanup.orders.mode' => 'anonymize', 'datacleanup.orders.after_days' => 1, 'datacleanup.orders.include_open' => false,
        'datacleanup.orders.unfinished_after_hours' => 24, 'datacleanup.orders.report_open_after_days' => 7,
        'datacleanup.orders.purge_anonymized_after_days' => 0, 'datacleanup.orders.related_tables' => ['printorders_jobs' => 'order_id', 'no_such_table' => 'order_id'],
        'datacleanup.reservations.mode' => 'anonymize', 'datacleanup.reservations.after_days' => 1, 'datacleanup.reservations.purge_anonymized_after_days' => 0,
        'datacleanup.carts_after_hours' => 1, 'datacleanup.notifications_after_days' => 30, 'datacleanup.table_holds_after_hours' => 24,
    ], $override));
};

DB::beginTransaction();
try {
    $rules([]);

    // --- configuration validation
    $check('config_rejects_string_boolean', function () use ($rules) {
        $rules(['datacleanup.dry_run' => 'false']);
        try { Configuration::rules(); } catch (\RuntimeException) { return true; } finally { config(['datacleanup.dry_run' => false]); }
        return false;
    });
    $check('config_rejects_unknown_mode', function () {
        config(['datacleanup.orders.mode' => 'purge']);
        try { Configuration::rules(); } catch (\RuntimeException) { return true; } finally { config(['datacleanup.orders.mode' => 'anonymize']); }
        return false;
    });
    $check('config_rejects_after_days_zero', function () {
        config(['datacleanup.orders.after_days' => 0]);
        try { Configuration::rules(); } catch (\RuntimeException) { return true; } finally { config(['datacleanup.orders.after_days' => 1]); }
        return false;
    });
    $check('config_rejects_bad_related_table', function () {
        config(['datacleanup.orders.related_tables' => ['x; drop' => 'order_id']]);
        try { Configuration::rules(); } catch (\RuntimeException) { return true; } finally { config(['datacleanup.orders.related_tables' => ['printorders_jobs' => 'order_id', 'no_such_table' => 'order_id']]); }
        return false;
    });
    $check('config_rejects_bad_run_at', function () {
        config(['datacleanup.run_at' => '24:00']);
        try { Configuration::runAt(); } catch (\RuntimeException) { return true; } finally { config(['datacleanup.run_at' => '00:00']); }
        return false;
    });

    // --- orders: anonymize
    $oldDone = $order($day(3), $finalStatus, 1, ['delivery_comment' => 'ring twice']);
    $addr = $guestAddress($oldDone);
    $oldOpen = $order($day(3), $openStatus, 1);
    $todayDone = $order($day(0), $finalStatus, 1);
    $futureDone = $order($today->copy()->addDay()->toDateString(), $finalStatus, 1);
    $r1 = Cleanup::run(false, ['orders']);

    $check('anonymize_old_completed_order', function () use ($oldDone) {
        $o = DB::table('orders')->where('order_id', $oldDone)->first();
        return $o->email === Cleanup::EMAIL && $o->first_name === Cleanup::FIRST_NAME && $o->telephone === '' && $o->comment === ''
            && $o->ip_address === '' && $o->user_agent === '' && (int) $o->address_id === 0 && $o->delivery_comment === null;
    });
    $check('anonymize_keeps_items_and_totals', fn () => DB::table('order_menus')->where('order_id', $oldDone)->count() === 1 && DB::table('order_totals')->where('order_id', $oldDone)->count() === 1);
    $check('anonymize_deletes_guest_address', fn () => DB::table('addresses')->where('address_id', $addr)->doesntExist());
    $check('anonymize_clears_history_comment', fn () => DB::table('status_history')->where('object_type', 'orders')->where('object_id', $oldDone)->value('comment') === '');
    $check('anonymize_clears_payment_payloads', function () use ($oldDone) {
        $p = DB::table('payment_logs')->where('order_id', $oldDone)->first();
        return $p && $p->request === null && $p->response === null && $p->message === 'ok';
    });
    $check('anonymize_skips_open_order', fn () => DB::table('orders')->where('order_id', $oldOpen)->first()->email === 'person@example.test');
    $check('anonymize_skips_today_and_future', fn () => DB::table('orders')->where('order_id', $todayDone)->first()->email === 'person@example.test' && DB::table('orders')->where('order_id', $futureDone)->first()->email === 'person@example.test');
    $check('anonymize_counts', fn () => $r1['counts']['orders_anonymized'] === 1 && $r1['counts']['orders_open_old'] === 0);
    $check('anonymize_second_run_idempotent', fn () => Cleanup::run(false, ['orders'])['counts']['orders_anonymized'] === 0);

    // --- orders: open report + include_open delete
    $veryOldOpen = $order($day(10), $openStatus, 1);
    $check('open_order_reported_not_touched', function () use ($veryOldOpen) {
        $r = Cleanup::run(false, ['orders']);
        return $r['counts']['orders_open_old'] === 1 && count($r['notes']) === 1 && DB::table('orders')->where('order_id', $veryOldOpen)->first() !== null;
    });
    $check('delete_mode_include_open_removes_everything', function () use ($veryOldOpen, $oldOpen, $todayDone) {
        DB::table('printorders_jobs')->insert(['order_id' => $veryOldOpen, 'dedup' => 'checks-'.Str::random(8), 'state' => 'sent']);
        config(['datacleanup.orders.mode' => 'delete', 'datacleanup.orders.include_open' => true]);
        $r = Cleanup::run(false, ['orders']);
        config(['datacleanup.orders.mode' => 'anonymize', 'datacleanup.orders.include_open' => false]);
        return $r['counts']['orders_deleted'] >= 2
            && DB::table('orders')->whereIn('order_id', [$veryOldOpen, $oldOpen])->doesntExist()
            && DB::table('order_menus')->whereIn('order_id', [$veryOldOpen, $oldOpen])->doesntExist()
            && DB::table('order_totals')->whereIn('order_id', [$veryOldOpen, $oldOpen])->doesntExist()
            && DB::table('payment_logs')->whereIn('order_id', [$veryOldOpen, $oldOpen])->doesntExist()
            && DB::table('status_history')->where('object_type', 'orders')->whereIn('object_id', [$veryOldOpen, $oldOpen])->doesntExist()
            && DB::table('printorders_jobs')->where('order_id', $veryOldOpen)->doesntExist()
            && DB::table('orders')->where('order_id', $todayDone)->first() !== null;
    });

    // --- orders: purge anonymized
    $purged = $order($day(400), $finalStatus, 1, ['email' => Cleanup::EMAIL, 'first_name' => Cleanup::FIRST_NAME, 'last_name' => Cleanup::LAST_NAME]);
    $kept = $order($day(100), $finalStatus, 1, ['email' => Cleanup::EMAIL, 'first_name' => Cleanup::FIRST_NAME, 'last_name' => Cleanup::LAST_NAME]);
    $check('purge_anonymized_after_retention', function () use ($purged, $kept) {
        config(['datacleanup.orders.purge_anonymized_after_days' => 365]);
        $r = Cleanup::run(false, ['orders']);
        config(['datacleanup.orders.purge_anonymized_after_days' => 0]);
        return $r['counts']['orders_purged'] === 1
            && DB::table('orders')->where('order_id', $purged)->first() === null && DB::table('order_menus')->where('order_id', $purged)->doesntExist()
            && DB::table('orders')->where('order_id', $kept)->first() !== null;
    });

    // --- orders: unfinished checkouts
    $unfOld = $order($day(0), 0, 0);
    DB::table('orders')->where('order_id', $unfOld)->update(['created_at' => now()->subHours(30)]);
    $unfNew = $order($day(0), 0, 0);
    $check('unfinished_old_deleted_new_kept', function () use ($unfOld, $unfNew) {
        $r = Cleanup::run(false, ['orders']);
        return $r['counts']['orders_unfinished_deleted'] === 1 && DB::table('orders')->where('order_id', $unfOld)->first() === null && DB::table('orders')->where('order_id', $unfNew)->first() !== null;
    });
    $check('mode_off_touches_nothing', function () use ($unfNew) {
        DB::table('orders')->where('order_id', $unfNew)->update(['created_at' => now()->subHours(30)]);
        config(['datacleanup.orders.mode' => 'off']);
        $r = Cleanup::run(false, ['orders']);
        config(['datacleanup.orders.mode' => 'anonymize']);
        return $r['counts']['orders_unfinished_deleted'] === 0 && DB::table('orders')->where('order_id', $unfNew)->first() !== null;
    });

    // --- reservations, including a batch larger than one page
    $resOld = $reservation($day(2));
    $resToday = $reservation($day(0));
    $ids = [];
    for ($i = 0; $i < 1100; $i++) {
        $ids[] = $reservation($day(2), 'bulk'.$i.'@example.test');
    }
    $check('reservations_anonymized_in_batches', function () use ($resOld, $resToday, $ids) {
        $r = Cleanup::run(false, ['reservations']);
        $still = DB::table('reservations')->whereIn('reservation_id', $ids)->where('email', '<>', Cleanup::EMAIL)->count();
        $o = DB::table('reservations')->where('reservation_id', $resOld)->first();
        return $r['counts']['reservations_anonymized'] === 1101 && $still === 0
            && $o->email === Cleanup::EMAIL && $o->first_name === Cleanup::FIRST_NAME && $o->comment === '' && (int) $o->guest_num === 2
            && DB::table('reservations')->where('reservation_id', $resToday)->first()->email === 'guest@example.test'
            && DB::table('status_history')->where('object_type', 'reservations')->where('object_id', $resOld)->value('comment') === '';
    });
    $check('reservations_delete_mode', function () use ($resOld, $resToday) {
        DB::table('reservation_tables')->insert(['reservation_id' => $resOld, 'dining_table_id' => 1, 'table_id' => 1]);
        config(['datacleanup.reservations.mode' => 'delete']);
        $r = Cleanup::run(false, ['reservations']);
        config(['datacleanup.reservations.mode' => 'anonymize']);
        return $r['counts']['reservations_deleted'] >= 1101 && DB::table('reservations')->where('reservation_id', $resOld)->first() === null
            && DB::table('reservation_tables')->where('reservation_id', $resOld)->doesntExist()
            && DB::table('reservations')->where('reservation_id', $resToday)->first() !== null;
    });

    // --- misc
    DB::table('igniter_cart_cart')->insert([
        ['identifier' => 'checks-old', 'instance' => 'default', 'data' => '[]', 'created_at' => now()->subHours(5), 'updated_at' => now()->subHours(5)],
        ['identifier' => 'checks-new', 'instance' => 'default', 'data' => '[]', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('notifications')->insert([
        ['id' => (string) Str::uuid(), 'type' => 'checks', 'notifiable_type' => 'users', 'notifiable_id' => 1, 'data' => '{}', 'created_at' => now()->subDays(40), 'updated_at' => now()->subDays(40)],
        ['id' => (string) Str::uuid(), 'type' => 'checks', 'notifiable_type' => 'users', 'notifiable_id' => 1, 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $check('misc_old_rows_deleted_new_kept', function () {
        $r = Cleanup::run(false, ['misc']);
        return $r['counts']['carts_deleted'] === 1 && $r['counts']['notifications_deleted'] === 1
            && DB::table('igniter_cart_cart')->where('identifier', 'checks-new')->exists()
            && DB::table('notifications')->where('type', 'checks')->count() === 1;
    });

    // --- dry run
    $dryOrder = $order($day(3), $finalStatus, 1);
    $check('dry_run_counts_but_changes_nothing', function () use ($dryOrder) {
        $r = Cleanup::run(true, ['orders']);
        $o = DB::table('orders')->where('order_id', $dryOrder)->first();
        return $r['counts']['orders_anonymized'] === 1 && $o->email === 'person@example.test';
    });
    $check('every_run_is_logged', fn () => DB::table(Cleanup::RUNS_TABLE)->count() > 0);
} finally {
    DB::rollBack();
}

$check('rollback_left_no_trace', fn () => $counts() == $before);

foreach ($results as $name => $ok) {
    echo str_pad($name, 46).($ok ? 'true' : 'false').PHP_EOL;
}
$passed = count(array_filter($results));
echo ($passed === count($results) ? 'PASSED: ' : 'FAILED: ').$passed.'/'.count($results).PHP_EOL;
