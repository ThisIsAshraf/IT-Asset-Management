# Noor Staffing Group — Global IT Asset Management

A Core PHP 8.1+ & MySQL/MariaDB enterprise IT asset lifecycle platform built on a PSR-4 compliant MVC + Service layer architecture (`app/Controllers/`, `app/Services/`, `app/Views/`), featuring atomic branch/category asset tag generation, legacy tag migration, multi-currency valuation, employee custody assignments, single-page PDF IT Equipment Allocation Forms with tokenized e-signatures, bulk Excel/CSV import, barcode/QR label printing, camera scanning, physical inventory verification, maintenance tracking, depreciation, audit trails, and white-label system settings.

---

## Documentation Suite

- **[Administrator & Operations Guide (`ADMIN_GUIDE.md`)](docs/ADMIN_GUIDE.md)** — Role-based access control, user administration, system branding, base currency & exchange rates, SMTP mail configuration, IT Equipment Allocation Form templates, bulk spreadsheet migration, depreciation, offboarding clearance, and CLI maintenance utilities.
- **[User & Field Operator Guide (`USER_GUIDE.md`)](docs/USER_GUIDE.md)** — Day-to-day asset registration, live currency conversion, custody assignments, generating & emailing allocation handover forms, inter-branch transfers, barcode/QR label printing, mobile camera scanning, maintenance tickets, and physical floor audits.
- **[Production Deployment Guide (`DEPLOYMENT_GUIDE.md`)](docs/DEPLOYMENT_GUIDE.md)** — Step-by-step production server setup for AlmaLinux 9 / Rocky Linux 9 / RHEL 9 and Ubuntu LTS (22.04 / 24.04) with Nginx, PHP-FPM, MariaDB, Composer, SELinux, SSL/TLS, and automated backups.
- **[REST API v1 Reference & Integration Guide (`API_GUIDE.md`)](docs/API_GUIDE.md)** — Complete REST API v1 specification covering Bearer token authentication, role-based access scopes, rate limiting, Postman environment configuration, schema-verified endpoints (Assets, Assignments, Employees, Procurement, and Reports), JSON payloads, error codes, and request telemetry.

---

## Architecture & Directory Structure

```text
nsg_asset/
├── app/
│   ├── Controllers/        # 15 domain HTTP controllers (App\Controllers\*)
│   ├── Services/           # 9 business logic, PDF/CSV/Excel, OAuth & upload services (App\Services\*)
│   ├── Views/              # Decoupled PHP presentation templates organized 1-to-1 by domain
│   ├── Auth.php            # Session authentication & RBAC enforcement
│   ├── bootstrap.php       # Environment loader, timezone initialization & core bootstrap
│   ├── Database.php        # Singleton PDO MySQL/MariaDB connector
│   ├── helpers.php         # Global escaping, CSRF, URL, flash & formatting helpers
│   └── Router.php          # Front controller GET/POST route dispatcher
├── database/
│   └── schema.sql          # Full relational schema & seed tables
├── docs/                   # Administrator, User & Deployment guides
├── public/                 # Public web document root (index.php, assets/, uploads/)
├── scripts/                # CLI seeding, backup & maintenance utilities
└── storage/                # Protected runtime uploads & logs
```

---

## Asset ID Standard

`NSG-{BRANCH_CODE}-{CATEGORY_CODE}{SEQUENCE}`

Examples:

- `NSG-DHK-100001` — Dhaka Laptop
- `NSG-DHK-300001` — Dhaka Monitor
- `NSG-NYC-100001` — New York Laptop
- `NSG-MNL-100001` — Manila Laptop

Core tagging rules:

- Separate 5-digit zero-padded sequence (`00001`–`99999`) maintained atomically per branch and category in `asset_counters`.
- Branch-level location codes (`DHK`, `NYC`, `MNL`, etc.) and centrally managed numeric category codes (`0–9`).
- Permanent Asset IDs are immutable after creation and remain unchanged across inter-branch transfers or decommissioning.
- Row-level pessimistic locking (`SELECT ... FOR UPDATE`) inside database transactions prevents duplicate sequence tags under concurrent requests.
- Optional **Previous Asset Tag** (`previous_asset_tag`) preserves legacy spreadsheet or prior tracking identifiers alongside the permanent NSG tag.

---

## System Requirements

- **PHP:** 8.1+ (8.2 or 8.3 recommended)
- **Database:** MySQL 8.0+ or MariaDB 10.6+
- **Web Server:** Nginx + PHP-FPM (production) or Apache with `mod_rewrite` (XAMPP/local)
- **Required PHP Extensions:** `pdo_mysql`, `mbstring`, `xml`, `gd`, `zip`, `intl`, `bcmath`, `curl`, `fileinfo`, `openssl`
- **Composer Packages (`composer.json`):**
  - `vlucas/phpdotenv` (`^5.6`)
  - `endroid/qr-code` (`^5.0`)
  - `dompdf/dompdf` (`^3.0`)
  - `phpoffice/phpspreadsheet` (`^5.11`)
  - `phpmailer/phpmailer` (`^7.2`)

---

## Quick Start Installation (XAMPP / Local Apache)

1. Place the project directory inside your web root (e.g., `C:\xampp\htdocs\nsg_asset`).
2. Create a MySQL database named `nsg_asset_management` (`utf8mb4_unicode_ci`).
3. Copy `.env.example` to `.env` and configure your database credentials and `APP_URL`:
   ```bash
   cp .env.example .env
   ```
4. Install Composer dependencies and build the optimized PSR-4 autoloader:
   ```bash
   composer install --optimize-autoloader
   ```
