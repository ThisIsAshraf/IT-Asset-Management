# Feature Matrix and Implementation Notes

| Feature                              | Included Status | Implementation Notes                                                                                         |
| ------------------------------------ | --------------- | ------------------------------------------------------------------------------------------------------------ |
| Login / Password Hashing             | Yes             | Secure BCRYPT password hashing, session lifecycle control, CSRF tokens                                       |
| Role-Based Access Control (RBAC)     | Yes             | Super Admin and IT Administrator roles with route-level enforcement (`Auth::requireRole`)                    |
| User & Account Management            | Yes             | Admin UI (`/?page=users`) for creating accounts, password resets, and account toggling                       |
| Dashboard Metrics & KPIs             | Yes             | Total counts, active assignments, available stock, maintenance metrics, and alert triggers                   |
| Multi-Branch Tracking                | Yes             | Physical branch isolation (DHK, NYC, MNL) with permanent, branch-prefixed asset tagging                      |
| Dynamic Category Specifications      | Yes             | Schema definitions via admin UI (`category_spec_definitions`), rendering dynamic form fields per category    |
| Asset Registration & Search          | Yes             | Full asset catalog, multi-parameter search/filters, and comprehensive asset profile view                     |
| Employee Directory & Custody         | Yes             | Employee profiles, department mapping, and active custody tracking                                           |
| Assignment & Return Workflow         | Yes             | Handover and check-in workflows logging condition status and return notes                                    |
| Inter-Branch Asset Transfers         | Yes             | Transfer workflow between branches with full movement audit history (`asset_transfers`)                      |
| 1D Barcode Generation (Code 128)     | Yes             | Native SVG Code 128 barcode rendering; browser-printable single labels and multi-label sheets                |
| Mobile & Camera Barcode Scanner      | Yes             | In-browser camera scanning via `html5-qrcode` plus hardware USB/Bluetooth barcode wedge support              |
| Physical Floor Audits & Verification | Yes             | Inventory audit sessions (`inventory_sessions`), device verification, and 90-day ghost asset detection       |
| Maintenance & Repair Lifecycle       | Yes             | Ticket dispatch, third-party vendor assignment, invoice attachment, and resolution to stock or retirement    |
| Procurement & Vendor Directory       | Yes             | Vendor management directory, Purchase Order (PO) tracking, and cost allocation                               |
| Warranty Tracking & Alerts           | Yes             | Contract policy tracking with automated dashboard notifications for warranties expiring within 30 days       |
| Straight-Line Depreciation Engine    | Yes             | Dynamic monthly depreciation and net book value calculation based on category lifespans                      |
| Decommissioning & Salvage Disposal   | Yes             | Decommissioning workflow supporting scrapping, recycling, salvage sales, and loss tracking                   |
| Employee Offboarding Clearance       | Yes             | Single-click staff clearance returning all held equipment back to available stock                            |
| Bulk Excel / CSV Import              | Yes             | Spreadsheet ingestion powered by `phpoffice/phpspreadsheet` with validation and duplicate prevention         |
| Export Formats (CSV / PDF)           | Yes             | Direct data exports for asset registers, audit trails, and printable reports                                 |
| Immutable Audit Logging              | Yes             | Comprehensive mutation logging capturing actor, action, target entity, JSON payloads, and IP addresses       |
| Secure File Upload & Storage         | Yes             | Attachment engine for invoices and receipts; protected storage via `.htaccess` / Nginx block rules           |
| Automated Disaster Recovery Backups  | Yes             | CLI backup utility (`scripts/backup.php`) compressing MySQL database dumps and uploaded media into `.tar.gz` |
| Seeder & Maintenance Scripts         | Yes             | Dedicated CLI scripts for demo dataset seeding and non-destructive database clearing                         |

---

### Implementation Notes

- **Architecture:** Lightweight MVC application utilizing native PHP routing, PHP Data Objects (PDO) with prepared statements, and Bootstrap 5 for the user interface.
- **Security & Hardening:** Enforces CSRF token validation on all mutating POST requests, session expiry control, and strict web server directory isolation preventing direct HTTP access to the `/storage` and internal directories.
- **Production Deployment:** Verified on Enterprise Linux distributions (AlmaLinux 9, Rocky Linux 9, RHEL 9) and Ubuntu LTS (22.04 / 24.04) running under Nginx / Apache with PHP-FPM 8.2+.
