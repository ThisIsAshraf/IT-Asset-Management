# NSG IT Asset Management System — Administrator & Operations Guide

This guide covers system administration, role-based security, financial & multi-currency configuration, legacy data migration, automated IT equipment handover & e-signature workflows, schema customization, and database maintenance utilities for the **NSG IT Asset Management System**.

---

## 1. Role-Based Access Control (RBAC)

The system enforces multi-tier role authorization across all web routes, API endpoints, and administrative operations:

| Role                 | Access Scope                                                                                                                                                                                                                                                                                                                                              |
| :------------------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Super Admin**      | Unrestricted access across all branches: user account creation, password resets, role/status toggles, global system branding, base currency & exchange rates, outgoing SMTP mail configuration, allocation form design & legal templates, branch/department setup, custom category schema fields, and asset decommissioning.                              |
| **IT Administrator** | Multi-branch operational management: asset registration & inline editing, bulk Excel/CSV imports, custody assignments, IT Equipment Allocation Form generation & e-signature dispatch, branch transfers, procurement/PO creation, vendor directory, warranty tracking, maintenance tickets, inventory audit sessions, and employee offboarding clearance. |

---

## 2. User & Access Administration

Access this module via **Users** (`/?page=users`) — _Restricted to Super Admin_.

### Creating an Administrator Account

1. Navigate to `/?page=users`.
2. Under **Create User Account**, provide:
   - **Full Name** and **Email Address**.
   - **Password** (minimum 6 characters; stored using `BCRYPT` hashing).
   - **Role Permission** (`Super Admin` or `IT Administrator`).
3. Click **Create Account**. All account creation events are logged in the audit trail.

### Toggling Access & Emergency Deactivation

- In the user roster table, click **Disable** next to any active operator to immediately revoke login access.
- Disabled accounts are blocked during authentication.
- Operators cannot deactivate their own active session account.

### Administrative Password Reset

- Click **Password** on any operator row, enter a replacement password in the modal, and save.

---

## 3. System Settings, Base Currency & SMTP Configuration

Access this module via **Settings** (`/?page=settings`) — _Restricted to Super Admin_.

### White-Label Branding & Login Screen

- **Application Title & Logo:** Customize the system name and upload a corporate logo (`PNG`, `JPG`, `JPEG`, `SVG`, or `WebP`) used across the sidebar, login portal, and generated PDF handover forms.
- **Sidebar Theme:** Configure custom hex color codes for Sidebar Background, Text & Icon Color, and Active Link Highlight.
- **Login Screen Copy:** Manage the login page headline, subtitle description, and security footer notice.

### Base Currency & Multi-Currency Exchange Rates

- **Base Currency Selector:** Choose any configured ISO currency (e.g., `USD`, `BDT`, `INR`, `EUR`, `AED`) as the primary accounting anchor (`1 {BASE} = 1.00`).
- **Dynamic Exchange Rate Table:** Add or remove foreign currencies and define their conversion rate relative to **1 unit of Base Currency**.
- **Automatic Registration Conversion & Detail Display:**
  - When registering an asset (`/?page=asset-create`), selecting a non-base currency displays a live converted preview in the Base Currency and offers an optional checkbox to automatically convert and store the unit cost in the Base Currency upon registration (recording the original currency and exchange rate in the asset notes).
  - On asset detail views (`/?page=asset&id=X`), costs stored in any configured currency display approximate conversions automatically.

### Outgoing SMTP Mail Configuration

- Configure **SMTP Host**, **Port** (`587` for TLS, `465` for SSL, or `25` for unencrypted), **Username**, **Password / App Password** (leaving the field blank preserves the existing saved password), **From Email Address**, and **From Display Name**.
- Use the **Send Live Test Email** panel on the right to verify PHPMailer connectivity before dispatching employee signature requests.

---

## 4. IT Equipment Allocation Forms & E-Signature Workflow

Access this module via **Allocation Forms** (`/?page=allocation-forms`) or via the **Handover Form** shortcut on any active assignment row (`/?page=assignments`).

