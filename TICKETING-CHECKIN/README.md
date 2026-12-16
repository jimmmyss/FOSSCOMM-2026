# FOSSCOMM Ticketing & Check-in

PHP/MySQL back office for attendee registration, QR-code check-in, email notifications, and optional Apple/Google Wallet passes.

## Documentation

- [Setup and deployment](SETUP.md)
- [Database schema, initialization, and migrations](docs/DATABASE.md)
- [Operator and development tutorials](docs/TUTORIALS.md)

## At a glance

- PHP 8.1+ and MySQLi; MySQL or MariaDB
- Composer dependencies: PHPMailer and Endroid QR Code
- Optional SMTP, Cloudflare Turnstile, and Wallet provider configuration
- Never commit `config.php`, credentials, attendee exports, service-account JSON, or signing keys

Follow [SETUP.md](SETUP.md) before running the application. The SQL schema deliberately creates no default users: create the first administrator with a unique, securely generated password as described in the setup guide.

## Security / publishing

All credentials must be supplied through the deployment environment or a private local configuration file. If credentials were ever committed or shared, revoke/rotate them; removing them from the current checkout does not erase Git history. Before making a repository public, review the complete history and remove sensitive data from history if needed.

## License and contributions

No license has been selected for this repository. Until a `LICENSE` file is added by the copyright holder, all rights are reserved; do not assume the code is open source merely because it is hosted on GitHub. Contributions should be submitted as pull requests and must not include secrets, attendee data, production exports, or private Wallet material.