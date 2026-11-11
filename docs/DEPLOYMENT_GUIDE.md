# Deployment and Operations Guide

## Local XAMPP
- PHP 8.1+, MySQL 8+, Apache.
- Install Composer dependencies.
- Put project under htdocs.
- Set `.env`.
- Import schema.
- Create admin using CLI.
- Open `/public/`.

## Production VPS
Recommended: Ubuntu LTS, Apache/Nginx, PHP-FPM, MySQL 8, TLS certificate.
- Set document root to project `/public`.
- Deny direct web access to all non-public folders.
- Disable `APP_DEBUG`.
- Generate a strong APP_KEY.
- Use a dedicated MySQL user with only required database privileges.
- Store uploads outside web root and serve them through authenticated download routes.
- Configure log rotation, monitoring, backups and patching.
- Add rate limiting / MFA at reverse proxy or application level.
- Use an SMTP provider for notification delivery if implemented.

## Backup policy
- Daily encrypted database dump.
- Daily file backup for attachments and generated label files.
- Retain daily/weekly/monthly copies per company policy.
- Store at least one encrypted copy off-site.
- Test restore quarterly.