### Automatic Single-Item vs. Multi-Item PDF Generation

1. Select an active employee from the dropdown and click **Load Devices**.
2. The system inspects all active (`returned_at IS NULL`) assets assigned to that employee and automatically selects the appropriate layout:
   - **Single-Item Allocation Form (`1` device):** Renders the single-asset handover form with visual checkboxes (`☑` / `☐`) for Equipment Category, Brand, RAM, Storage, Connectivity (`LAN`, `Wi-Fi`, `USB Ports`), and Accessories (`Power Adapter/Cable`, `Bags`, `Other`), pre-filled from the asset record and its custom hardware specifications.
   - **Multi-Item Allocation Form (`2+` devices):** Renders the bundled handover form containing the multi-row Asset Inventory List table (`Equipment Category`, `Brand & Model`, `Serial Number`, `Equipment ID`) alongside Primary Device Details (`Wi-Fi MAC`, `LAN MAC`, `Operating System`, `RAM / Storage`).
3. Review or adjust any fields—including **Accessories Included**, **Defect Issues (if any)**, and **Assigned By (IT Issuer)**—before generating.

### PDF Download, Email Dispatch & Employee Digital Signature Portal

- **Generate & Download PDF:** Streams a single-page A4 PDF rendered via Dompdf (`IT_Equipment_Allocation_Form_{Employee}.pdf`).
- **Generate & Email for E-Signature:** Emails the generated PDF as an attachment to the employee's directory email address along with a tokenized, public signing link (`/?page=sign-allocation&token=...`).
- **Employee Electronic Signature:** Employees open the link (no admin login required), review their assigned devices and declaration terms, type their full legal name, and submit. The system records a `SHA-256` verification hash, UTC timestamp, and client IP address, embedding the electronic signature block directly onto the downloadable PDF (`-Signed.pdf`).

### Admin Template & Visual Customization (`/?page=settings#allocationTemplateSection`)

Super Admins can customize every aspect of the handover form from **Site Settings**:

- **PDF Title & Section Heading Color** (default `#365F91`) and **Table Label Cell Background Color** (default `#E7E6E6`).
- **PDF Logo Dimensions:** Configure exact logo height (`px`) and max width (`px`) for the document header.
- **Default "Assigned By" Signatory:** Pre-fill a default IT signatory name or leave blank for physical wet-ink signatures.
- **Declaration Legal Text & Optional Footer Note:** Edit the binding equipment custody declaration and footer text.
- **Email Subject & Body Templates:** Customize the outgoing email copy using dynamic placeholders: `{{employee_name}}`, `{{asset_summary}}`, `{{sign_url}}`, `{{date}}`, and `{{company_name}}`.

---

## 5. Legacy Tag Tracking & Bulk Spreadsheet Migration

### Previous Asset Tag (`previous_asset_tag`)

- An optional **Previous Asset Tag** field is available during manual asset registration (`/?page=asset-create`), inside the **Edit Asset** modal on asset detail pages, and in the Asset Register search bar (`/?page=assets`) so legacy Google Sheet or prior tracking IDs remain searchable alongside permanent `NSG-{BRANCH}-{CAT}{SEQ}` tags.

### Bulk Excel & CSV Import (`/?page=import`)

1. Download the 12-column CSV template (`/?page=import-template`).
2. Populate rows following the expected column order:
   1. `Asset Name` _(Required)_
   2. `Branch Code` _(e.g., `DHK`, `NYC`, `MNL`)_
   3. `Category Code` _(Numeric code `0–9`)_
   4. `Manufacturer` _(Optional)_
   5. `Model` _(Optional)_
   6. `Serial Number` _(Optional; duplicate serials are skipped automatically)_
   7. `Unit Cost` _(Optional numeric value)_
   8. `Currency` _(Optional; defaults to configured Base Currency)_
   9. `Condition` _(`new`, `good`, `fair`, `damaged`)_
   10. `Employee Code` _(Optional; auto-assigns the asset to active staff on import)_
   11. `Notes` _(Optional)_
   12. `Previous Asset Tag` _(Optional legacy spreadsheet ID)_
