# Changelog

## 0.2.0-alpha - 2026-12-15

### Added

- `datacleanup:run --install` creates the run history table without running anything
- Check suite `tests/checks.php` (25 checks, runs inside one rolled-back transaction):
  configuration validation, anonymize/delete/purge/off for orders, open-order protection
  and reporting, abandoned checkouts, reservations in batches of more than 500 rows,
  reservation delete mode, carts and notifications, dry run, run history
- `tests/run-checks-docker.sh` to run the suite in a Docker Compose development container

### Tested

- All 25 checks pass against TastyIgniter 4.6.2, Cart 4.9.0, Reservation 4.3.0, PHP 8.3

## 0.1.0-alpha - 2026-12-15

### Added

- Daily anonymization or deletion of orders whose pickup/delivery day is over
- Daily anonymization or deletion of reservations whose date is over
- Deletion of abandoned checkouts after a configurable number of hours
- Hourly deletion of abandoned carts, admin notifications and expired table holds
- Optional hard deletion of anonymized rows after a retention period
- Protection of today's and future orders and reservations
- Optional protection of orders without a final status, with reporting
- Configurable related tables deleted together with an order
- Strict configuration validation
- Batched processing in short transactions
- Run history table `datacleanup_runs`
- CLI: `datacleanup:run` with `--rules`, `--dry-run`, `--force`, `--only`, `--history`

### Tested

- PHP 8.3 syntax check
- Isolated Docker environment, TastyIgniter 4.6.2, Cart 4.9.0, synthetic data:
  dry run, live deletion of 7 past orders with all child rows and PrintOrders jobs,
  reservation anonymization, protection of today's and future records,
  deletion of an abandoned checkout, run history

### Fixed during testing

- `completed_order_status` / `canceled_order_status` may be stored as arrays; previously cast to 1
- Cart table is `igniter_cart_cart`, not `cart`
- `run_at` and "today" now use the TastyIgniter `timezone` setting; the application clock is usually UTC, so a 00:00 run would have missed the last hour of the local day
