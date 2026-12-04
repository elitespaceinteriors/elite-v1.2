# Backup and restore

## Scope and current verification

The application now generates database, full-directory, and combined ZIP archives, keeps private local copies, uploads each archive to every enabled external destination, and records run results. The full-directory archive includes the `.env` file and application secrets because it is a complete application-directory snapshot. Keep external destinations private, use provider-side encryption at rest and TLS, restrict access, and preserve the original `APP_KEY` separately. The local backup folder is outside the web root but is not encrypted by the application. No production backup or restore drill has been executed; perform the first restore in an isolated staging environment before launch.

## Backup set

The application stores generated ZIP files under `storage/app/private/backups` and excludes this directory from its own full-directory archive to prevent recursion. The archive includes installed dependencies and the built assets. It skips Git metadata, generated build ZIPs, framework caches/sessions/views, and logs. The full-directory ZIP includes `.env`; treat every backup as a secret-bearing artifact and verify provider-side encryption before enabling a destination. Keep the original Laravel `APP_KEY` protected separately; losing it prevents decryption of app-managed settings.

Capture, with one shared timestamp:

- MySQL/MariaDB database dump, including schema, indexes, foreign keys, settings, revisions, and audit rows.
- `storage/app/private` contents, preserving relative paths and ownership metadata.
- Generated quotation/PO documents if retention policy requires them.
- The release identifier and migration state are included in the archive manifest. The full-directory archive includes `.env`; its confidentiality depends on private storage controls and encryption at rest.
- Application key recovery reference and secret rotation records, stored in the separate secret manager.

The application database archive is a logical SQL dump written through the configured MySQL/MariaDB or SQLite connection. It includes base table definitions and rows. Review restore compatibility with the target database version before use.

```shell
mysqldump --defaults-extra-file=<protected-client-config> --single-transaction --routines --triggers <database-name> > <timestamped-database-file>.sql
```

Archive private storage separately, preserving permissions:

```shell
tar -czf <timestamped-private-storage-archive>.tar.gz -C <application-root>/storage/app private
```

External storage disk credentials remain deployment-managed through Laravel filesystem configuration. The admin page accepts one or more destinations using these preconfigured remote disks and path prefixes, and validates write/read/delete access before enabling each destination. Record artifact checksums, completion time, size, and retention expiry without recording credentials or business-row contents.

## Restore drill

1. Provision an isolated staging host and a new empty database. Do not target production during a restore drill.
2. Select the database dump and private-file archive from the same backup timestamp. Verify their checksums and access permissions.
3. Restore the matching release and deployment configuration from secret management. Restore the original `APP_KEY` into the protected environment before loading encrypted settings.
4. Import the database into the empty staging database using a least-privilege restore account. Extract private files to `storage/app/private`; keep them outside the public web root.
5. Confirm file ownership, Laravel storage permissions, environment values, database connection, and migration state. Do not run migrations from a different release against the restored snapshot until the rollback plan is reviewed.
6. Bring the application up in staging and verify login, private-file authorization, quotation/revision integrity, PO links, audit visibility, and application-managed settings.
7. Record restore start/end time, detected errors, and whether the recovery objective was met. Remove the isolated data securely after the drill according to the organization's retention rules.

## Recovery and rollback

Before a release, retain the previous release artifact and a pre-change database/files snapshot. If a deployment fails, place the affected environment in maintenance mode, stop queue workers, restore the matching database and private-file set to the same release point, restore the matching configuration/key, then restart workers and verify application health. Do not roll the database back by deleting migration rows or dropping tables manually. Database rollback steps must be assessed for data loss before execution.

Rotate database, Entra, SMTP, and storage credentials through the secret manager after suspected exposure. Preserve the old application encryption key until encrypted setting re-encryption has been explicitly planned and verified.

## Operations and remaining verification

- At least one schedule must be enabled. The admin page supports selected weekdays for daily jobs, one weekday for weekly jobs, and the 1st and/or 15th for monthly jobs. It applies the local Laravel timezone and requires the hosting scheduler to invoke `php artisan schedule:run` every minute (configure this in the host's scheduled-task panel).
- See [BACKUP_RETENTION_BEHAVIOR.md](BACKUP_RETENTION_BEHAVIOR.md) for exact retention behavior.
- Configure external storage disks in the deployment environment; the built-in S3 disk requires the Laravel Flysystem S3 adapter and valid credentials. The admin page only offers remote disks whose drivers are actually installed and constructible. The current dependency set does not include optional S3/FTP/SFTP adapters by default; if the deployment has none, external destination uploads cannot be enabled until an adapter is included in a later dependency-complete build. Multiple prefixes/destinations can share an installed disk. SMTP must be configured and verified before failure notifications can be delivered.
- No backup generation/upload or restore drill has been run against production or external services. Exercise the feature with a synthetic database and isolated test destinations, then perform a staging restore before launch.
- Hostinger MariaDB 11.8.9 connection and schema migration were verified. Hosting plan limits, web runtime, command-line access, private storage, and persistent worker support remain unverified.
- No backup job, restore command, production backup, or restore drill was run in this task.