3. Upload the `.xlsx`, `.xls`, or `.csv` file to ingest records atomically and review the per-row import summary log.

---

## 6. Dynamic Category Specifications Engine

Define custom hardware specification schemas per category without modifying database tables:

1. Navigate to **Categories & Specs** (`/?page=categories`).
2. Select a category and open **Custom Fields** (`/?page=category-fields`).
3. Add custom parameters:
   - **Field Label:** e.g., `RAM Capacity`, `Storage SSD`, `CPU Model`, `Operating System`, `MAC Address (Wi-Fi)`, `Display Size`.
   - **Field Type:** `Text`, `Number`, or `Select Dropdown`.
   - **Options:** Comma-separated values for dropdown fields (e.g., `8GB, 16GB, 24GB, 32GB, 64GB`).
4. Custom fields render dynamically on the **Register Asset** form and automatically populate technical specification sections on **IT Equipment Allocation Forms**.

---

## 7. Depreciation, Asset Valuation & Decommissioning

### Straight-Line Depreciation

- **Formula:** $\text{Monthly Depreciation} = \frac{\text{Initial Unit Cost}}{\text{Useful Life Months}}$
- **Default Lifespans:** Configured in `app/Services/DepreciationService.php` by category code (e.g., Laptops: 36 months, Desktops: 48 months, Network Equipment: 60 months).
- **Book Value:** Calculated dynamically on each asset detail page (`/?page=asset&id=X`) from the linked PO purchase date or asset registration date.

### Asset Decommissioning & Salvage Recovery

1. On an active asset's detail page, click **Decommission / Dispose**.
2. Choose the disposal method: `Scrapped`, `E-Waste Recycled`, `Sold / Salvaged`, `Donated`, or `Lost / Stolen`.
3. Record any salvage/sale recovery value, currency, and formal business justification.
4. Confirming releases active employee custody assignments, updates status to `retired` (or `missing`), and logs an immutable disposal record.

---

## 8. Employee Clearance & Offboarding Workflow

When an employee separates from the company:

1. Navigate to **Employees** (`/?page=employees`) and open the employee's profile or **Clearance** link (`/?page=clearance&id=X`).
2. Review all outstanding devices currently assigned to the employee.
3. Enter clearance handover notes and click **Process Complete Equipment Handover**.
   - All held devices are returned to `available` inventory with timestamps and receiving admin IDs.
   - The employee's profile status updates to `inactive`.
   - Click **Print Official Clearance Certificate** (`/?page=clearance-print&id=X`) to generate the sign-off document.

---

## 9. Audit Logs & Forensic Tracking

Every write operation (`create`, `update`, `assign`, `return`, `transfer`, `dispose_asset`, `send_allocation_form`, `sign_allocation_form`, `bulk_import_row`, `update_settings`) writes an immutable audit event:

- View global system activity under **Audit Trail** (`/?page=audit-logs`).
- Filter records by **Actor**, **Action Type**, **Target Entity** (`asset`, `employee`, `purchase`, `system`, `import`), or free-text search (IP address, asset tag, or JSON payload).
- Individual asset detail views also display a unit-specific **Audit Trail Log**.

---

## 10. Database Seeding & Maintenance Utilities

Run these CLI scripts from the project root directory (`C:\xampp\htdocs\nsg_asset` or `/var/www/nsg_asset`):

### Populate Full Demo Dataset

Wipes all tables and seeds roles, branches (`DHK`, `NYC`, `MNL`), departments, admin users, employees, categories, custom spec schemas, vendors, purchase orders, assets (with legacy tags), synced tag counters, sample allocation forms (Single-Item Signed & Multi-Item Draft), warranties, and maintenance tickets:

```bash
php scripts/seed_demo_data.php
```
