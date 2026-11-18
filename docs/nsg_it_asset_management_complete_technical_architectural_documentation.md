# NSG IT Asset Management (`nsg_asset`) — Complete Technical & Architectural Documentation

**Project Name:** NSG IT Asset Management  
**Package:** `noor-staffing-group/it-asset-management`  
**Architecture Pattern:** Layered Modular MVC (Front Controller → Declarative Router → Thin Controllers → Models & Domain Services → Standalone Views)  
**Runtime Stack:** PHP 8.1+ (Strict Types), MySQL / MariaDB (PDO Prepared Statements), Composer PSR-4 Autoloading (`App\` → `app/`)

---

## 1. Executive Summary & Architectural Overview

**NSG IT Asset Management** is an enterprise IT hardware lifecycle, custody, procurement, audit, and compliance management platform built for **Noor Staffing Group**. It tracks physical IT assets from initial purchase order and tag generation (`NSG-{BRANCH}-{CAT}{SEQ}`) through employee checkout, inter-branch relocation, preventive/corrective maintenance, straight-line financial depreciation, physical floor audits, and final decommissioning.

Following the completion of **Phase 12 (Thin Controllers & `app/Models/` Data Layer)** and **Phase 13 (Standalone `app/Views/` Templates)**, the application enforces strict separation of concerns across four distinct layers:

1. **Entry & Routing Layer (`public/index.php`, `app/bootstrap.php`, `app/Router.php`):** Single front-controller entry point that initializes environment configuration, database connections, sessions, RBAC helpers, and dispatches `?page=...` routes via declarative `GET_ROUTES` and `POST_ROUTES` lookup tables.
2. **Thin HTTP Controller Layer (`app/Controllers/*.php`):** Handles HTTP request parsing (`$_GET`, `$_POST`, `$_FILES`), authentication and Role-Based Access Control (`requireAuth()`, `requireRoles()`), audit logging triggers, flash notifications, HTTP redirects, CSV/PDF streaming, and view rendering.
3. **Data & Domain Logic Layer (`app/Models/*.php` & `app/Services/*.php`):**
   - **Models (`app/Models/`):** Encapsulate all SQL queries, pagination/filter builders, `FOR UPDATE` row-level pessimistic locking transactions, and data aggregation for each business domain.
   - **Services (`app/Services/`):** Encapsulate reusable, cross-cutting business engines (atomic asset tag sequences, straight-line depreciation math, Code 128 SVG barcode generation, Dompdf/PhpSpreadsheet exports, PHPMailer SMTP notifications, OAuth2 SSO, file uploads, and database/archive backups).
4. **Presentation Layer (`app/Views/**/*.php` & `public/assets/app.css`):** Pure PHP/HTML templates rendered inside the shared `app/Views/layout.php` shell (except standalone print/public-signature views).

---

## 2. Technology Stack & Why Each Component Is Used

| Component / Library | Version / Spec | Role in System | Architectural Rationale |
| :--- | :--- | :--- | :--- |
| **PHP (Strict Types)** | `>= 8.1` (`declare(strict_types=1)`) | Core backend language | Leverages `match` expressions, union/nullable types, `never` return types for exit/redirect helpers, and strict scalar coercion safety. |
| **MySQL / MariaDB + PDO** | InnoDB + `PDO` | Relational persistence | InnoDB enables row-level pessimistic locking (`SELECT ... FOR UPDATE`) and ACID transactions during asset tag generation, checkouts, transfers, and offboarding returns. |
| **Composer PSR-4** | `"App\\": "app/"` | Class autoloading | Eliminates manual `require_once` chains for all Controllers, Models, and Services; any class under `app/` resolves automatically. |
| **`vlucas/phpdotenv`** | `^5.6` | Environment configuration | Loads database credentials, `APP_URL`, `APP_KEY`, and environment flags from `.env` without hardcoding secrets in source control. |
| **`dompdf/dompdf`** | `^3.0` | Server-side PDF rendering | Converts styled HTML templates into downloadable/emailable A4 PDFs (Allocation Forms, Employee Directory exports, Asset Reports, Label Sheets). |
| **`phpoffice/phpspreadsheet`** | `^5.11` | Excel (`.xlsx`) import & export | Parses bulk asset import spreadsheets and generates formatted multi-column inventory workbooks. |
| **`endroid/qr-code`** | `^5.0` | QR code generation | Generates crisp QR codes for asset labels and mobile scanner lookup URLs alongside native Code 128 SVG barcodes. |
| **`phpmailer/phpmailer`** | `^7.2` | Transactional SMTP email | Delivers Equipment Allocation Forms with PDF attachments, e-signature links, and automated expiry/overdue digest alerts. |

---

## 3. End-to-End Request Lifecycle & File Connection Map

Every HTTP request flows through a predictable pipeline:

```text
Browser Request (?page=assets&q=MacBook)
   │
   ▼
public/.htaccess  ──►  public/index.php
                           │
                           ├──► require_once app/bootstrap.php
                           │       ├── vendor/autoload.php (PSR-4 + Composer libs)
                           │       ├── .env (Dotenv::createImmutable)
                           │       ├── app/Database.php (Singleton PDO connection)
                           │       ├── app/helpers.php (url, e, flash, audit, setting, timezone)
                           │       ├── app/Auth.php (Session user & RBAC checks)
                           │       └── app/Router.php
                           │
                           └──► Router::dispatch()
                                   │
                                   ├── Matches $_SERVER['REQUEST_METHOD'] + $_GET['page']
                                   │   against GET_ROUTES / POST_ROUTES
                                   │
                                   └── Calls Controller::method() (e.g., AssetController::index)
                                           │
                                           ├── BaseController::requireAuth() / requireRoles()
                                           ├── AssetModel::getPaginatedRegister($pdo, $_GET)
                                           │     └── Executes prepared SQL queries via PDO
                                           └── BaseController::view('assets/index', $data, 'Asset Register')
                                                 └── Renders app/Views/assets/index.php
                                                     inside app/Views/layout.php
```

---

## 4. Complete File-by-File Reference

### 4.1 Root Configuration & Tooling Files

| File | Purpose & Responsibilities | Connected To |
| :--- | :--- | :--- |
| **`composer.json`** | Declares PHP `>=8.1` requirement, third-party dependencies (`phpdotenv`, `endroid/qr-code`, `dompdf`, `phpspreadsheet`, `phpmailer`), and PSR-4 autoload mapping `"App\\": "app/"`. | `vendor/autoload.php`, `app/bootstrap.php` |
| **`composer.lock`** | Pins exact deterministic versions of all Composer packages for identical builds across Windows XAMPP and AlmaLinux production. | `composer.json` |
| **`.env.example`** | Template documenting all required environment variables (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_NAME`, `APP_URL`, `APP_KEY`). | `.env`, `app/bootstrap.php`, `app/Database.php` |
| **`.gitignore`** | Excludes `.env`, `/vendor`, runtime uploads (`public/uploads/*`, `storage/uploads/*`), logs (`storage/logs/*`), backups (`storage/backups/*`), and generated `folder_tree.txt`. | Git repository |
| **`generate_tree.php`** | CLI utility script that scans the repository and writes a clean ASCII directory tree to `folder_tree.txt`, excluding `.git`, `vendor`, `.env`, and collapsing runtime storage directories. | `folder_tree.txt` |
| **`README.md`** | Top-level repository overview, quick-start installation steps, and links to guides in `docs/`. | `docs/*.md` |

