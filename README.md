# DataCleanup for TastyIgniter

Scheduled deletion or anonymization of past orders, reservations
and abandoned carts for TastyIgniter 4.

Self-hosted. Cloud-free. Built for restaurants that do not want
to keep guest data longer than needed.

## Project status

Version: 0.1.0-alpha

This project is currently in active development.
Not yet recommended for production use.

Disabled and in dry-run mode by default.

## What it does

| Data | Rule (default) | Action |
| --- | --- | --- |
| Orders whose pickup/delivery day is over | daily at 00:00, order date at least 1 day in the past | anonymize (default) or delete |
| Orders whose day is today or later | never | untouched |
| Orders without a final status | protected by default (`include_open` = false), reported after 7 days | untouched |
| Abandoned checkouts (never paid or placed) | older than 24 hours | deleted |
| Reservations whose date is over | daily at 00:00, at least 1 day in the past | anonymize (default) or delete |
| Reservations today or later | never | untouched |
| Anonymized rows | `purge_anonymized_after_days`, default never | hard delete after retention period |
| Stored carts of logged-in customers | hourly, 24 hours after last change | deleted (guest carts live in the PHP session) |
| Admin notifications (contain guest names) | hourly, older than 30 days | deleted |
| Expired reservation table holds | hourly, older than 24 hours | deleted |
| Customer accounts | never | not part of this extension |

**Anonymize** keeps the order with items, totals, payment method, status
and status history. Only name, email, telephone, address, comments,
IP address and user agent are replaced. Payment gateway request and
response payloads are cleared.

**Delete** removes the whole record including items, totals, payment
logs, status history, assignment logs and rows in configured related
tables (for example PrintOrders print jobs).

Every run writes one row without customer data to the table
`datacleanup_runs`.

## Features

- Daily and hourly schedule via the TastyIgniter scheduler
- Dry-run mode, on by default
- Strict configuration validation: a typo aborts the run instead of deleting
- Batched processing with short transactions
- Raw table operations: no model events, no mails, no notifications
- Protection of today's and future orders and reservations
- Optional protection of orders without a final status
- Retention period for anonymized rows
- CLI with rules overview, dry run, forced run and run history
- Separate from any printing or order-processing extension

## Requirements

- TastyIgniter 4.6
- TastyIgniter Cart 4.9
- TastyIgniter Reservation 4.x
- PHP 8.3 or compatible

## Testing

Version 0.1.0-alpha has been tested in an isolated Docker environment
with TastyIgniter 4.6.2, Cart 4.9.0 and PHP 8.3 using synthetic data:
dry run, live deletion of past orders including items, totals, payment
logs, status history and PrintOrders jobs, reservation anonymization,
protection of today's and future orders and reservations, deletion of
abandoned checkouts, run history.

Not yet tested: anonymize mode for orders, purge of anonymized rows,
admin panel display of anonymized records, tables with more than
500 due rows.

Test in an isolated development environment with synthetic data first.

## Important

Deleting orders may conflict with legal record retention
requirements (for example 10 years for accounting records in Germany,
§ 147 AO). Use delete mode only when a separate cash register or
accounting system holds the fiscal records. Otherwise use anonymize
mode and set a retention period. Consult your tax advisor.

This extension is not a legal compliance tool.

## Roadmap

- [x] Order and reservation anonymization
- [x] Order and reservation deletion
- [x] Abandoned checkout, cart, notification and table hold cleanup
- [x] Dry run, forced run, rules overview, run history
- [x] First integration test in an isolated Docker environment
- [ ] Customer account cleanup (inactive accounts)
- [ ] Administration interface
- [ ] Automated regression test suite
- [ ] Composer distribution

## Installation

See [Installation Guide](docs/INSTALLATION.md).

## Contributing

Issues, suggestions and contributions are welcome.

## License

Released under the [MIT License](LICENSE).
