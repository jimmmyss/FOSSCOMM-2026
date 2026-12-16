# Database Guide

The schema is in [`db/schema.sql`](../db/schema.sql). It creates the `admins`, `attendees`, `checkin_logs`, `audit_logs`, `email_templates`, and `system_settings` tables. It seeds editable email templates and settings, but **does not seed users or passwords**.

## Initialize a new database

Create a database and application user using your database administrator account. Use a unique database password and restrict the application account to the application database; do not use the database root account in `config.php`.

```sql
CREATE DATABASE fosscomm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'fosscomm_app'@'localhost' IDENTIFIED BY '<set-a-unique-secret-outside-this-file>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
  ON fosscomm.* TO 'fosscomm_app'@'localhost';
```

Import the schema:

```sh
mysql -u <database-admin> -p fosscomm < db/schema.sql
```

Set `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, and `DB_NAME` for PHP. The database host/user must match the grant above (adjust `'localhost'` if PHP connects from another host).

## Create the first administrator

Generate a password hash with PHP; enter a unique password interactively so it is not saved in shell history:

```sh
php -r '$p = readline("New administrator password: "); if (strlen($p) < 12) { fwrite(STDERR, "Use at least 12 characters.\n"); exit(1); } echo password_hash($p, PASSWORD_DEFAULT), PHP_EOL;'
```

Insert the resulting hash (not the password) using a protected database session. Replace the placeholders locally; do not commit the completed statement or hash.

```sql
INSERT INTO admins (username, password_hash, full_name, role)
VALUES ('<unique-admin-username>', '<PHP-generated-password-hash>', '<Administrator name>', 'admin');
```

After login, create scanner accounts through the admin user-management screen. Use unique passwords of at least 12 characters.

## Backups and migrations

Back up before schema changes. Restrict backup access because attendee and audit data are personal/sensitive information; encrypt backups at rest and define retention/deletion periods.

```sh
mysqldump --single-transaction -u <database-user> -p fosscomm > fosscomm-backup.sql
```

Restore only into a controlled environment and never commit database exports. Root-level `migrate_*.php` scripts are one-off migrations: inspect the SQL and prerequisites in each file, take a backup, test against a copy, and run once using the documented CLI/web context for that specific script. Do not assume migrations are safe to rerun.

## Table overview

- `admins`: login hashes and admin/scanner roles.
- `attendees`: registration and ticket metadata; avoid exporting names/emails unnecessarily.
- `checkin_logs`: timestamped scan events by day, location, operator, and device.
- `audit_logs`: security/admin actions; protect IP addresses and user-agent data.
- `email_templates`: editable outbound email templates.
- `system_settings`: application settings and email triggers; treat values as potentially sensitive.