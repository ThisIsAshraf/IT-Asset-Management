# Linux Production Performance & Server Tuning Guide

**System:** IT Asset Management  
**Supported Linux Distributions:** RHEL, AlmaLinux, Rocky Linux, CentOS Stream, Ubuntu, Debian  
**Application Root:** `/var/www/nsg_asset`  
**Web & Runtime Stack:** Nginx + PHP-FPM + Zend OPcache + MariaDB

---

## Table of Contents

1. [Distribution Path & Service Matrix](#1-distribution-path--service-matrix)
2. [Performance Baseline & Architecture](#2-performance-baseline--architecture)
3. [Nginx JSON & Static Asset Gzip Compression](#3-nginx-json--static-asset-gzip-compression)
4. [PHP-FPM Process Pool Tuning](#4-php-fpm-process-pool-tuning)
5. [Zend OPcache & Composer Classmap Optimization](#5-zend-opcache--composer-classmap-optimization)
6. [MariaDB InnoDB Tuning & Telemetry Retention](#6-mariadb-innodb-tuning--telemetry-retention)
7. [Post-Deployment Verification Checklist](#7-post-deployment-verification-checklist)

---

## 1. Distribution Path & Service Matrix

File paths, web users, and service unit names differ between RHEL-family distributions (**RHEL, AlmaLinux, Rocky Linux, CentOS Stream**) and Debian-family distributions (**Ubuntu, Debian**):

| Component               | RHEL / AlmaLinux / Rocky / CentOS  | Ubuntu / Debian                                         |
| :---------------------- | :--------------------------------- | :------------------------------------------------------ |
| **Web User / Group**    | `nginx:nginx`                      | `www-data:www-data`                                     |
| **Nginx Drop-in Dir**   | `/etc/nginx/conf.d/`               | `/etc/nginx/conf.d/` (or `/etc/nginx/sites-available/`) |
| **PHP-FPM Pool Config** | `/etc/php-fpm.d/www.conf`          | `/etc/php/8.x/fpm/pool.d/www.conf`                      |
| **PHP-FPM Socket**      | `/run/php-fpm/www.sock`            | `/run/php/php8.x-fpm.sock`                              |
| **OPcache INI File**    | `/etc/php.d/10-opcache.ini`        | `/etc/php/8.x/fpm/conf.d/10-opcache.ini`                |
| **MariaDB Config**      | `/etc/my.cnf.d/mariadb-server.cnf` | `/etc/mysql/mariadb.conf.d/50-server.cnf`               |
| **PHP-FPM Service**     | `php-fpm`                          | `php8.x-fpm` (e.g., `php8.3-fpm`)                       |
| **MAC Security**        | SELinux (`restorecon -Rv ...`)     | AppArmor (no `restorecon` required)                     |

_(Replace `8.x` on Ubuntu/Debian with your installed PHP version, e.g., `8.2` or `8.3`.)_

---

## 2. Performance Baseline & Architecture

With Zend OPcache, warm PHP-FPM workers, an optimized PSR-4 classmap, and Nginx Gzip enabled, warm REST API v1 endpoints (`/api/v1/assets`, `/api/v1/assignments`, `/api/v1/employees`) execute in **3 ms – 8 ms** end-to-end (including SHA-256 token verification, RBAC scope enforcement, sliding-window rate limiting, multi-table SQL joins, and telemetry logging).

| Layer        | Key Tuning Parameter               | Target Behavior                                                         |
| :----------- | :--------------------------------- | :---------------------------------------------------------------------- |
| **Nginx**    | `gzip_types application/json ...`  | Compresses JSON API payloads > 256 bytes over the network               |
| **PHP-FPM**  | `pm.start_servers = 5`             | Keeps warm worker processes alive to eliminate cold-start forks         |
| **OPcache**  | `opcache.memory_consumption = 128` | Keeps compiled PHP bytecode cached in shared RAM                        |
| **Composer** | `composer dump-autoload -o`        | Direct O(1) class lookup for 1,100+ classes without disk `stat()` calls |
| **MariaDB**  | `innodb_buffer_pool_size`          | Caches frequently queried tables and indexes in RAM                     |

---

## 3. Nginx JSON & Static Asset Gzip Compression

Create `/etc/nginx/conf.d/gzip.conf` (supported across RHEL, AlmaLinux, Rocky, CentOS, Ubuntu, and Debian) so Nginx compresses REST API JSON responses and frontend assets automatically:

```nginx
gzip on;
gzip_vary on;
gzip_proxied any;
gzip_comp_level 5;
gzip_min_length 256;
gzip_types text/plain text/css application/json application/javascript text/xml application/xml text/javascript;
```

> **Note:** Nginx automatically compresses `text/html` whenever `gzip on;` is active. Do not include `text/html` inside `gzip_types` to avoid duplicate MIME warnings during `nginx -t`.

### Apply & Verify

```bash
nginx -t && systemctl reload nginx
curl -I -k -H "Accept-Encoding: gzip" https://<SERVER_IP_OR_DOMAIN>/api/v1/openapi.json
```

Confirm `Content-Encoding: gzip` appears in the HTTP response headers.

---

## 4. PHP-FPM Process Pool Tuning

Edit your distribution's PHP-FPM pool file (`/etc/php-fpm.d/www.conf` on RHEL/AlmaLinux/Rocky/CentOS, or `/etc/php/8.x/fpm/pool.d/www.conf` on Ubuntu/Debian) to keep warm worker processes ready:

```ini
pm = dynamic
pm.max_children = 50
pm.start_servers = 5
pm.min_spare_servers = 5
pm.max_spare_servers = 35
```

### Apply & Verify

```bash
# RHEL / AlmaLinux / Rocky / CentOS:
systemctl reload php-fpm

# Ubuntu / Debian (adjust version if needed):
systemctl reload php8.3-fpm

# Verify active workers on any distribution:
ps aux | grep "php-fpm: pool www"
```

---

## 5. Zend OPcache & Composer Classmap Optimization

### 5.1 Verify OPcache Status

Confirm `php-opcache` is active with at least `128 MB` of bytecode cache:

```bash
php -m | grep -i opcache
php -i | grep -E "opcache\.(enable|memory_consumption|validate_timestamps)"
```

Expected output:

- `Zend OPcache`
- `opcache.enable => On => On`
- `opcache.memory_consumption => 128 => 128`
- `opcache.validate_timestamps => On => On`

_(If OPcache is missing: run `dnf install -y php-opcache` on RHEL-family systems, or `apt install -y php8.3-opcache` on Ubuntu/Debian.)_

### 5.2 Regenerate Optimized Composer Autoloader

Run after every `git pull` on production so PSR-4 class resolution uses a pre-built classmap:

```bash
cd /var/www/nsg_asset && composer dump-autoload -o
```

---

## 6. MariaDB InnoDB Tuning & Telemetry Retention

1. **InnoDB Buffer Pool:** On a dedicated 2–4 GB Linux server/VM, set `innodb_buffer_pool_size = 512M` (or up to 50% of available system RAM) in your MariaDB server config (`/etc/my.cnf.d/mariadb-server.cnf` on RHEL-family or `/etc/mysql/mariadb.conf.d/50-server.cnf` on Ubuntu/Debian) and restart MariaDB (`systemctl restart mariadb`).
2. **API Request Telemetry Hygiene:** `api_request_logs` preserves every API request for forensic audit compliance even after API keys are deleted. Periodically export a CSV archive and prune logs older than 30 or 90 days from **Site Settings → API Keys & RBAC → API Request Telemetry → Clear Logs**.

---

## 7. Post-Deployment Verification Checklist

### RHEL / AlmaLinux / Rocky Linux / CentOS Stream

```bash
cd /var/www/nsg_asset && \
git pull origin main && \
php scripts/migrate.php && \
php scripts/smoke_test.php && \
composer dump-autoload -o && \
chown -R nginx:nginx /var/www/nsg_asset && \
restorecon -Rv /var/www/nsg_asset && \
systemctl reload php-fpm nginx
```

### Ubuntu / Debian

```bash
cd /var/www/nsg_asset && \
git pull origin main && \
php scripts/migrate.php && \
php scripts/smoke_test.php && \
composer dump-autoload -o && \
chown -R www-data:www-data /var/www/nsg_asset && \
systemctl reload php8.3-fpm nginx
```

Verify on any distribution that:

1. `smoke_test.php` outputs **`Summary: 10 passed, 0 failed.`**
2. `curl -sk https://<SERVER_IP_OR_DOMAIN>/api/v1/health` returns `"status": "operational"` with an `X-Request-Id` header.
3. Warm API calls report **< 10 ms** latency in **Site Settings → API Keys & RBAC → API Request Telemetry**.