5. Import `database/schema.sql` (see [DEPLOYMENT_GUIDE.md](docs/DEPLOYMENT_GUIDE.md) Section 4.3).
6. Seed initial roles, branches, categories, demo inventory, and the default Super Admin account (`admin@noorstaffing.com` / `admin123`):
   ```bash
   php scripts/seed_demo_data.php
   ```
   _(Optional)_ To wipe sample inventory and start with a clean slate while keeping your user accounts, roles, and system settings intact:
   ```bash
   php scripts/clear_db_except_users.php
   ```
7. Ensure `public/uploads/`, `storage/uploads/`, and `storage/logs/` are writable by the web server.
8. Open `http://localhost/nsg_asset/public/` and change the default Super Admin password immediately.

> For production Linux deployments (Nginx + PHP-FPM + MariaDB + HTTPS), point the web server document root strictly to `public/` and follow **[DEPLOYMENT_GUIDE.md](docs/DEPLOYMENT_GUIDE.md)**.

---

## Key Features

- **Role-Based Access Control & Security:** `Super Admin` and `IT Administrator` roles, BCRYPT password hashing, Google/Microsoft OAuth SSO support, CSRF token verification, PDO prepared statements, output escaping, and strict upload validation.
- **Executive Dashboard & Alerts:** Real-time fleet status cards, warranty expiration warnings (30-day window), overdue 90-day physical audit alerts, and offboarded staff custody checks.
- **Asset Lifecycle & Custom Specifications:** Full create/view/edit/dispose workflows, dynamic per-category specification schemas (`RAM`, `Storage`, `Processor`, `OS`, `Display`, `MAC Address`, etc.), legacy `Previous Asset Tag` support, and straight-line depreciation valuation.
- **Multi-Currency Base Anchor & Live Conversion:** Configurable system **Base Currency** and dynamic exchange rates in **Settings**, with real-time conversion previews and optional automatic base-currency conversion during asset registration.
- **IT Equipment Allocation Forms & E-Signature Portal:** Dedicated handover form generator (`/?page=allocation-forms`) that automatically selects Single-Item or Multi-Item PDF layouts, pre-fills employee and hardware specs, downloads single-page A4 PDFs, and emails tokenized 1-click electronic signature links via PHPMailer with SHA-256 verification proofs.
- **Bulk Excel & CSV Migration:** 12-column `.xlsx`/`.xls`/`.csv` bulk importer with downloadable CSV template, duplicate serial detection, auto-assignment by employee code, and legacy tag import.
- **Custody, Transfers & Offboarding Clearance:** Atomic check-out/check-in, inter-branch relocation history, batch offboarding asset return, and printable IT Clearance Certificates.
- **Labels, Barcode/QR Scanning & Physical Audits:** Printable Code 128 / QR asset labels, batch label sheets, custom label builder, live mobile camera barcode scanner (`/?page=scan`), and floor inventory audit sessions.
- **Procurement, Warranties & Maintenance:** Vendor directory, Purchase Order tracking, warranty policy alerts, and repair ticket workflows.
- **White-Label System Settings & Audit Trail:** Customizable application title, logo, sidebar color palette, login screen copy, allocation PDF colors/logo dimensions/templates, SMTP settings with live test dispatch, and an immutable forensic audit log.

---

## Application Routes

### Core Application Routes (Authenticated)

- `/?page=dashboard` — Executive metrics & system alerts
- `/?page=assets` — Asset register with search (Tag, Legacy Tag, Serial, Name, Employee)
- `/?page=asset-create` — Register new asset with live currency conversion & dynamic specs
- `/?page=asset&id=1` — Asset profile, depreciation, specs, warranties, transfers, attachments & audit log
- `/?page=assignments` — Device check-out, returns & handover form shortcuts
- `/?page=allocation-forms` — Single & Multi-Item IT Equipment Allocation Form generator & email dispatch
- `/?page=scan` — Camera & USB/Bluetooth barcode lookup scanner
- `/?page=purchases` — Procurement & Purchase Orders
- `/?page=warranties` — Warranty coverage & expiration tracking
- `/?page=maintenance` — Repair tickets & vendor service tracking
- `/?page=inventory` — Physical floor audit sessions
- `/?page=employees` — Employee directory & offboarding clearance
- `/?page=clearance&id=1` — Employee IT offboarding & printable clearance certificate
- `/?page=branches` — Branch offices & location codes
- `/?page=departments` — Organizational departments
- `/?page=categories` — Asset categories & custom specification schemas
- `/?page=vendors` — Hardware & service vendor directory
- `/?page=reports` — Filtered inventory reports, CSV/PDF exports & batch label sheets
- `/?page=import` — Bulk Excel & CSV asset importer
- `/?page=audit-logs` — System-wide forensic audit trail
- `/?page=users` — User & role administration _(Super Admin)_
- `/?page=settings` — Branding, base currency, exchange rates, allocation templates, SSO & SMTP _(Super Admin)_

### Public / Guest Routes

- `/?page=login` — Staff authentication portal
- `/?page=sign-allocation&token=...` — Tokenized employee electronic signature portal for IT Equipment Allocation Forms

---

## Security & Production Guidance

- Point your web server document root exclusively to `public/` so `.env`, `app/`, `database/`, `scripts/`, `storage/`, and `vendor/` are never web-accessible.
- Set `APP_ENV=production` and `APP_DEBUG=false` in `.env`, and serve all traffic over HTTPS.
- Replace all default seeded passwords immediately upon deployment and enforce individual operator accounts.
- Configure automated daily compressed `mysqldump` backups and periodically test restoration procedures.
