# NSG IT Asset Management System — Production Deployment Guide

This guide covers complete production deployment instructions for **AlmaLinux 9 / Rocky Linux 9 / RHEL 9** and **Ubuntu LTS (22.04 / 24.04)** using Nginx, PHP-FPM, MariaDB, and Composer.

---

## 1. System Specifications & Directory Layout

- **Application Root:** `/var/www/nsg_asset`
- **Public Web Document Root:** `/var/www/nsg_asset/public`
- **Web Server:** Nginx + PHP-FPM (or PHP built-in CLI server for quick staging tests)
- **PHP Runtime:** PHP 8.2 or 8.3 (`>=8.1` required by `composer.json`)
- **Database Engine:** MariaDB 10.11+ or MySQL 8.0+
- **Composer Dependencies (`composer.json`):**
  - `vlucas/phpdotenv` (`^5.6`) — `.env` configuration loader
  - `endroid/qr-code` (`^5.0`) — Barcode & QR code asset label rendering
  - `dompdf/dompdf` (`^3.0`) — PDF reports & IT Equipment Allocation Forms
  - `phpoffice/phpspreadsheet` (`^5.11`) — Bulk Excel (`.xlsx`/`.xls`) & CSV ingestion
  - `phpmailer/phpmailer` (`^7.2`) — Outgoing SMTP alerts & allocation e-signature dispatch

---

## 2. Server Preparation & Package Installation

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

```bash
# 1. Update OS and enable EPEL + Remi repositories
sudo dnf update -y
sudo dnf install -y epel-release
sudo dnf install -y [https://rpms.remirepo.net/enterprise/remi-release-9.rpm](https://rpms.remirepo.net/enterprise/remi-release-9.rpm)
sudo dnf module reset php -y
sudo dnf module enable php:remi-8.2 -y

# 2. Install Nginx, MariaDB, CLI tools, and required PHP extensions
sudo dnf install -y nginx mariadb-server mariadb git unzip zip tar curl policycoreutils-python-utils
sudo dnf install -y php-fpm php-cli php-mysqlnd php-pdo php-mbstring php-xml \
                    php-gd php-zip php-intl php-bcmath php-curl php-opcache php-json

# 3. Verify PHP CLI version and loaded extensions
php -v
php -m

# 4. Start and enable core services
sudo systemctl enable --now mariadb
sudo systemctl enable --now php-fpm
sudo systemctl enable --now nginx
```

### Option B: Ubuntu LTS (22.04 / 24.04)

```bash
# 1. Update package index and add Ondrej PHP PPA (ensures PHP 8.2/8.3 availability)
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common curl git unzip zip tar
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update

# 2. Install Nginx, MariaDB, PHP 8.2 FPM, and all required extensions
sudo apt install -y nginx mariadb-server mariadb-client
sudo apt install -y php8.2-fpm php8.2-cli php8.2-mysql php8.2-mbstring php8.2-xml \
                    php8.2-gd php8.2-zip php8.2-intl php8.2-bcmath php8.2-curl php8.2-opcache

# 3. Verify PHP CLI version and loaded extensions
php -v
php -m

# 4. Start and enable core services
sudo systemctl enable --now mariadb
sudo systemctl enable --now php8.2-fpm
sudo systemctl enable --now nginx
```

---

## 3. Installing Composer Globally

Install Composer on both RHEL-family and Ubuntu servers so PHP dependencies and PSR-4 autoloading (`App\ -> app/`) can be built cleanly:

```bash
cd /tmp
curl -sS [https://getcomposer.org/installer](https://getcomposer.org/installer) -o composer-setup.php
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f composer-setup.php

# Verify Composer installation
composer --version
```

---

## 4. Database Setup & Schema Provisioning

### 4.1 Secure MariaDB

```bash
sudo mysql_secure_installation
```

### 4.2 Create Production Database & Dedicated App User

```bash
sudo mysql -u root -p <<'SQL'
CREATE DATABASE IF NOT EXISTS `nsg_asset_management`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'nsg_asset_user'@'localhost' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
GRANT ALL PRIVILEGES ON `nsg_asset_management`.* TO 'nsg_asset_user'@'localhost';
FLUSH PRIVILEGES;
SQL
```

### 4.3 Import Base Schema & Required Enhancement Tables

