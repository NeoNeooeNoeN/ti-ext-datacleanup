# Installation

DataCleanup 0.2.0-alpha is experimental software.
Use an isolated development environment with synthetic data.

## Requirements

- TastyIgniter 4.6
- TastyIgniter Cart 4.9
- TastyIgniter Reservation 4.x
- PHP 8.3 or compatible
- A working scheduler (`php artisan schedule:run` every minute)

## Manual installation

Place the extension files in:

    extensions/datacleanup/retention/

From the TastyIgniter application directory, run:

    php artisan optimize:clear
    php artisan tinker --execute="\$m = resolve(Igniter\System\Classes\ExtensionManager::class); \$m->loadExtensions(); \$m->installExtension('datacleanup.retention', '0.1.0-alpha');"
    php artisan optimize:clear
    php artisan datacleanup:run --rules

Alternatively install it from the admin panel under System > Extensions.
TastyIgniter 4 has no `extension:install` artisan command;
`igniter:extension-install` only works for marketplace packages.

The extension is disabled and in dry-run mode by default.
The run history table `datacleanup_runs` is created on the first run,
or explicitly with `php artisan datacleanup:run --install`.

## Configuration

Review config.php before enabling. Boolean settings must use
actual PHP true or false values, not strings.

| Setting | Description |
| --- | --- |
| enabled | Enable the scheduled runs |
| dry_run | Count and log only, never change data |
| run_at | Daily run time HH:MM in the TastyIgniter timezone setting |
| orders.mode | delete, anonymize or off |
| orders.after_days | Order date at least this many days in the past (minimum 1) |
| orders.include_open | Also orders without a final status once their day is over |
| orders.unfinished_after_hours | Delete abandoned checkouts after this many hours, 0 = never |
| orders.report_open_after_days | Report protected open orders older than this |
| orders.purge_anonymized_after_days | Hard-delete anonymized orders after this many days, 0 = never |
| orders.related_tables | Extra table => order id column pairs deleted with an order |
| reservations.mode | delete, anonymize or off |
| reservations.after_days | Reservation date at least this many days in the past (minimum 1) |
| reservations.purge_anonymized_after_days | Hard-delete anonymized reservations, 0 = never |
| carts_after_hours | Delete stored carts of logged-in customers after this many hours, 0 = never. Guest carts live in the PHP session (SESSION_LIFETIME) |
| notifications_after_days | Delete admin notifications after this many days, 0 = never |
| table_holds_after_hours | Delete expired table holds after this many hours, 0 = never |

Invalid values abort every run with an error message.
Verify `completed_order_status` and `canceled_order_status` in
your TastyIgniter settings; with `include_open` = false only orders
in one of these statuses are cleaned.

After configuration changes, run:

    php artisan optimize:clear
    php artisan datacleanup:run --rules

## Recommended rollout

1. Keep `enabled` = false. Run `php artisan datacleanup:run --dry-run`
   and check the counts.
2. Set `enabled` = true, keep `dry_run` = true. Let the scheduler run
   for a few days and read `php artisan datacleanup:run --history`.
3. Set `dry_run` = false.

## Available commands

    php artisan datacleanup:run                # scheduled behaviour (honours enabled and dry_run)
    php artisan datacleanup:run --install      # create the run history table only
    php artisan datacleanup:run --rules        # effective rules
    php artisan datacleanup:run --dry-run      # count only
    php artisan datacleanup:run --force        # change data now, regardless of enabled/dry_run
    php artisan datacleanup:run --history      # recent runs
    php artisan datacleanup:run --only=misc    # subset: orders, reservations, misc

The scheduler runs `--only=orders,reservations` daily at `run_at`
and `--only=misc` hourly.

## Example: delete orders the day after pickup, carts after one hour

    'enabled' => true,
    'dry_run' => false,
    'run_at' => '00:00',
    'orders' => [
        'mode' => 'delete',
        'after_days' => 1,
        'include_open' => true,
        ...
    ],
    'carts_after_hours' => 1,

An order for pickup today is deleted tomorrow at 00:00.
An order placed today for pickup tomorrow is deleted the day after tomorrow at 00:00.

## What is touched

Anonymize (orders): first_name, last_name, email, telephone, comment,
delivery_comment, ip_address, user_agent, address_id; guest addresses
without a customer account; status_history comments; payment_logs
request and response.

Delete (orders): orders, order_menus, order_menu_options, order_totals,
payment_logs, status_history, assignable_logs, guest addresses,
configured related tables.

Anonymize (reservations): first_name, last_name, email, telephone,
comment, ip_address, user_agent; status_history comments.

Delete (reservations): reservations, reservation_tables, status_history,
assignable_logs.

Customer accounts and their saved addresses are never changed.

## Check suite (development installations only)

    php artisan datacleanup:run --install
    php artisan tinker --execute="require 'extensions/datacleanup/retention/tests/checks.php';"

Expected: `PASSED: 25/25`. The suite seeds synthetic orders and
reservations inside one transaction and rolls it back; configuration
is overridden in memory and config.php is not changed. Do not run it
against production data anyway.

## Known limitations

- Tested once in an isolated Docker environment, not in production.
- Anonymized orders show "Guest Anonymized" and
  `anonymized@datacleanup.invalid` in the admin panel.
- Mail logs outside the database (for example Mailpit or a mail
  provider) are not cleaned.
- Application and web server logs are not cleaned.
- Customer accounts are not cleaned.
- No administration interface yet.

Back up the database before the first live run.