---

### 4.2 Public Web Root (`public/`)

| File | Purpose & Responsibilities | Connected To |
| :--- | :--- | :--- |
| **`public/index.php`** | Sole public HTTP entry point. Boots the application and delegates request routing to `Router::dispatch()`. | `app/bootstrap.php`, `app/Router.php` |
| **`public/.htaccess`** | Apache URL rewrite and security rules: routes clean requests to `index.php`, blocks direct web access to hidden dotfiles, and protects directory listings. | `public/index.php` |
| **`public/assets/app.css`** | Custom UI stylesheet supplementing Bootstrap 5 (sidebar navigation layout, KPI cards, dark/light contrast polish, print media rules, badge styling). | `app/Views/layout.php` |
| **`public/uploads/`** | Publicly served upload directory for company logos (`app_logo`), favicons, and asset thumbnails. Protected against PHP execution. | `app/Services/UploadService.php`, `app/Controllers/SettingsController.php` |

---

### 4.3 Core Application Infrastructure (`app/`)

| File | Purpose & Responsibilities | Connected To |
| :--- | :--- | :--- |
| **`app/bootstrap.php`** | Bootstraps Composer autoloading, loads `.env` via `Dotenv`, defines `ROOT_PATH`, `APP_NAME`, `APP_URL`, `APP_KEY`, sets application timezone, and loads core classes (`Database`, `helpers`, `Auth`, `Router`). | `public/index.php`, `scripts/*.php`, `vendor/autoload.php` |
| **`app/Database.php`** | Manages a singleton `PDO` connection (`Database::pdo()`) configured with `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, and UTF-8 (`utf8mb4`) charset. | `.env`, `app/Controllers/BaseController.php`, `scripts/*.php` |
| **`app/helpers.php`** | Global procedural helper library: URL builder (`url()`), XSS escaping (`e()`), flash messages (`flash()`), redirect (`redirect()`), `system_settings` reader (`setting()`), timezone formatting (`format_dt()`, `tz_label()`), and immutable audit trail logger (`audit()`). | All Controllers, Models, Services, and Views |
| **`app/Auth.php`** | Session-based authentication and RBAC guard (`Auth::check()`, `Auth::user()`, `Auth::id()`, `Auth::login()`, `Auth::logout()`, `Auth::hasRole()`). | `app/Controllers/AuthController.php`, `app/Controllers/BaseController.php`, `app/Views/layout.php` |
| **`app/Router.php`** | Central declarative router containing `GET_ROUTES` and `POST_ROUTES` maps (`page` slug → `[ControllerClass::class, 'method']`), plus `Router::layout()` for wrapping rendered view HTML inside `app/Views/layout.php`. | `public/index.php`, all `app/Controllers/*.php`, `app/Views/layout.php` |

---

### 4.4 Thin Controllers Layer (`app/Controllers/`)

Every controller extends `BaseController` and contains **zero raw SQL queries**. Controllers validate HTTP inputs, enforce RBAC, invoke Models or Services, record audit entries, set flash banners, and return views or file streams.

| Controller File | Domain & Responsibilities | Connected Models & Services | Rendered Views |
| :--- | :--- | :--- | :--- |
| **`BaseController.php`** | Abstract foundation providing `db()`, `userId()`, `requireAuth()`, `requireRoles()`, `view()`, and `json()` helpers to all subclasses. | `App\Database`, `App\Auth`, `App\Router` | `app/Views/layout.php` |
| **`AuthController.php`** | Handles local email/password login, logout, Google & Microsoft SSO initiation, and OAuth2 callback account linking/validation. | `App\Auth`, `App\Services\OAuthService`, `App\Controllers\OrganizationController` | `auth/login.php` |
| **`DashboardReportController.php`** | Renders the Executive Dashboard, filtered Asset Reports & Analytics, System Audit Trail viewer, CSV audit export, and Super Admin log purge. | `App\Models\DashboardReportModel` | `dashboard/index.php`, `dashboard/reports.php`, `dashboard/audit_logs.php` |
| **`AssetController.php`** | Renders the paginated Asset Register, single Asset Overview & Lifecycle page, Asset Registration form, asset creation/update POST handlers, and multi-currency price formatting (`formatCurrencyDisplay()`). | `App\Models\AssetModel`, `App\Services\AssetService`, `App\Controllers\SettingsController` | `assets/index.php`, `assets/detail.php`, `assets/create.php` |
| **`AssetOperationController.php`** | Handles inter-branch & custody transfers, asset returns to stock, decommissioning/disposals, warranty policy creation, file attachment uploads/deletions, and global transfer/warranty logs. | `App\Models\AssetOperationModel`, `App\Services\UploadService` | `operations/transfers.php`, `operations/warranties.php` |
| **`AssignmentController.php`** | Manages single/batch device checkout to employees, offboarding batch clearance returns, IT Clearance Directory, and printable Clearance Certificates. | `App\Models\AssignmentModel`, `App\Controllers\SettingsController` | `assignments/index.php`, `assignments/clearance_directory.php`, `assignments/clearance.php`, `assignments/clearance_print.php` |
| **`AllocationController.php`** | Manages the IT Equipment Allocation & Handover Form builder, draft saving, PDF download streaming, email dispatch, and the unauthenticated public employee e-signature portal. | `App\Models\AllocationModel`, `App\Services\AllocationFormService`, `App\Auth` | `allocations/index.php`, `allocations/public_sign.php` |
| **`MaintenanceController.php`** | Manages hardware repair/maintenance ticket creation, status/cost updates, ticket resolution (return to stock vs. irreparable retirement), and physical inventory verification checks. | `App\Models\MaintenanceModel` | `maintenance/index.php` |
| **`InventoryAuditController.php`** | Manages physical branch floor audit sessions (initiating audit sessions and listing branch assets with verification status). | `App\Models\InventoryAuditModel` | `inventory/index.php` |
| **`OrganizationController.php`** | Manages the Employee & Manager Directory, sequential `NSG-{BRANCH}-{DEPT}-{NNN}` code assignment, bulk CSV employee import, CSV/PDF directory exports, Branches, Departments, and RBAC Portal Users. | `App\Models\OrganizationModel`, `App\Services\Exports`, `Dompdf\Dompdf` | `organization/employees.php`, `organization/employee_detail.php`, `organization/branches.php`, `organization/departments.php`, `organization/users.php` |
| **`CatalogProcurementController.php`** | Manages Device Categories (codes `0–9`), category depreciation lifespans, dynamic custom specification field definitions, Vendor Directory, and Purchase Orders with invoice uploads. | `App\Models\CatalogProcurementModel` | `catalog/categories.php`, `catalog/category_fields.php`, `catalog/vendors.php`, `catalog/purchases.php` |
| **`LabelController.php`** | Renders the Batch Label Print Studio, Custom Label Template Builder, live label preview AJAX endpoint, printable sheet generator, and single asset SVG barcode endpoint. | `App\Services\BarcodeService`, `App\Controllers\SettingsController` | `labels/studio.php`, `labels/custom_builder.php` |
| **`ScannerApiController.php`** | Renders the mobile/handheld Barcode & QR Scanner UI and serves JSON lookup/action endpoints for rapid scan-to-inspect or scan-to-verify workflows. | `App\Database`, `App\Services\DepreciationService` | `scanner/index.php` |
| **`ImportController.php`** | Renders the Bulk Asset Import wizard, downloads sample Excel/CSV templates, and processes spreadsheet uploads into validated asset records. | `App\Services\ImportService` | `import/index.php` |
| **`SettingsController.php`** | Manages all 8 System Settings sub-pages (Branding, Currency & Exchange Rates, Date/Time, SMTP Mail, OAuth SSO, Print Templates, Label Defaults, and Backup & Restore) plus static config getters used across the app. | `App\Services\BackupService`, `App\Services\UploadService`, `App\Services\NotificationService` | `settings/index.php`, `settings/branding.php`, `settings/currency.php`, `settings/datetime.php`, `settings/smtp.php`, `settings/sso.php`, `settings/templates.php`, `settings/labels.php`, `settings/backup.php` |

---

### 4.5 Data Access & Transaction Models (`app/Models/`)

Models own all `PDO` queries, dynamic `WHERE` filter builders, pagination slices, and ACID database transactions.

| Model File | Database Tables Accessed | Key Methods & Responsibilities |
| :--- | :--- | :--- |
| **`DashboardReportModel.php`** | `assets`, `asset_categories`, `branches`, `purchases`, `asset_assignments`, `employees`, `departments`, `audit_logs`, `users`, `vendors` | `getDashboardData()` (KPI counts, multi-currency depreciated fleet valuation, 12-month trend, category/branch matrix), `getReportsData()` (filtered analytics & pagination), `getAuditLogsForExport()`, `purgeAuditLogs()`, `getPaginatedAuditLogs()`. |
| **`AssetModel.php`** | `assets`, `branches`, `asset_categories`, `asset_assignments`, `employees`, `purchases`, `vendors`, `asset_disposals`, `category_spec_definitions`, `asset_spec_values`, `warranties`, `attachments`, `asset_transfers`, `audit_logs` | `getAssetDetailData()` (fetches full 360° asset profile + depreciation + specs + warranties + transfers + audit logs), `getPaginatedRegister()` (search/status/branch/category filters + pagination), `getCreateFormLookups()`. |
| **`AssetOperationModel.php`** | `assets`, `asset_assignments`, `asset_transfers`, `asset_disposals`, `warranties`, `branches`, `employees`, `users` | `transferAsset()` (row-locked `FOR UPDATE` branch move + custody handoff), `returnAssetToStock()`, `disposeAsset()` (closes custody, sets `retired`/`missing`, upserts disposal record), `createWarranty()`, `getAllTransfers()`, `getWarrantiesData()`. |
| **`AssignmentModel.php`** | `assets`, `asset_assignments`, `employees`, `departments`, `branches`, `asset_categories` | `assignAssets()` (deadlock-safe sorted `FOR UPDATE` batch checkout), `processClearanceBatchReturn()` (routes `damaged` returns to `maintenance` and healthy returns to `available`), `getClearancePrintData()`, `getAssignmentsPageData()`, `getClearanceDirectoryData()`, `getEmployeeClearanceData()`. |
| **`AllocationModel.php`** | `allocation_forms`, `employees`, `branches`, `asset_assignments`, `users` | `getBuilderPageData()`, `saveForm()` (generates 48-char cryptographic `token` on insert), `markFormSent()`, `findById()`, `findByToken()`, `recordSignature()` (computes SHA-256 tamper-evident signature hash with timestamp and client IP). |
| **`MaintenanceModel.php`** | `maintenance_records`, `assets`, `asset_disposals`, `inventory_verifications`, `vendors`, `branches`, `users`, `attachments` | `recordVerification()` (`ON DUPLICATE KEY UPDATE` floor audit check), `createTicket()`, `updateTicket()`, `resolveTicket()` (transactional ticket closure, asset status restoration or scrap disposal, optional invoice upload), `getOperationsData()`. |
| **`InventoryAuditModel.php`** | `inventory_sessions`, `inventory_verifications`, `assets`, `branches` | `getSessionData()` (lists branch assets joined with session verification status), `createSession()`. |
| **`OrganizationModel.php`** | `employees`, `branches`, `departments`, `users`, `roles`, `system_settings`, `asset_assignments`, `assets`, `asset_categories` | `buildDepartmentCode()`, `generateEmployeeCode()` (`NSG-{BRANCH}-{DEPT}-{NNN}`), `createEmployee()`, `updateEmployee()`, `bulkImportEmployees()` (two-pass transactional upsert + deferred manager linking), `createBranch()`, `toggleBranch()`, `createDepartment()`, `toggleDepartment()`, `createUser()`, `updateUserAccess()`, `toggleUser()`, `resetUserPassword()`, `getEmployeesDirectoryData()`, `getEmployeeDetailData()`. |
| **`CatalogProcurementModel.php`** | `asset_categories`, `category_spec_definitions`, `system_settings`, `vendors`, `purchases`, `assets`, `maintenance_records`, `attachments`, `users` | `getAllCategories()`, `createCategory()`, `toggleCategory()`, `updateCategoryLifespan()`, `getCategoryWithFields()`, `createSpecDefinition()`, `deleteSpecDefinition()`, `getAllVendors()`, `createVendor()`, `getPurchasesAndVendors()`, `createPurchase()`. |

---

### 4.6 Domain & Infrastructure Services (`app/Services/`)

Services encapsulate complex business algorithms, file I/O, external protocols, and document generation independent of HTTP request/response lifecycles.

| Service File | Responsibilities & Key Methods | External / Internal Dependencies |
| :--- | :--- | :--- |
| **`AssetService.php`** | `nextAssetTag()` (atomic `FOR UPDATE` counter increment on `asset_counters` producing `NSG-{BRANCH}-{CAT}{00001}`), `create()` (inserts asset + custom spec values inside transaction), `update()` (updates metadata, per-asset `useful_life_months`, and custom spec values). | `App\Database`, `audit()` |
| **`DepreciationService.php`** | Straight-line financial depreciation engine: `getDefaultLifeMonths()`, `getCategoryLifeMonths()`, `resolveAssetPolicy()` (applies custom override → condition scaling `fair`/`damaged` → category default), `calculate()` (returns `initial_cost`, `salvage_value`, `monthly_rate`, `accumulated`, `current_value`, `depreciated_pct`). | `setting()` |
| **`AllocationFormService.php`** | `getEmployeeAssignedDevices()`, `buildDefaultPayload()` (maps hardware specs into Single-Item or Multi-Item form schema), `renderPdfBinary()` (renders branded Dompdf A4 allocation form with e-signature block), `sendToEmployee()` (emails PDF + signing link via PHPMailer). | `Dompdf\Dompdf`, `PHPMailer\PHPMailer`, `App\Controllers\SettingsController` |
| **`BarcodeService.php`** | Native pure-PHP Code 128B barcode encoder (`BarcodeService::svg()`) and QR code wrapper (`BarcodeService::qrDataUri()`). Renders crisp vector barcodes without GD/Imagick font dependencies. | `Endroid\QrCode` |
| **`Exports.php`** | Unified reporting & export engine: defines `REPORT_TYPES` and `AVAILABLE_COLUMNS`, `buildFilterQuery()` (shared SQL filter builder for reports, CSV, Excel, and PDF), `renderPdfHeaderHtml()` / `renderPdfFooterHtml()` (shared PDF branding header/footer). | `PhpOffice\PhpSpreadsheet`, `Dompdf\Dompdf`, `App\Services\DepreciationService` |
| **`ImportService.php`** | Bulk asset spreadsheet importer: validates `.xlsx`/`.csv` rows via PhpSpreadsheet, resolves branch/category/vendor/employee references, generates atomic asset tags, and inserts records transactionally. | `PhpOffice\PhpSpreadsheet`, `App\Services\AssetService` |
| **`NotificationService.php`** | `getActiveAlerts()` (scans database for expiring warranties within 30 days, overdue maintenance tickets, and unassigned damaged assets), `sendEmail()` (configured SMTP dispatcher), and daily digest email builder. | `PHPMailer\PHPMailer`, `App\Controllers\SettingsController` |
| **`OAuthService.php`** | Handles Google OAuth 2.0 and Microsoft Entra ID (Azure AD) OpenID Connect authorization URLs, token exchange, and verified user profile retrieval. | `App\Controllers\SettingsController` |
| **`UploadService.php`** | Secure file upload & deletion handler: validates MIME types and file size limits, stores private attachments in `storage/uploads/` and public branding assets in `public/uploads/`, and records rows in `attachments`. | `public/uploads/`, `storage/uploads/` |
| **`BackupService.php`** | Creates full database SQL dumps and `.tar.gz` / `.zip` system archives (database + `storage/uploads` + `public/uploads`) in `storage/backups/`, and restores from uploaded or saved backup archives. | `storage/backups/`, `App\Database` |

---

### 4.7 Presentation Templates (`app/Views/`)

All views are pure PHP presentation templates receiving an extracted associative array from `BaseController::view()`.

| View Directory / File | Rendered By Controller Method | Purpose |
| :--- | :--- | :--- |
| **`app/Views/layout.php`** | `Router::layout()` | Master authenticated UI shell: responsive sidebar navigation, top bar with active alert counter badge, flash message alerts, Bootstrap 5 + Bootstrap Icons, and footer. |
| **`app/Views/auth/login.php`** | `AuthController::loginForm()` | Standalone branded sign-in page supporting local password login plus conditional Google & Microsoft SSO buttons. |
| **`app/Views/dashboard/index.php`** | `DashboardReportController::dashboard()` | Executive Dashboard: 6 fleet status KPI cards, Net Depreciated Fleet Value card, Chart.js 12-month acquisition & category/branch charts, Category Inventory Matrix, and Recent Assets Quick-Peek drawer. |
| **`app/Views/dashboard/reports.php`** | `DashboardReportController::reports()` | Multi-filter Asset Reports & Analytics with dynamic column selector, CSV/Excel/PDF/Label-Sheet export triggers, and Manager Team Custody breakdown tab. |
| **`app/Views/dashboard/audit_logs.php`** | `DashboardReportController::auditLogsView()` | Paginated System Audit Trail with entity deep-links, formatted JSON metadata pills, CSV export, and Super Admin log purge modal. |
| **`app/Views/assets/index.php`** | `AssetController::index()` | Paginated Asset Register with search, status/branch/category filters, multi-currency cost display, and quick action links. |
| **`app/Views/assets/create.php`** | `AssetController::createForm()` | New Asset Registration form with branch/category selectors, PO linking, currency selector, and dynamic category spec fields. |
| **`app/Views/assets/detail.php`** | `AssetController::show()` | 360° Asset Overview: metadata, live Code 128 barcode & QR code, straight-line depreciation schedule card, custom specs, warranties, attachments, transfer modal, disposal modal, and asset audit log. |
| **`app/Views/assignments/index.php`** | `AssignmentController::assignments()` | Device Assignments workspace: multi-select available asset checkout form + active custody table with quick return modal. |
| **`app/Views/assignments/clearance_directory.php`** | `AssignmentController::clearanceView()` | Paginated IT Clearance & Offboarding directory filtering employees by Pending Clearance vs. Cleared status. |
| **`app/Views/assignments/clearance.php`** | `AssignmentController::clearanceView()` | Employee Offboarding Clearance workstation with per-device return condition selector (`Good` / `Fair` / `Damaged`), fault notes, and account deactivation toggle. |
| **`app/Views/assignments/clearance_print.php`** | `AssignmentController::clearancePrint()` | Standalone printable A4 IT Asset Clearance & Handover Certificate with customizable company header, accent colors, declaration text, and dual signature blocks. |
| **`app/Views/allocations/index.php`** | `AllocationController::index()` | IT Equipment Allocation Form Generator (Single-Item & Multi-Item modes), auto-populated from employee's assigned hardware, with Draft Save, Download PDF, and Email for E-Signature actions. |
| **`app/Views/allocations/public_sign.php`** | `AllocationController::publicSignView()` | Standalone public employee e-signature portal accessible via unique token link without requiring portal login. |
| **`app/Views/maintenance/index.php`** | `MaintenanceController::index()` | Maintenance & Repair Operations with Active vs. Completed tabs, ticket creation, vendor/cost updates, and ticket resolution modal. |
| **`app/Views/inventory/index.php`** | `InventoryAuditController::index()` | Physical Branch Floor Audit console for initiating branch audit sessions and logging per-asset verification results. |
| **`app/Views/operations/transfers.php`** | `AssetOperationController::transfersView()` | Global chronological log of all inter-branch relocations and custody transfers. |
| **`app/Views/operations/warranties.php`** | `AssetOperationController::warrantiesView()` | Warranty Policies & Expirations tracker with days-remaining countdown badges and new warranty modal. |
| **`app/Views/organization/employees.php`** | `OrganizationController::employeesView()` | Corporate Employee & Reporting Manager Directory with auto-ID preview (`NSG-{BRANCH}-{DEPT}-{NNN}`), work-mode badges, bulk CSV import modal, and CSV/PDF export buttons. |
| **`app/Views/organization/employee_detail.php`** | `OrganizationController::employeeDetail()` | Individual employee custody profile showing currently held hardware, historical assignments, and inline profile edit modal. |
| **`app/Views/organization/branches.php`** | `OrganizationController::branchesView()` | Office / Branch Locations management with asset and employee headcount totals. |
| **`app/Views/organization/departments.php`** | `OrganizationController::departmentsView()` | Corporate Departments management with derived department acronym codes and headcount metrics. |
| **`app/Views/organization/users.php`** | `OrganizationController::usersView()` | Super Admin Portal User & RBAC Access Management (role assignment, SSO-only vs. password mode enforcement, password reset, account enable/disable). |
| **`app/Views/catalog/categories.php`** | `CatalogProcurementController::categoriesView()` | Device Categories (`0–9`) management with inline default depreciation lifespan configuration. |
| **`app/Views/catalog/category_fields.php`** | `CatalogProcurementController::categoryFieldsView()` | Dynamic custom hardware specification field builder per category (text, number, date, select dropdowns). |
| **`app/Views/catalog/vendors.php`** | `CatalogProcurementController::vendorsView()` | Approved Hardware Suppliers & Repair Vendors directory with PO and repair counts. |
| **`app/Views/catalog/purchases.php`** | `CatalogProcurementController::purchasesView()` | Procurement & Purchase Orders ledger with linked asset counts and invoice attachment downloads. |
| **`app/Views/labels/studio.php`** | `LabelController::studio()` | Batch Label Print Studio for selecting assets and printing calibrated barcode/QR sticker sheets. |
| **`app/Views/labels/custom_builder.php`** | `LabelController::customBuilder()` | Visual Custom Label Designer for configuring sticker dimensions, visible fields, font sizes, and barcode/QR layout. |
| **`app/Views/scanner/index.php`** | `ScannerApiController::index()` | Mobile/handheld camera & USB barcode scanner interface connected to `ScannerApiController` JSON endpoints. |
| **`app/Views/import/index.php`** | `ImportController::index()` | Bulk Asset Import wizard with template download and validation feedback report. |
| **`app/Views/settings/*.php` (9 files)** | `SettingsController::*` | Modular administration views: `index.php` (General), `branding.php` (Logo/Colors), `currency.php` (Base Currency & FX Rates), `datetime.php` (Timezone & Format), `smtp.php` (Mail Server & Test Email), `sso.php` (Google/Microsoft OAuth), `templates.php` (Clearance & Allocation Declarations), `labels.php` (Default Label Geometry), `backup.php` (Backup & Restore Manager). |

---

### 4.8 Database Schema & Incremental Migrations (`database/`)

| File | Purpose & Responsibilities |
| :--- | :--- |
| **`database/schema.sql`** | Canonical baseline DDL defining all core tables (`roles`, `users`, `branches`, `departments`, `employees`, `asset_categories`, `category_spec_definitions`, `asset_spec_values`, `vendors`, `purchases`, `assets`, `asset_counters`, `asset_assignments`, `asset_transfers`, `maintenance_records`, `asset_disposals`, `warranties`, `inventory_sessions`, `inventory_verifications`, `attachments`, `allocation_forms`, `system_settings`, `audit_logs`, `schema_migrations`). |
| **`database/migrations/2026_01_01_000001_baseline_schema_extensions.sql`** | Baseline idempotent schema extensions ensuring compatibility on upgraded installations. |
| **`database/migrations/2026_11_15_000002_add_register_pagination_indexes.sql`** | Adds composite and lookup indexes on `assets` and `asset_assignments` to keep paginated register and report queries fast at scale. |
| **`database/migrations/2026_11_16_000003_add_employee_managers.sql`** | Adds `is_manager` flag and self-referencing `manager_id` foreign key to `employees` for reporting hierarchy tracking. |
| **`database/migrations/2026_11_17_000004_add_employee_work_mode.sql`** | Adds `work_mode` (`onsite`, `wfh`, `hybrid`) column to `employees` for remote/hybrid hardware distribution analytics. |
| **`database/migrations/2026_11_17_000005_add_asset_useful_life.sql`** | Adds nullable per-asset `useful_life_months` override column to `assets` for custom depreciation schedules. |

---

### 4.9 CLI Operations, Maintenance & Testing Scripts (`scripts/`)

| Script File | Execution Context & Purpose | Connected To |
| :--- | :--- | :--- |
| **`scripts/smoke_test.php`** | Automated 10-point CLI health-check suite verifying PDO connectivity, core tables, PSR-4 autoloading across all Controllers/Models/Services, Router route-table integrity, atomic tag generation, depreciation math, multi-currency base anchor, SVG barcode rendering, RBAC session helpers, and runtime directory writability. | `app/bootstrap.php`, `App\Router`, `App\Models\*`, `App\Services\*` |
| **`scripts/migrate.php`** | Idempotent database migration runner: executes unapplied `.sql` files from `database/migrations/` in chronological order and records them in `schema_migrations`. | `app/bootstrap.php`, `database/migrations/*.sql` |
| **`scripts/backup.php`** | Scheduled CLI backup script (suitable for cron) that invokes `BackupService` to create compressed database + file archives in `storage/backups/`. | `app/bootstrap.php`, `App\Services\BackupService` |
| **`scripts/send_digest.php`** | Scheduled CLI notification script (suitable for cron) that invokes `NotificationService` to email daily/weekly warranty expiration and overdue repair alerts to administrators. | `app/bootstrap.php`, `App\Services\NotificationService` |
| **`scripts/create_admin.php`** | Interactive/CLI bootstrap tool for provisioning the initial `Super Admin` portal user account. | `app/bootstrap.php`, `users` table |
| **`scripts/create_settings_table.php`** | Utility script ensuring `system_settings` exists and is seeded with default configuration keys. | `app/bootstrap.php`, `system_settings` table |
| **`scripts/seed_demo_data.php`** | Populates realistic sample branches, departments, employees, vendors, and IT assets for staging or evaluation environments. | `app/bootstrap.php`, `App\Services\AssetService` |
| **`scripts/clear_db_except_users.php`** | Administrative reset utility that truncates operational asset/assignment/audit tables while preserving `users`, `roles`, and `system_settings`. | `app/bootstrap.php` |

---

### 4.10 Operational Guides (`docs/`) & Protected Storage (`storage/`)

| Path | Purpose & Responsibilities |
| :--- | :--- |
| **`docs/ADMIN_GUIDE.md`** | System administration manual covering RBAC roles, SSO setup, SMTP configuration, currency rates, and custom fields. |
| **`docs/DEPLOYMENT_GUIDE.md`** | Production server setup guide for AlmaLinux / RHEL (Nginx/Apache, PHP-FPM 8.1+, MariaDB, file permissions, cron jobs). |
| **`docs/FEATURE_MATRIX.md`** | Functional capability matrix mapped by user role (`Super Admin`, `IT Administrator`, `Auditor / Viewer`). |
| **`docs/USER_GUIDE.md`** | End-user operational handbook for asset registration, checkouts, transfers, maintenance tickets, and offboarding clearance. |
| **`storage/.htaccess`** | Denies all direct HTTP access (`Require all denied`) to private attachments, logs, and backup archives. |
| **`storage/backups/`** | Stores generated `.tar.gz` / `.sql` backup archives created via Settings UI or `scripts/backup.php`. |
| **`storage/logs/`** | Stores application runtime and error logs. |
| **`storage/uploads/`** | Stores private uploaded invoices, receipts, and asset documentation served only through authenticated download checks. |

---

## 5. Key Cross-Cutting Workflows

1. **Atomic Asset Tagging (`AssetController::store` → `AssetService::nextAssetTag`):**  
   Acquires a `SELECT ... FOR UPDATE` lock on `asset_counters` keyed by `(branch_id, category_id)`, increments `last_number`, and formats `NSG-{BRANCH_CODE}-{CAT_CODE}{5_DIGIT_SEQ}` inside an ACID transaction so concurrent registrations never collide.
2. **Deadlock-Safe Multi-Asset Checkout (`AssignmentController::assign` → `AssignmentModel::assignAssets`):**  
   Sorts selected `asset_ids` ascending before locking each `assets` row with `FOR UPDATE`, preventing lock-order deadlocks when two administrators check out overlapping hardware simultaneously.
3. **Offboarding Triage (`AssignmentController::clearanceBatchReturn` → `AssignmentModel::processClearanceBatchReturn`):**  
   Iterates through every open assignment for an offboarding employee inside a single transaction; devices returned in `good` or `fair` condition return immediately to the `available` stock pool, whereas any device marked `damaged` is automatically routed to `maintenance` status with its fault note preserved.
4. **Tamper-Evident Digital Allocation Handover (`AllocationController::submitPublicSign` → `AllocationModel::recordSignature`):**  
   Generates a cryptographic SHA-256 signature digest (`token | signed_by_name | UTC_timestamp | client_IP`) upon employee submission and embeds the verification hash into the downloadable signed PDF.