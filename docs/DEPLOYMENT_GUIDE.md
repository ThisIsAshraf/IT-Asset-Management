# NSG IT Asset Management System — Production Deployment Guide

This guide covers complete production deployment instructions for **AlmaLinux 9 / Rocky Linux 9 / RHEL 9** and **Ubuntu LTS (22.04 / 24.04)** using Nginx, PHP-FPM, MariaDB, and Composer. It supports both **public domain deployments (Let's Encrypt SSL)** and **universal internal LAN / IP deployments (Self-Signed SSL)** with zero hostname or IP restrictions.

---

## 1. System Specifications & PSR-4 MVC Directory Layout

- **Application Root:** `/var/www/nsg_asset`
- **Public Web Document Root:** `/var/www/nsg_asset/public`
- **Application Architecture (`App\` PSR-4 mapped to `app/`):**
  - `app/Controllers/` — Thin HTTP request controllers, input validation & RBAC guards (`AssetController`, `AssignmentController`, `AllocationController`, `AssetOperationController`, `CatalogProcurementController`, `DashboardReportController`, `InventoryAuditController`, `MaintenanceController`, `OrganizationController`, `RequisitionExpenseController`, `SettingsController`, `WorkOrderController`, `AuthController`, `ImportController`, `LabelController`, `ScannerApiController`, `BaseController`)
  - `app/Models/` — Dedicated SQL data-access & transactional repository layer (`AssetModel`, `AssignmentModel`, `AllocationModel`, `AssetOperationModel`, `CatalogProcurementModel`, `DashboardReportModel`, `InventoryAuditModel`, `MaintenanceModel`, `OrganizationModel`, `RequisitionExpenseModel`, `WorkOrderModel`)
  - `app/Services/` — Domain business logic, PDF/Excel generation, SMTP, OAuth & storage (`AssetService`, `AllocationFormService`, `BackupService`, `BarcodeService`, `DepreciationService`, `Exports`, `ImportService`, `NotificationService`, `OAuthService`, `RequisitionExpenseService`, `UploadService`, `WorkOrderService`)
  - `app/Views/` — Decoupled PHP presentation templates organized 1-to-1 by domain (`allocations/`, `assets/`, `assignments/`, `auth/`, `catalog/`, `dashboard/`, `import/`, `inventory/`, `labels/`, `maintenance/`, `operations/`, `organization/`, `procurement/`, `scanner/`, `settings/`, plus `layout.php`)
  - `app/` Core Infrastructure — `Router.php` (declarative GET/POST route tables), `Database.php`, `Auth.php`, `bootstrap.php`, `helpers.php`
  - `database/migrations/` — Versioned SQL schema migrations (`2026_01_01_000001` through `2026_11_28_000011`) tracked via `scripts/migrate.php`
  - `scripts/` — CLI operational utilities (`migrate.php`, `smoke_test.php`, `send_digest.php`, `backup.php`, `seed_demo_data.php`, `clear_db_except_users.php`, `create_admin.php`, `create_settings_table.php`)
- **Web Server:** Nginx + PHP-FPM (or PHP built-in CLI server for quick staging tests)
- **PHP Runtime:** PHP 8.2 or 8.3 (`>=8.1` required by `composer.json`)
- **Database Engine:** MariaDB 10.11+ or MySQL 8.0+
- **Composer Dependencies (`composer.json`):**
  - `vlucas/phpdotenv` (`^5.6`) — `.env` configuration loader
  - `endroid/qr-code` (`^5.0`) — Barcode & QR code asset label rendering
  - `dompdf/dompdf` (`^3.0`) — PDF reports, directory exports, Work Orders, Requisitions, Expense Claims & Allocation Forms
  - `phpoffice/phpspreadsheet` (`^5.11`) — Bulk Excel (`.xlsx`/`.xls`) & CSV ingestion
  - `phpmailer/phpmailer` (`^7.2`) — Outgoing SMTP alerts, Work Orders, Requisitions/Expenses & allocation e-signature dispatch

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

# 2. Install Nginx, MariaDB, CLI tools (including unzip & openssl), and required PHP extensions
sudo dnf install -y nginx mariadb-server mariadb git unzip zip tar curl openssl policycoreutils-python-utils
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
sudo apt install -y software-properties-common curl git unzip zip tar openssl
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

Install Composer on both RHEL-family and Ubuntu servers so PHP dependencies and PSR-4 autoloading (`App\ -> app/`, including `App\Controllers\`, `App\Models\`, and `App\Services\`) can be built cleanly:

```bash
cd /tmp
curl -sS [https://getcomposer.org/installer](https://getcomposer.org/installer) -o composer-setup.php
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f composer-setup.php

# Verify Composer installation
composer --version
```

---

## 4. Database Setup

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

---

## 5. Application Deployment, `.env`, Composer & Schema Migrations

### 5.1 Deploy via Git (Recommended) or Release Archive

#### Option A: Clone from Git Repository

```bash
sudo git clone [https://github.com/ThisIsAshraf/IT-Asset-Management.git](https://github.com/ThisIsAshraf/IT-Asset-Management.git) /var/www/nsg_asset
sudo git config --global --add safe.directory /var/www/nsg_asset
cd /var/www/nsg_asset
```

#### Option B: Extract Release ZIP Archive

Upload `IT-Asset-Management-main.zip` into `/var/www/nsg_asset/`, extract it, and move all files—**including hidden dotfiles like `.env.example` and `.htaccess`**—directly into `/var/www/nsg_asset/`:

```bash
sudo mkdir -p /var/www/nsg_asset
cd /var/www/nsg_asset

# 1. Extract the archive
unzip IT-Asset-Management-main.zip

# Verification: Confirm you see the extracted folder 'IT-Asset-Management-main' alongside the .zip
ls -la

# 2. Move all files (including hidden dotfiles via dotglob) directly into /var/www/nsg_asset/
shopt -s dotglob
mv IT-Asset-Management-main/* .
shopt -u dotglob

# 3. Clean up the empty extracted subfolder and archive file
rmdir IT-Asset-Management-main
rm -f IT-Asset-Management-main.zip

# Verification: Confirm composer.json, public, app/Controllers, app/Models, app/Services, app/Views, and .env.example exist
ls -la /var/www/nsg_asset
```

### 5.2 Configure `.env` (Universal IP or Domain)

```bash
cd /var/www/nsg_asset
cp .env.example .env
nano .env
```

Set your environment variables inside `/var/www/nsg_asset/.env`. Set `APP_URL` to match the exact URL/IP users access in their browser (for example, `https://<YOUR_SERVER_IP>` for LAN deployments or `https://assets.yourdomain.com` for public domains—do **not** append `/public` when Nginx's `root` points to `/var/www/nsg_asset/public`):

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR_SERVER_IP_OR_DOMAIN

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nsg_asset_management
DB_USERNAME=nsg_asset_user
DB_PASSWORD=CHANGE_THIS_STRONG_PASSWORD

UPLOAD_MAX_MB=10
```

### 5.3 Install PHP Composer Packages & Build Optimized Autoloader

Run these commands inside `/var/www/nsg_asset`:

```bash
cd /var/www/nsg_asset

# Option 1 (Recommended when composer.json / composer.lock exist in the project):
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

Ensure required writable runtime directories exist for logos, device attachments, backups, and logs:

```bash
mkdir -p /var/www/nsg_asset/public/uploads
mkdir -p /var/www/nsg_asset/storage/uploads
mkdir -p /var/www/nsg_asset/storage/backups
mkdir -p /var/www/nsg_asset/storage/logs
```

### 5.4 Import Base Schema & Run Migrations

Now that `.env` and `vendor/` are configured, import the base schema and apply all versioned migrations via the CLI migration runner:

```bash
# 1. Import initial baseline schema (fresh installs only)
mysql -u nsg_asset_user -p nsg_asset_management < /var/www/nsg_asset/database/schema.sql

# 2. Apply all incremental database migrations (safe & idempotent on existing databases)
cd /var/www/nsg_asset
php scripts/migrate.php

# 3. Verify migration status (should show all 11 migrations applied)
php scripts/migrate.php --status
```

---

## 6. Web Server Ownership, PHP-FPM Alignment, Permissions & SELinux

Set proper ownership and permissions so your web server and PHP-FPM user can read application code and write to upload/storage directories:

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (`nginx` user + PHP-FPM pool alignment + SELinux)

> **Critical:** On AlmaLinux 9 / RHEL 9, `/etc/php-fpm.d/www.conf` defaults to `user = apache` and `group = apache`. Both Nginx and PHP-FPM must run as `nginx`, and PHP requires a dedicated writable `upload_tmp_dir` with the `httpd_sys_rw_content_t` SELinux label—otherwise file uploads fail with **File upload error code: 6 (`UPLOAD_ERR_NO_TMP_DIR`)** or permission errors on `public/uploads/`.

```bash
# 1. Align PHP-FPM pool user & group to nginx (matches Nginx worker user)
sudo sed -i 's/^user = apache/user = nginx/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^group = apache/group = nginx/' /etc/php-fpm.d/www.conf
grep -E '^(user|group)\s*=' /etc/php-fpm.d/www.conf

# 2. Create dedicated PHP temporary upload directory
sudo mkdir -p /var/lib/php/tmp_uploads
sudo chmod 1777 /var/lib/php/tmp_uploads

# 3. Set ownership on application files and PHP runtime/cache directories
sudo chown -R nginx:nginx /var/www/nsg_asset /var/lib/php/tmp_uploads /var/lib/php/session /var/lib/php/wsdlcache /var/lib/php/opcache
sudo chmod -R 755 /var/www/nsg_asset
sudo find /var/www/nsg_asset -type f -exec chmod 644 {} \;
sudo chmod -R 775 /var/www/nsg_asset/public/uploads /var/www/nsg_asset/storage

# 4. Register persistent SELinux file contexts (use -a on first setup, -m if already defined)
sudo semanage fcontext -a -t httpd_sys_content_t "/var/www/nsg_asset(/.*)?" 2>/dev/null || \
  sudo semanage fcontext -m -t httpd_sys_content_t "/var/www/nsg_asset(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/nsg_asset/public/uploads(/.*)?" 2>/dev/null || \
  sudo semanage fcontext -m -t httpd_sys_rw_content_t "/var/www/nsg_asset/public/uploads(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/nsg_asset/storage(/.*)?" 2>/dev/null || \
  sudo semanage fcontext -m -t httpd_sys_rw_content_t "/var/www/nsg_asset/storage(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/lib/php/tmp_uploads(/.*)?" 2>/dev/null || \
  sudo semanage fcontext -m -t httpd_sys_rw_content_t "/var/lib/php/tmp_uploads(/.*)?"

sudo restorecon -Rv /var/www/nsg_asset /var/lib/php/tmp_uploads

# Verify SELinux read/write labels show `httpd_sys_rw_content_t`
ls -Zd /var/www/nsg_asset/public/uploads /var/www/nsg_asset/storage /var/lib/php/tmp_uploads

# 5. Allow PHP-FPM outbound SMTP, OAuth, and DB connections
sudo setsebool -P httpd_can_network_connect 1
sudo setsebool -P httpd_can_sendmail 1
```

### Option B: Ubuntu LTS (`www-data` user)

```bash
sudo chown -R www-data:www-data /var/www/nsg_asset
sudo chmod -R 755 /var/www/nsg_asset
sudo find /var/www/nsg_asset -type f -exec chmod 644 {} \;
sudo chmod -R 775 /var/www/nsg_asset/public/uploads /var/www/nsg_asset/storage
```

---

## 7. PHP Configuration & Running the PHP Server

### 7.1 Production Mode (Clean `php.d` Override + PHP-FPM Service)

In production, PHP runs as the managed **PHP-FPM daemon** behind Nginx. Instead of manually editing lines inside the 1,900-line `php.ini` file, back up `php.ini` and drop a dedicated `.ini` override file so each directive is cleanly parsed on its own line (with `64M` / `70M` upload limits so full `.tar.gz` disaster-recovery backups containing media uploads can be restored cleanly via **Site Settings → Backup & Recovery**):

#### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

1. **Back up `/etc/php.ini` first:**

   ```bash
   sudo cp /etc/php.ini /etc/php.ini.bak

   # Verification: Confirm /etc/php.ini.bak exists
   ls -la /etc/php.ini*
   ```

2. **Apply the PHP runtime & upload settings cleanly via `/etc/php.d/99-nsg-asset.ini`:**

   ```bash
   sudo tee /etc/php.d/99-nsg-asset.ini > /dev/null <<'EOF'
   upload_tmp_dir = /var/lib/php/tmp_uploads
   upload_max_filesize = 64M
   post_max_size = 70M
   memory_limit = 256M
   max_execution_time = 120
   date.timezone = Asia/Dhaka
   EOF

   # Verification: Confirm all settings appear on separate lines
   cat /etc/php.d/99-nsg-asset.ini
   ```

   _(If you prefer UTC instead of Dhaka local time, change `Asia/Dhaka` to `UTC`.)_

3. **Restart PHP-FPM and Nginx** (PHP-FPM caches `php.ini` and pool settings in memory until restarted):

   ```bash
   sudo systemctl enable --now php-fpm
   sudo systemctl restart php-fpm
   sudo systemctl restart nginx
   sudo systemctl status php-fpm
   ```

#### Option B: Ubuntu LTS (22.04 / 24.04)

1. **Back up `/etc/php/8.2/fpm/php.ini` and create a clean override in `conf.d`:**

   ```bash
   sudo cp /etc/php/8.2/fpm/php.ini /etc/php/8.2/fpm/php.ini.bak

   sudo tee /etc/php/8.2/fpm/conf.d/99-nsg-asset.ini > /dev/null <<'EOF'
   upload_max_filesize = 64M
   post_max_size = 70M
   memory_limit = 256M
   max_execution_time = 120
   date.timezone = Asia/Dhaka
   EOF

   # Link the same override for PHP CLI scripts
   sudo ln -sf /etc/php/8.2/fpm/conf.d/99-nsg-asset.ini /etc/php/8.2/cli/conf.d/99-nsg-asset.ini

   # Verification: Confirm all settings appear on separate lines
   cat /etc/php/8.2/fpm/conf.d/99-nsg-asset.ini
   ```

2. **Restart PHP-FPM and Nginx:**

   ```bash
   sudo systemctl enable --now php8.2-fpm
   sudo systemctl restart php8.2-fpm
   sudo systemctl restart nginx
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

## 8. HTTPS, Live Camera Scanner & OAuth SSO Configuration

### Why HTTPS is Required for the Live Camera Scanner

Modern browsers (`Chrome`, `Firefox`, `Edge`, `Safari`) strictly block `navigator.mediaDevices.getUserMedia()` (webcam/phone camera access) on plain `http://` LAN IPs, displaying:

> _"Camera access is only supported in secure context like https or localhost."_

Enabling HTTPS on Nginx allows any phone, tablet, or workstation on your network or the internet to use the **Live Camera Barcode & QR Scanner** (`/?page=scan`) with zero restrictions.

### Option A: Universal Self-Signed SSL Certificate (Works for Any Server IP or Internal Hostname)

Replace `<YOUR_SERVER_IP>` below with your server's actual LAN/WAN IP address (or omit `-addext` if using an internal hostname):

```bash
sudo mkdir -p /etc/nginx/ssl

sudo openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
  -keyout /etc/nginx/ssl/nsg_asset.key \
  -out /etc/nginx/ssl/nsg_asset.crt \
  -subj "/CN=nsg-asset-server" \
  -addext "subjectAltName=IP:<YOUR_SERVER_IP>"

sudo chmod 600 /etc/nginx/ssl/nsg_asset.key
```

> _(Optional Alternative for Single-PC Browser Testing over HTTP)_: In Chrome/Edge, open `chrome://flags/#unsafely-treat-insecure-origin-as-secure`, add `http://<YOUR_SERVER_IP>`, set to **Enabled**, and relaunch. Hardware USB/Bluetooth barcode wedge scanners work over plain `http://` immediately via the **Manual Tag / Serial Lookup** box.

### Option B: Public Domain SSL Certificate via Let's Encrypt (Certbot — Required for Google & Microsoft SSO)

If your server has a public DNS domain name (e.g., `assets.yourdomain.com`), use Certbot after configuring Nginx in Section 9. _(Note: Google Cloud Console and Microsoft Entra ID reject private LAN IPs and self-signed certificates for OAuth callback URIs—use Option B whenever enabling Google or Microsoft SSO under `/?page=settings&tab=sso`.)_

```bash
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9
sudo dnf install -y certbot python3-certbot-nginx
sudo certbot --nginx -d assets.yourdomain.com

# Ubuntu LTS
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d assets.yourdomain.com
```

---

## 9. Universal Nginx Virtual Host Configuration (No IP/Domain Restriction)

### 9.1 Disable Stock Default Server Block (AlmaLinux 9 / RHEL 9)

On AlmaLinux 9 / RHEL 9, `/etc/nginx/nginx.conf` includes a default `server { listen 80 default_server; ... }` block that conflicts with custom `default_server` configs. Comment out or remove that default `server { ... }` block inside `/etc/nginx/nginx.conf` before creating `nsg_asset.conf`.

### 9.2 Create Virtual Host File

Create `/etc/nginx/conf.d/nsg_asset.conf` (RHEL 9) or `/etc/nginx/sites-available/nsg_asset` (Ubuntu). Using `default_server` and `server_name _;` ensures Nginx accepts requests from **any IP address or domain name** without restriction and automatically upgrades HTTP traffic to HTTPS:

```nginx
# Redirect all plain HTTP traffic to HTTPS (enables browser Camera Scanner everywhere)
server {
    listen 80 default_server;
    server_name _;
    return 301 https://$host$request_uri;
}

# Universal HTTPS Virtual Host (accepts any IP or Domain)
server {
    listen 443 ssl default_server;
    server_name _;
    root /var/www/nsg_asset/public;
    index index.php;

    ssl_certificate /etc/nginx/ssl/nsg_asset.crt;
    ssl_certificate_key /etc/nginx/ssl/nsg_asset.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;

    client_max_body_size 70M;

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
        fastcgi_param HTTPS on;

        # RHEL 9 / AlmaLinux 9 / Rocky 9 socket:
        fastcgi_pass unix:/run/php-fpm/www.sock;

        # On Ubuntu 22.04 / 24.04, comment out the line above and uncomment below:
        # fastcgi_pass unix:/run/php/php8.2-fpm.sock;

        fastcgi_read_timeout 120s;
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

### 9.3 Enable Virtual Host, Open Firewall Ports & Reload Nginx

```bash
# Ubuntu only: symlink sites-available -> sites-enabled
sudo ln -sf /etc/nginx/sites-available/nsg_asset /etc/nginx/sites-enabled/nsg_asset
sudo rm -f /etc/nginx/sites-enabled/default

# Open HTTP & HTTPS Firewall Ports
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (firewalld):
sudo firewall-cmd --permanent --add-service=http
sudo firewall-cmd --permanent --add-service=https
sudo firewall-cmd --reload

# Ubuntu LTS (UFW):
# sudo ufw allow 'Nginx Full' && sudo ufw reload

# Test Nginx syntax and reload server
sudo nginx -t && sudo systemctl reload nginx
```

> **First-Time Browser Access (Self-Signed SSL):** Open `https://<YOUR_SERVER_IP>/` in your browser, click **Advanced → Accept the Risk and Continue** (or **Proceed**) once, and all features—including the **Live Camera Scanner**—will operate normally.

---

## 10. Initial Seeding, Admin Setup, Health Checks & Scheduled Cron Jobs

### 10.1 Seed Initial Roles & Admin User (or Demo Dataset)

```bash
cd /var/www/nsg_asset

# Seed full initial structure + Super Admin account (admin@noorstaffing.com / admin123)
php scripts/seed_demo_data.php

# Optional: Wipe sample assets/employees afterward while keeping your user accounts & settings
php scripts/clear_db_except_users.php

# Run the 10-point CLI smoke-test suite to verify DB, PSR-4 autoloading (Controllers, Models, Services), routing, tags, depreciation & permissions
php scripts/smoke_test.php
```

### 10.2 Post-Deployment Checklist

1. Log in at `https://<YOUR_SERVER_IP_OR_DOMAIN>/` and **immediately change the default Super Admin password** under **User Accounts** (`/?page=users`).
2. Open **Branches** (`/?page=branches`) to register your regional offices (e.g., `DHK`, `NYC`, `MNL`, `LON`) and assign each branch's **Local Currency** (`BDT`, `USD`, `PHP`, `GBP`).
3. Open **Site Settings → Currency & Rates** (`/?page=settings&tab=currency`) to select your system **Base Currency**, configure exchange rates, and choose your **Requisition & Expense Reporting Currency (HQ Consolidation)**.
4. Open **Site Settings → Branding & Theme**, **SMTP & Test Email** (run **Send Live Test Email**), and **Forms & Certificates** to customize your company logo, **IT Equipment Allocation Form**, **Clearance Certificate**, **Gate Pass**, and **Vendor Work Order** signatory details and presets.
5. Verify the scheduled alert digest preview from CLI (`php scripts/send_digest.php --dry-run`) once SMTP is configured.

### 10.3 Automated Daily Backups & Actionable Alert Digest (Cron)

```bash
sudo crontab -e
```

Add the following scheduled jobs:

- **02:00 AM Daily:** Full compressed backup of MariaDB + uploaded files (`storage/uploads/` & `public/uploads/`) into `/var/www/nsg_asset/storage/backups/` with automatic retention cleanup via `scripts/backup.php` (also downloadable/restorable from **Site Settings → Backup & Recovery**).
- **08:00 AM Daily:** Proactive HTML/plain-text alert digest emailed to active `Super Admin` and `IT Administrator` users via PHPMailer (`scripts/send_digest.php`) for expiring warranties (30-day window), offboarded staff holding active devices, and overdue 90-day floor audits.

```cron
0 2 * * * /usr/bin/php /var/www/nsg_asset/scripts/backup.php >> /var/www/nsg_asset/storage/logs/backup.log 2>&1
0 8 * * * /usr/bin/php /var/www/nsg_asset/scripts/send_digest.php >> /var/www/nsg_asset/storage/logs/digest.log 2>&1
```

---

## 11. Continuous Git Updates & Production Troubleshooting

### 11.1 Standard Zero-Downtime Update & Verification Command (AlmaLinux / RHEL 9)

First ensure Git trusts `/var/www/nsg_asset` when owned by `nginx:nginx` (one-time setup):

```bash
sudo git config --global --add safe.directory /var/www/nsg_asset
```

Whenever new code, migrations, or refactored classes/views are pushed to `main`, pull changes, regenerate the optimized PSR-4 autoload map, apply any pending database migrations, run the 10-point smoke-test suite, restore ownership & SELinux contexts, and reload PHP-FPM and Nginx:

```bash
cd /var/www/nsg_asset && git pull origin main && composer dump-autoload -o && php scripts/migrate.php && php scripts/smoke_test.php && chown -R nginx:nginx /var/www/nsg_asset && restorecon -Rv /var/www/nsg_asset && systemctl restart php-fpm nginx
```

### 11.2 Logo Path Resolution Across Subfolder (XAMPP) & Root (Nginx) Deployments

- Always store `app_logo` in `system_settings` as a clean relative path (e.g., `uploads/logo_<hash>.png`) without a leading `/` or `/nsg_asset/public/` prefix.
- View templates (`app/Views/layout.php`, `app/Views/auth/login.php`, and `app/Views/assignments/clearance_print.php`) render `<?= e(ltrim($appLogo, '/')) ?>` so logos load identically whether hosted at `http://localhost/nsg_asset/public/` or `https://<SERVER_IP>/`.
- PDF generators (`app/Services/Exports.php`, `app/Services/AllocationFormService.php`, `app/Services/WorkOrderService.php`, `app/Services/RequisitionExpenseService.php`, and `app/Controllers/OrganizationController.php`) embed the logo from disk as a Base64 Data URI so Dompdf renders the logo reliably without HTTP loopback requests.

### 11.3 Resolving File Upload Errors (`error code: 6` or `public/uploads` Permission Denied)

- On AlmaLinux 9 / RHEL 9, verify all three layers:
  1. **PHP Temporary Upload Directory (`error code: 6` / `UPLOAD_ERR_NO_TMP_DIR`):** Confirm `upload_tmp_dir = /var/lib/php/tmp_uploads` is set in `/etc/php.d/99-nsg-asset.ini`, `/var/lib/php/tmp_uploads` has `1777` permissions owned by `nginx:nginx`, and its SELinux label is `httpd_sys_rw_content_t`.
  2. **PHP-FPM Pool User:** Run `grep -E '^(user|group)\s*=' /etc/php-fpm.d/www.conf` and ensure both equal `nginx` (not `apache`), then `systemctl restart php-fpm`.
  3. **SELinux Write Context:** Run `ls -Zd /var/www/nsg_asset/public/uploads /var/www/nsg_asset/storage` and confirm both show `httpd_sys_rw_content_t` (configured in Section 6).

### 11.4 Resolving Browser "Unencrypted Connection" & Camera Scanner Warnings

- Submitting login credentials or accessing `navigator.mediaDevices.getUserMedia()` over plain `http://` triggers browser security warnings and blocks camera barcode scanning.
- Ensure Nginx listens on `443 ssl` with a SAN certificate (`subjectAltName=IP:<SERVER_IP>`) as shown in Sections 8–9, and set `APP_URL=https://<SERVER_IP>` in `.env`.
- If Nginx logs `conflicting server name "_" on 0.0.0.0:80`, remove or comment out the default `server { listen 80 default_server; ... }` block inside `/etc/nginx/nginx.conf` so `/etc/nginx/conf.d/nsg_asset.conf` handles all HTTP-to-HTTPS redirects cleanly.

### 11.5 Employee ID Auto-Generation & Work Mode Matrix

- Employee codes follow the deterministic format `NSG-{BRANCH_CODE}-{DEPT_CODE}-{SEQ}` (e.g., `NSG-DHK-IT-001`), derived from the active branch's `code` and the department name's uppercase initials/prefix with 3-digit zero-padded sequence increments per branch-department pair.
- Employee work locations are tracked via `employees.work_mode` (`onsite`, `wfh`, `hybrid`), defaulting to `onsite` and filterable across the **Employee Directory**, **Asset Reports & Analytics**, and CSV/PDF exports.