```bash
# Import your base SQL dump
mysql -u nsg_asset_user -p nsg_asset_management < /var/www/nsg_asset/database/schema.sql

# Ensure legacy asset tag column and IT Equipment Allocation Form table exist
mysql -u nsg_asset_user -p nsg_asset_management <<'SQL'
ALTER TABLE `assets`
    ADD COLUMN IF NOT EXISTS `previous_asset_tag` VARCHAR(60) NULL DEFAULT NULL AFTER `asset_tag`;

CREATE TABLE IF NOT EXISTS `allocation_forms` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `token` VARCHAR(64) NOT NULL UNIQUE,
    `employee_id` BIGINT UNSIGNED NOT NULL,
    `form_type` ENUM('single', 'multi') NOT NULL DEFAULT 'single',
    `issue_date` DATE NOT NULL,
    `payload_json` LONGTEXT NOT NULL,
    `status` ENUM('draft', 'sent', 'signed') NOT NULL DEFAULT 'draft',
    `sent_to_email` VARCHAR(180) NULL,
    `sent_at` DATETIME NULL,
    `signed_by_name` VARCHAR(160) NULL,
    `signed_at` DATETIME NULL,
    `signed_ip` VARCHAR(45) NULL,
    `signature_hash` VARCHAR(64) NULL,
    `created_by` BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_alloc_emp` (`employee_id`),
    INDEX `idx_alloc_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL
```

---

## 5. Application Deployment & PHP Composer Commands

### 5.1 Deploy Source Code & Configure `.env`

```bash
sudo mkdir -p /var/www/nsg_asset
# Clone repository or extract release archive into /var/www/nsg_asset
# git clone <YOUR_REPO_URL> /var/www/nsg_asset

cd /var/www/nsg_asset
cp .env.example .env
nano .env
```

