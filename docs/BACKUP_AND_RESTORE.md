# Backup and restore

## Scope and current verification

Backups must cover the relational database, private uploaded files (resources, quotation images, and customer PO attachments), retained generated documents, deployment configuration, and the Laravel encryption key. Phase 3 does not run or configure backups. A fresh Hostinger MariaDB database now contains the migrated schema and synthetic reference/access data only; no production records or private files were loaded. No backup or restore drill has been executed; perform the first restore in an isolated staging environment before launch.

## Backup set

Store each backup set outside the web document root and outside `storage/app/public`. Restrict access to the operations team and encrypt the backup at rest using the hosting provider's approved key-management process. Keep the original Laravel `APP_KEY` protected separately; losing it prevents decryption of app-managed secrets and encrypted application data. Never store the raw key in the same unencrypted archive as the database.

Capture, with one shared timestamp:

- MySQL/MariaDB database dump, including schema, indexes, foreign keys, settings, revisions, and audit rows.
- `storage/app/private` contents, preserving relative paths and ownership metadata.
- Generated quotation/PO documents if retention policy requires them.
- The release identifier, migration state, and deployment-level environment values held in secret management. Exclude `.env` from web-accessible backups and do not place raw secrets in routine logs.
- Application key recovery reference and secret rotation records, stored in the separate secret manager.

Use a dedicated least-privilege database account. Supply credentials through a protected MySQL login path or deployment secret injection rather than command-line arguments or shell history. A generic database dump command is:

```shell
mysqldump --defaults-extra-file=<protected-client-config> --single-transaction --routines --triggers <database-name> > <timestamped-database-file>.sql
```

Archive private storage separately, preserving permissions:

```shell
tar -czf <timestamped-private-storage-archive>.tar.gz -C <application-root>/storage/app private
```

Encrypt and copy the completed set to the approved off-host backup location. Record checksums, completion time, size, and retention expiry without recording credentials or business-row contents.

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

## Operations not yet configured

- Backup schedule, retention duration, off-site destination, encryption mechanism, and recovery-time/objectives require organization decisions.
- Hostinger MariaDB 11.8.9 connection and schema migration were verified. Hosting plan limits, web runtime, command-line access, private storage, and persistent worker support remain unverified.
- No backup job, restore command, production backup, or restore drill was run in this task.
