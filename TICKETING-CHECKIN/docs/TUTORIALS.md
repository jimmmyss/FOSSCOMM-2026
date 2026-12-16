# Tutorials

## Event staff: check in an attendee

1. Sign in with an administrator or scanner account over HTTPS.
2. Open the scanner view and select the correct event day/location.
3. Scan the attendee's ticket QR code. If scanning fails, use the approved manual lookup/check-in flow.
4. Confirm the result before moving to the next attendee. Avoid sharing screenshots containing names, ticket codes, or email addresses.
5. Escalate duplicate/invalid tickets to an administrator; do not create a replacement registration without checking the attendee record.

## Administrators: add a scanner

1. Sign in as an administrator.
2. Open user management and create a named account with the **Scanner** role.
3. Give the volunteer their password through a private channel; never post credentials in chat or documentation. The current application does not provide self-service password change, so use the admin reset-password action to replace a credential when needed.
4. Disable or remove accounts after the event, and reset credentials if they may have been exposed.

## Administrators: review attendance

Use the registration attendance report in the admin interface. It summarizes registration and attendance by configured event day and offers a CSV export with attendee-level details. Treat the export as sensitive personal data: store it securely, share only with authorized organizers, and delete it when no longer needed.

## Developers: local setup and changes

1. Follow [SETUP.md](../SETUP.md), using a disposable local database and test credentials.
2. Install Composer dependencies with `composer install`.
3. Apply `db/schema.sql` to the local database and create a local administrator using [DATABASE.md](DATABASE.md).
4. Make a change and run `php -l path/to/changed-file.php` on modified PHP files. Exercise login, check-in, and relevant admin flows locally before deployment.
5. Never use production attendee exports, production credentials, or Wallet signing keys in a development environment.

## Developers: email templates

Templates and trigger settings are seeded from `db/schema.sql`, stored in `email_templates` / `system_settings`, and editable in the admin UI. Preview and test messages only with addresses you control. Back up the database before using a template-rebuild utility because it may overwrite customized template content.