Set your production environment variables inside `/var/www/nsg_asset/.env`:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=[https://assets.yourdomain.com](https://assets.yourdomain.com)

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nsg_asset_management
DB_USERNAME=nsg_asset_user
DB_PASSWORD=CHANGE_THIS_STRONG_PASSWORD

UPLOAD_MAX_MB=10
```

### 5.2 Install PHP Composer Packages & Generate Autoloader

Run these commands inside `/var/www/nsg_asset`:

```bash
cd /var/www/nsg_asset

# Option 1 (Recommended when composer.json / composer.lock already exist in repo):
composer install --no-dev --optimize-autoloader --no-interaction

# Option 2 (If installing/updating all 5 required packages explicitly from scratch):
composer require \
  vlucas/phpdotenv:^5.6 \
  endroid/qr-code:^5.0 \
  dompdf/dompdf:^3.0 \
  phpoffice/phpspreadsheet:^5.11 \
  phpmailer/phpmailer:^7.2 \
  --no-interaction

# Rebuild optimized PSR-4 autoload classmap (maps "App\\" => "app/")
composer dump-autoload -o

# Verify all installed Composer packages
composer show
```

Ensure required writable runtime directories exist for logos, device attachments, and Dompdf caches:

```bash
mkdir -p /var/www/nsg_asset/public/uploads
mkdir -p /var/www/nsg_asset/storage/uploads
mkdir -p /var/www/nsg_asset/storage/logs
```

---

## 6. File Ownership, Permissions & SELinux

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (`nginx` user + SELinux)

```bash
# Set ownership to nginx user/group
sudo chown -R nginx:nginx /var/www/nsg_asset
sudo find /var/www/nsg_asset -type d -exec chmod 755 {} \;
sudo find /var/www/nsg_asset -type f -exec chmod 644 {} \;

# Grant write access to upload & storage directories
sudo chmod -R 775 /var/www/nsg_asset/public/uploads /var/www/nsg_asset/storage

# Configure SELinux file contexts and allow PHP-FPM outbound SMTP + DB connections
sudo semanage fcontext -a -t httpd_sys_content_t "/var/www/nsg_asset(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/nsg_asset/public/uploads(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/nsg_asset/storage(/.*)?"
sudo restorecon -Rv /var/www/nsg_asset

sudo setsebool -P httpd_can_network_connect 1
sudo setsebool -P httpd_can_sendmail 1
```

### Option B: Ubuntu LTS (`www-data` user)

```bash
sudo chown -R www-data:www-data /var/www/nsg_asset
sudo find /var/www/nsg_asset -type d -exec chmod 755 {} \;
sudo find /var/www/nsg_asset -type f -exec chmod 644 {} \;
sudo chmod -R 775 /var/www/nsg_asset/public/uploads /var/www/nsg_asset/storage
```

---

## 7. Running the PHP Server (Production vs. Quick CLI Test)

### 7.1 Production Mode (Nginx + PHP-FPM Background Service)

In production, PHP does **not** run via an interactive terminal command—it runs as the managed **PHP-FPM daemon** behind Nginx:

1. **Tune PHP-FPM upload & memory settings** in `/etc/php.ini` (RHEL 9) or `/etc/php/8.2/fpm/php.ini` (Ubuntu):

```ini
upload_max_filesize = 16M
post_max_size = 20M
memory_limit = 256M
max_execution_time = 60
date.timezone = UTC
```

2. **Start / Restart the PHP-FPM server:**

```bash
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9
sudo systemctl enable --now php-fpm
sudo systemctl restart php-fpm
sudo systemctl status php-fpm

# Ubuntu LTS (22.04 / 24.04)
sudo systemctl enable --now php8.2-fpm
sudo systemctl restart php8.2-fpm
sudo systemctl status php8.2-fpm
```

### 7.2 Quick CLI / Staging Verification Server (`php -S`)

To verify the PHP application directly from the terminal before configuring Nginx or SSL (do **not** use for live production traffic):

```bash
cd /var/www/nsg_asset
php -S 0.0.0.0:8000 -t public/
```

Open `http://<SERVER_IP>:8000/` in your browser, then stop the test server with `Ctrl + C` once verified.

---

## 8. Nginx Virtual Host Configuration

Create `/etc/nginx/conf.d/nsg_asset.conf` (RHEL 9) or `/etc/nginx/sites-available/nsg_asset` (Ubuntu):

```nginx
server {
    listen 80;
    server_name assets.yourdomain.com;
    root /var/www/nsg_asset/public;
    index index.php;

    client_max_body_size 20M;

    # Security Headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # Route all requests to front controller
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # PHP-FPM FastCGI Handler
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;

        # Use RHEL 9 / AlmaLinux 9 / Rocky 9 socket:
        fastcgi_pass unix:/run/php-fpm/www.sock;

        # On Ubuntu 22.04 / 24.04, comment out the line above and uncomment below:
        # fastcgi_pass unix:/run/php/php8.2-fpm.sock;

        fastcgi_read_timeout 60s;
    }

    # Deny direct web access to hidden files, .env, vendor, and storage
    location ~ /\.(?!well-known) {
        deny all;
    }

    location ~* ^/(app|database|scripts|storage|vendor)/ {
        deny all;
        return 404;
    }
}
```

Enable the site on Ubuntu and reload Nginx on both OS families:

```bash
# Ubuntu only: symlink sites-available -> sites-enabled
sudo ln -sf /etc/nginx/sites-available/nsg_asset /etc/nginx/sites-enabled/nsg_asset
sudo rm -f /etc/nginx/sites-enabled/default

# Test Nginx syntax and reload server
sudo nginx -t && sudo systemctl reload nginx
```

---

## 9. Firewall & SSL/TLS (HTTPS)

### Open HTTP/HTTPS Firewall Ports

```bash
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (firewalld)
sudo firewall-cmd --permanent --add-service=http
sudo firewall-cmd --permanent --add-service=https
sudo firewall-cmd --reload

# Ubuntu LTS (UFW)
sudo ufw allow 'Nginx Full'
sudo ufw reload
```

### Provision Free Let's Encrypt SSL Certificate (Certbot)

```bash
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9
sudo dnf install -y certbot python3-certbot-nginx
sudo certbot --nginx -d assets.yourdomain.com

# Ubuntu LTS
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d assets.yourdomain.com
```

---

## 10. Initial Seeding, Admin Setup & Automated Backups

### 10.1 Seed Initial Roles & Admin User (or Demo Dataset)

```bash
cd /var/www/nsg_asset

# Seed full initial structure + Super Admin account (admin@noorstaffing.com / admin123)
php scripts/seed_demo_data.php

# Optional: Wipe sample assets/employees afterward while keeping your user accounts & settings
php scripts/clear_db_except_users.php
```

### 10.2 Post-Deployment Checklist

1. Log in at `https://assets.yourdomain.com/` and **immediately change the default Super Admin password** under **Users**.
2. Open **Settings** (`/?page=settings`) to upload your company logo, select your **Base Currency** and exchange rates, configure **SMTP Mail Settings** (and run **Send Live Test Email**), and verify your **IT Equipment Allocation Form** colors and declaration text.

### 10.3 Automated Daily Database Backup (Cron)

```bash
sudo mkdir -p /var/backups/nsg_asset
sudo crontab -e
```

Add the following daily 02:00 UTC backup job (retaining 30 days of compressed SQL dumps):

```cron
0 2 * * * mysqldump -u nsg_asset_user -p'CHANGE_THIS_STRONG_PASSWORD' nsg_asset_management | gzip > /var/backups/nsg_asset/nsg_asset_$(date +\%F).sql.gz && find /var/backups/nsg_asset -type f -name "*.sql.gz" -mtime +30 -delete
```
