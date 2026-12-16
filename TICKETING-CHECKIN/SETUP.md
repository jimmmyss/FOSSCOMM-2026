# Setup and Deployment

## Requirements

- PHP 8.1+ with MySQLi, OpenSSL, JSON, mbstring, and cURL
- MySQL 8+ or MariaDB with InnoDB
- Composer 2
- HTTPS-enabled web server (Apache or Nginx with PHP-FPM)

SMTP is required for email delivery. Turnstile and Apple/Google Wallet credentials are optional.

## 1. Get the code and dependencies

```sh
git clone <repository-url> fosscomm-checkin
cd fosscomm-checkin
composer install --no-dev --optimize-autoloader
```

Do not upload `vendor/` from another machine if its PHP platform differs; install dependencies on the target server.

## Local development

Use a private, disposable development database and test-only credentials. PHP's built-in server can be used for local development after configuration and database setup:

```sh
php -S 127.0.0.1:8080
```

Open `http://127.0.0.1:8080` only on your local machine. The built-in server is for development, not production. Do not copy production attendee data or signing keys into a development checkout.

## 2. Configure the application

Create the private runtime configuration from the safe template:

```sh
cp config.example.php config.php
chmod 600 config.php
```

The repository intentionally does not include `config.php`; every developer/deployment creates their own private copy. If one already exists, preserve it and verify its values rather than overwriting it.

Set the environment variables consumed by `config.example.php` in your hosting panel, service manager, or deployment secret store **before starting PHP**. At minimum configure `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, and `DB_NAME`. For real email sending configure `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_AUTH`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_FROM_EMAIL`, and `SMTP_REPLY_TO`. Configure `APP_API_KEY` and `FORMS_IMPORT_KEY` with independently generated high-entropy values if those integrations are used.

Additional optional variables for Turnstile, Wallet, site URLs, venue Wi-Fi and event details are documented inline in `config.example.php`. PHP does not automatically load `.env` files in this project; use actual process environment variables or configure values in the ignored `config.php`. Never put production values in `.env.example`, source code, issue reports, or screenshots.

Keep `config.php` outside the public document root when your hosting layout allows it; otherwise deny direct HTTP access to it. Do not overwrite an existing production config while deploying.

## 3. Create and initialize the database

Create a dedicated database and least-privilege database user, then import the schema. See [Database guide](docs/DATABASE.md) for commands, permissions, first administrator creation, and upgrades.

```sh
mysql -u <database-admin> -p -e 'CREATE DATABASE fosscomm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
mysql -u <database-admin> -p fosscomm < db/schema.sql
```

The SQL file does not create default login accounts. Create the first admin before opening the application to users.

## 4. Configure the web server

Set the document root to the application directory, enable HTTPS, and deny web access to dotfiles, `config.php`, `composer.*` where appropriate, `db/`, migration scripts, and private Wallet files. Only the PHP app's intended pages and static assets should be public. Ensure PHP can read the application and write only to explicitly designated runtime/cache locations.

For Apache, enable the required rewrite/access controls in the site configuration. For Nginx, use explicit location rules to deny dotfiles and sensitive configuration/SQL paths. Do not rely on obscurity or a nonstandard filename as access control.

## 5. Verify deployment

1. Visit the HTTPS site and sign in with the administrator account you created.
2. Create a scanner account in the admin UI and verify access on the scanner page.
3. Test a check-in using a non-production/test attendee.
4. If configured, use the admin email test and verify delivery.
5. Confirm logs and database backups are private and excluded from Git.

## Secrets and incident response

Never commit passwords, API keys, `.env`/`config.php`, attendee data, private keys, certificates, or Wallet service-account credentials. `.gitignore` is a safety net, not a way to remove files already tracked. If a credential was exposed, revoke/rotate it with its provider and update deployment secrets. If sensitive data entered Git history, purge it from history and coordinate a force-push with collaborators; assume the old value is compromised even after history cleanup.

## Updating

Back up the database first. Review each migration script before running it, run it once in staging, then deploy and run the required migration in production. Keep the existing private `config.php` and signing materials across releases; do not replace them with repository templates.

## Preparing a GitHub release

This checkout has previously contained local configuration and Apple/Google Wallet credential files. Before publishing, first accept the local Xcode license so Git works, then inspect both the index and **all refs/history**. `.gitignore` does not untrack files already committed. If sensitive files are tracked or occur in history, revoke/rotate the affected credentials and certificates, remove them from Git history with a history-rewrite tool, and coordinate the required force-push with collaborators. Do not push this checkout publicly until that review and cleanup are complete.

After Git is available, review at minimum:

```sh
git status --short
git ls-files | grep -Ei '(^|/)(config\.php|service_account\.json)$|\.(key|pem|p12|pfx|csr|cer|crt)$'
git log --all --oneline -- config.php wallet/google/service_account.json passkey.key passcertificate.pem pass.cer pass.csr wallet/apple
```

Also inspect event and report files for information that should not be public, and use a secret scanner before the first push. The repository's event report contains operational attendance statistics; keep it private unless the organizers explicitly approve publication. Before pushing, confirm no attendee exports, database dumps, logs, local config, service-account keys, or certificate/private-key material is staged.