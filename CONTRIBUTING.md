# Contributing

Contributions to DataCleanup are welcome.

Please:

- Use synthetic test orders and reservations.
- Never include real customer information.
- Document changes and known limitations.
- Test PHP syntax before submitting changes.
- Keep every change to customer data explicit and configurable.
- Avoid modifying TastyIgniter core files.

Bug reports should include the TastyIgniter version,
PHP version and relevant anonymized error messages.

## Safety testing

Changes to the cleanup rules should be tested for:

- Orders and reservations dated today or in the future stay untouched
- Open orders stay untouched when include_open is false
- Dry run changes nothing and counts match the live run
- Invalid configuration values abort the run
- Batched processing on tables with more than 500 due rows
- Related tables that do not exist are skipped
- Fresh installation creates the run history table

Use an isolated database. Document which tests were actually performed.
