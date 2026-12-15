# Security Policy

## Supported versions

DataCleanup is currently alpha software.

No production security guarantees are provided.

## Reporting vulnerabilities

Please use GitHub private vulnerability reporting if available.

Do not include customer information, credentials,
database exports or real orders in public issues.

## Deployment recommendations

- Back up the database before the first live run.
- Keep dry_run enabled until the counts have been reviewed.
- Verify order status IDs before enabling include_open = false logic.
- Check legal retention requirements before using delete mode.
- Protect application logs; they contain run counts but no customer data.
- Do not commit credentials or environment files.

## Data protection notes

- Anonymized rows are marked with the email address
  `anonymized@datacleanup.invalid` and cannot be restored.
- Deleted rows cannot be restored except from a backup.
- Backups taken before a run still contain the customer data.
  Apply your retention rules to backups as well.

DataCleanup is not a legal compliance tool.
