# Noor Staffing Group — Global IT Asset Management

A Core PHP + MySQL application starter with asset registration, global branch/category-based asset IDs, assignments, inventory verification, maintenance, vendors, reports, CSV, PDF, QR codes, barcode-ready labels, audit logs, roles, and setup guidance.

## Asset ID standard

`NSG-{BRANCH_CODE}-{CATEGORY_CODE}{SEQUENCE}`

Examples:
- `NSG-DHK-100001` — Dhaka laptop
- `NSG-DHK-200001` — Dhaka monitor
- `NSG-NYC-100001` — New York laptop
- `NSG-MNL-300001` — Manila headphone

Defaults implemented from the proposed design:
- Separate sequence per branch and category.
- Branch-level location codes.
- Fixed centrally managed category codes (editable by Super Admin; do not reuse/change codes after use).
- Sequence starts at 00001 within each branch/category.
- Asset ID is immutable after creation and remains unchanged after transfer.
- Retired/deleted assets never release their identifier.
- Database transaction + row locking protects concurrent ID generation.

The human-readable Asset ID is separate from the internal numeric database primary key.

## Requirements

- PHP 8.1+ (8.2+ recommended)
- MySQL 8.0+ / MariaDB 10.6+
- Apache with `mod_rewrite` (optional; direct PHP routes work)
- PHP extensions: PDO MySQL, mbstring, fileinfo, gd (QR PNG), openssl
- Composer

## Install (XAMPP / Apache)

1. Copy this folder into `htdocs/nsg_asset_management`.
2. Create a MySQL database named `nsg_asset_management`.
3. Copy `.env.example` to `.env` and set database credentials and `APP_URL`.
4. In this folder run:
   ```bash
   composer install
   ```
5. Import `database/schema.sql` using phpMyAdmin or:
   ```bash
   mysql -u root -p nsg_asset_management < database/schema.sql
   ```
6. Create the first administrator:
   ```bash
   php scripts/create_admin.php admin@example.com "Change This Password" "System Administrator"
   ```
7. Ensure `storage/` and `storage/uploads/` are writable by Apache.
8. Open `http://localhost/nsg_asset_management/public/`.

If you use a virtual host, point the document root to the `public/` directory. This is strongly recommended for production.

## Included features

- Authentication, password hashing, session protection, role checks
- Dashboard metrics
- Branches, departments, employees, categories
- Asset create/list/view/update, category-specific specifications as JSON
- Atomic category/branch sequence allocation
- Assignment, return, transfer history
- QR label generation (PNG) and printable label sheet
- Inventory sessions and per-asset verification
- Maintenance records
- Vendors and purchase details
- Warranty tracking
- Reports with filters and CSV export
- PDF reports and PDF labels (Dompdf)
- Audit trail
- Settings and user/role management foundation
- CSRF protection, PDO prepared statements, output escaping, upload validation

## Routes

- `/?page=dashboard`
- `/?page=assets`
- `/?page=asset-create`
- `/?page=asset&id=1`
- `/?page=employees`
- `/?page=branches`
- `/?page=categories`
- `/?page=assignments`
- `/?page=inventory`
- `/?page=maintenance`
- `/?page=reports`
- `/?page=users`
- `/?page=login`

## Important deployment guidance

This is a functional baseline intended to be configured and tested in your environment before production rollout. Before importing a real inventory:
- Change the default app secret in `.env`.
- Use HTTPS.
- Create individual accounts; do not share admin credentials.
- Configure automated encrypted off-site database backups.
- Restrict database and storage permissions.
- Test restore procedures.
- Review local privacy, retention, and employee monitoring requirements for every country where NSG operates.
- Do not expose `storage/`, `.env`, `vendor/`, `database/`, or `scripts/` publicly. The included `.htaccess` denies access to sensitive paths when Apache honors it.
- Configure a production mail transport if email alerts are enabled.
- Have a qualified administrator perform a security review before production use.

## Notes

- QR codes use `endroid/qr-code`; the QR payload is an application URL with the asset's opaque numeric ID. Asset details still require login.
- PDF generation uses Dompdf. CSV export is UTF-8 with BOM for spreadsheet compatibility.
- Barcode field/label layout is included as a barcode-ready label; QR is implemented. Add a barcode library if you want generated Code 128 graphics.
- The UI is responsive Bootstrap 5.
