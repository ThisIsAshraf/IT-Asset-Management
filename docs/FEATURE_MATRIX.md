# Feature Matrix and Implementation Notes

| Feature                              | Included Status | Implementation Notes                                                                                                                     |
| ------------------------------------ | --------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| Login / Password Hashing             | Yes             | Secure BCRYPT password hashing, session lifecycle control, and CSRF token verification                                                   |
| OAuth 2.0 Single Sign-On (SSO)       | Yes             | Google & Microsoft Entra ID (Azure AD) OAuth login integration (`App\Services\OAuthService`)                                             |
| Role-Based Access Control (RBAC)     | Yes             | Super Admin and IT Administrator roles with controller-level enforcement (`Auth::requireRole` / `BaseController::requireRoles`)          |
| User & Account Management            | Yes             | Admin UI (`/?page=users`) for creating accounts, password resets, and account status toggling                                            |
| Dashboard Metrics & KPIs             | Yes             | Total counts, active assignments, available stock, maintenance metrics, and alert triggers                                               |
| Multi-Branch Tracking                | Yes             | Physical branch isolation (DHK, NYC, MNL) with permanent, branch-prefixed asset tagging                                                  |
| Dynamic Category Specifications      | Yes             | Schema definitions via admin UI (`category_spec_definitions`), rendering dynamic form fields per category                                |
| Asset Registration & Legacy Tagging  | Yes             | Full asset catalog, multi-parameter search (Tag, Legacy `previous_asset_tag`, Serial, Employee), and comprehensive asset profile view    |
| Multi-Currency & Live Conversion     | Yes             | Configurable Base Currency and exchange rates (`SettingsController`) with live conversion previews on asset registration                 |
| Employee Directory & Custody         | Yes             | Employee profiles, department mapping, deterministic employee ID generation, and active custody tracking                                 |
| Assignment & Return Workflow         | Yes             | Atomic check-out/check-in workflows logging condition status, return notes, and pessimistic row locking (`FOR UPDATE`)                   |
| Allocation Forms & E-Signature       | Yes             | Single & Multi-Item A4 PDF generation (`App\Services\AllocationFormService`), PHPMailer dispatch, and SHA-256 public e-signature portal  |
| Inter-Branch Asset Transfers         | Yes             | Transfer workflow between branches with full movement audit history (`asset_transfers`)                                                  |
| 1D Barcode & QR Label Studio         | Yes             | Native SVG Code 128 & `endroid/qr-code` rendering (`App\Services\BarcodeService`), batch label sheets, and custom label builder          |
| Mobile & Camera Barcode Scanner      | Yes             | In-browser camera scanning (`/?page=scan`) via `html5-qrcode` plus hardware USB/Bluetooth barcode wedge lookup                           |
| Physical Floor Audits & Verification | Yes             | Inventory audit sessions (`inventory_sessions`), device verification (`InventoryAuditController`), and 90-day ghost asset detection      |
| Maintenance & Repair Lifecycle       | Yes             | Ticket dispatch, third-party vendor assignment, invoice attachment, and resolution to stock or retirement                                |
| Procurement & Vendor Directory       | Yes             | Vendor management directory, Purchase Order (PO) tracking, and cost allocation (`CatalogProcurementController`)                          |
| Warranty Tracking & Alerts           | Yes             | Contract policy tracking with automated dashboard notifications (`App\Services\NotificationService`) for 30-day expiring warranties      |
| Straight-Line Depreciation Engine    | Yes             | Dynamic monthly depreciation and net book value calculation (`App\Services\DepreciationService`) based on category lifespans             |
| Decommissioning & Salvage Disposal   | Yes             | Decommissioning workflow supporting scrapping, recycling, salvage sales, and loss tracking                                               |
| Employee Offboarding Clearance       | Yes             | Single-click staff clearance returning all held equipment to stock and printable IT Clearance Certificates                               |
| Bulk Excel / CSV Import              | Yes             | 12-column spreadsheet ingestion (`App\Services\ImportService`) powered by `phpoffice/phpspreadsheet` with duplicate prevention           |
| Export Formats (CSV / PDF)           | Yes             | Direct data exports (`App\Services\Exports`) for filtered asset registers, audit trails, and Dompdf printable reports                    |
| White-Label System Settings & SMTP   | Yes             | Customizable branding, logo, sidebar palette, login copy, allocation PDF templates, and PHPMailer SMTP configuration with live test mail |
| Immutable Audit Logging              | Yes             | Comprehensive mutation logging capturing actor, action, target entity, JSON payloads, and IP addresses                                   |
| Secure File Upload & Storage         | Yes             | Attachment engine (`App\Services\UploadService`) for invoices and receipts; protected storage via `.htaccess` / Nginx block rules        |
| Automated Disaster Recovery Backups  | Yes             | CLI backup utility (`scripts/backup.php`) compressing MySQL database dumps and uploaded media into `.tar.gz`                             |
| Seeder & Maintenance Scripts         | Yes             | Dedicated CLI scripts (`scripts/seed_demo_data.php`, `scripts/clear_db_except_users.php`) for seeding and non-destructive resets         |

---

### Implementation Notes

- **PSR-4 MVC + Service Architecture:** Modular PHP 8.1+ codebase organized under `App\` (`app/Controllers/` for 15 HTTP domain controllers, `app/Services/` for 9 business logic/PDF/export/integration services, `app/Views/` for 1-to-1 decoupled view templates, and `app/` core infrastructure), using PDO prepared statements and Bootstrap 5.
- **Security & Hardening:** Enforces CSRF token validation on all mutating POST requests, session expiry control, BCRYPT password hashing, and strict web server directory isolation preventing direct HTTP access to `/storage`, `/app`, `/scripts`, and `.env`.
- **Production Deployment:** Verified on Enterprise Linux distributions (AlmaLinux 9, Rocky Linux 9, RHEL 9) and Ubuntu LTS (22.04 / 24.04) running under Nginx / Apache with PHP-FPM 8.2+.
