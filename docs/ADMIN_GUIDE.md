# NSG IT Asset Management System — Administrator & Operations Guide

This guide covers system administration, role-based security, global prefix & branding rules, multi-currency financial configuration, SMTP & global email signatures, procurement & approval workflows, automated IT equipment handover & e-signature workflows, schema customization, REST API keys, and database maintenance utilities for the **NSG IT Asset Management System**.

---

## 1. Role-Based Access Control (RBAC)

The system enforces multi-tier role authorization across all web routes, REST API endpoints, and administrative operations:

| Role                 | Access Scope                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| :------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Super Admin**      | Unrestricted access across all branches: user account creation, password resets, role/status toggles, global system branding & organization ID/document prefix, base currency & reporting currency exchange rates, outgoing SMTP mail & global corporate email signature, A4 print/PDF template customization (7 forms), branch/department setup, custom category schema fields, REST API key management, backup/restore archives, and asset decommissioning.                         |
| **IT Administrator** | Multi-branch operational management: Vendor Quote Comparisons & 1-click conversion, Vendor Work Orders & PO conversion, Accounts Requisitions & Expense Claims, asset registration & inline editing, bulk Excel/CSV imports, custody assignments, IT Equipment Allocation Form generation & e-signature dispatch, inter-branch gate-pass transfers, vendor directory & merging, warranty tracking, maintenance tickets, inventory audit sessions, and employee offboarding clearance. |

---

## 2. User & Access Administration

Access this module via **User Accounts** (`/?page=users`) — _Restricted to Super Admin_.

### Creating an Administrator Account

1. Navigate to `/?page=users`.
2. Under **Create User Account**, provide:
   - **Full Name** and **Email Address**.
   - **Password** (minimum 6 characters; stored using `BCRYPT` hashing) or configure SSO-only login mode.
   - **Role Permission** (`Super Admin` or `IT Administrator`).
3. Click **Create Account**. All account creation events are logged in the audit trail.

### Toggling Access & Emergency Deactivation

- In the user roster table, click **Disable** next to any active operator to immediately revoke login access.
- Disabled accounts are blocked during both local password and Google/Microsoft SSO authentication.
- Operators cannot deactivate their own active session account.

### Administrative Password Reset

- Click **Password** on any operator row, enter a replacement password in the modal, and save.

---

## 3. System Settings, Global Prefix, Currency & SMTP Signature

Access this module via **Settings** (`/?page=settings`) — _Restricted to Super Admin_.

### Branding, Theme & Global Organization Prefix (`?page=settings&tab=branding`)

- **Application Title & Logo:** Customize the system name and upload a corporate logo (`PNG`, `JPG`, `JPEG`, `SVG`, or `WebP`) with configurable max height/width used across the sidebar, login portal, and generated A4 PDF forms.
- **Global Organization ID & Document Prefix:** Configure a single alphanumeric prefix (default `NSG`, up to 12 characters) that dynamically governs numbering across every module:
  - **Assets:** `{PREFIX}-{BRANCH}-{CAT}{SEQ}` (e.g., `NSG-DHK-100001`)
  - **Employees:** `{PREFIX}-{BRANCH}-{DEPT}-{NNN}` (e.g., `NSG-HQ-GEN-001`)
  - **Quote Comparisons:** `{PREFIX}-RFQ-{YYYY}-0001`
  - **Vendor Work Orders:** `{PREFIX}-WO-{YYYY}-0001`
  - **Purchase Orders:** `{PREFIX}-PO-{YYYY}-0001`
  - **Accounts Requisitions:** `{PREFIX}-REQ-{YYYY}-0001`
  - **Expense Claims:** `{PREFIX}-EXP-{YYYY}-0001`
- **Sidebar Theme & Login Copy:** Configure custom hex color codes for Sidebar Background, Text & Icon Color, Active Link Highlight, and login screen headlines/footers.

### Base Currency, Reporting Currency & Multi-Currency Exchange Rates (`?page=settings&tab=currency`)

- **System Base Currency:** Choose any configured ISO currency (e.g., `USD`, `BDT`, `INR`, `EUR`, `AED`) as the primary accounting anchor (`1 {BASE} = 1.00`).
- **Forms HQ Reporting Currency:** Optionally override the target reporting currency used on Quote Comparisons, Requisitions, and Expense Claims.
- **Branch-Level Currencies:** Each branch (`/?page=branches`) stores its own local `currency_code` (e.g., `DHK` → `BDT`, `NYC` → `USD`, `MNL` → `PHP`), automatically setting local currency and exchange rates when creating procurement forms or registering assets.
- **Dynamic Exchange Rate Table:** Add or remove foreign currencies and define their conversion rate relative to **1 unit of Base Currency**.

### Outgoing SMTP Mail & Global Corporate Email Signature (`?page=settings&tab=smtp`)

- **SMTP Server Settings:** Configure **SMTP Host**, **Port** (`587` for TLS, `465` for SSL, or `25` for unencrypted), **Username**, **Password / App Password** (leaving blank preserves the saved password), **From Email Address**, and **From Display Name**.
- **Global Outgoing Email Signature:** Enable and customize the corporate signature block (Closing Line, Sender Full Name, Job Title, Colored Company Header, Signature Email, Direct Line, and Footer Note) with a live preview. Once enabled, it is automatically appended to all outgoing emails (Allocation Forms, Boss Quote Approvals, Vendor Work Orders, Requisitions/Expenses, and SMTP test emails).
- **Send Live Test Email:** Deliver a live test message via PHPMailer to verify SMTP authentication and signature rendering.

### Forms & Certificates Styling (`?page=settings&tab=templates`)

Customize logos, accent colors, headers, declarations, terms, and signature labels across all 7 printable A4 documents:

1. **Asset Reports PDF** (`reports_pdf`)
2. **IT Equipment Allocation Form** (`allocation`)
3. **Offboarding Clearance Certificate** (`clearance`)
4. **Asset Transfer Gate Pass** (`gatepass`)
5. **Vendor Work Order** (`workorder`)
6. **Requisition & Expense Forms** (`req_exp`)
7. **Vendor Quote Comparison Sheet** (`quote_prop`)

---

## 4. Procurement, Quote Comparisons & Accounts Workflows

### Vendor Quote Comparisons & Boss Approval Portal (`/?page=quote-proposals`)

1. Click **New Quote Comparison Matrix**, enter the proposal title, branch, department, and add competing vendor options grouped by registered device category.
   - **Laptop** rows provide structured columns for **CPU**, **RAM**, **Storage**, **Display**, and **LAN Port**, plus optional custom spec columns.
   - Non-laptop categories provide a consolidated **Specifications** field.
2. Click **Email Boss for Approval** (or **Copy Link**) to send the token-secured public review URL (`/?page=approve-quotes&token=...`) to management.
3. Once the approver selects winning models and submits their name, the approval link automatically **locks** against tampering and logs the event (actor, IP, timestamp, selected items) in the **Approval Activity Log**. Super Admins/IT Admins can click **Re-open & New Link** to invalidate the old URL and issue a fresh token if revisions are required.
4. Use **1-Click Procurement Automation** (`Convert Approved Items`) to group approved items by winning vendor into separate **Vendor Work Orders** and generate an **Accounts Requisition** and/or **Expense Claim Form**.

### Vendor Work Orders (`/?page=work-orders`) & Purchase Orders (`/?page=purchases`)

- Create **Priced**, **Unpriced (Pending Quote)**, or **Service/Installation** Work Orders (`{PREFIX}-WO-{YYYY}-0001`) using built-in Terms & Conditions presets, automatic number-to-words conversion (Crore/Lakh or Million/Billion), A4 PDF export, direct vendor email dispatch with CC/BCC, and 1-click conversion into **Purchase Orders** (`{PREFIX}-PO-{YYYY}-0001`).

### Accounts Requisitions & Expense Claims (`/?page=requisitions-expenses`)

- Create multi-currency **Requisition Forms** (`{PREFIX}-REQ-{YYYY}-0001`) and **Expense Reimbursement Claims** (`{PREFIX}-EXP-{YYYY}-0001`) with automatic branch currency conversion, receipt/invoice attachments, status tracking (`Draft`, `Submitted`, `Approved`, `Paid`/`Reimbursed`, `Rejected`), A4 PDF downloads, and direct email dispatch to Accounts.

---

## 5. IT Equipment Allocation Forms & E-Signature Workflow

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

---

## 6. Legacy Tag Tracking & Bulk Spreadsheet Migration

### Previous Asset Tag (`previous_asset_tag`)

- An optional **Previous Asset Tag** field is available during manual asset registration (`/?page=asset-create`), inside the **Edit Asset** modal on asset detail pages, and in the Asset Register search bar (`/?page=assets`) so legacy Google Sheet or prior tracking IDs remain searchable alongside permanent `{PREFIX}-{BRANCH}-{CAT}{SEQ}` tags.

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

## 7. Dynamic Category Specifications Engine

Define custom hardware specification schemas per category without modifying database tables:

1. Navigate to **Categories & Specs** (`/?page=categories`).
2. Select a category and open **Custom Fields** (`/?page=category-fields`).
3. Add custom parameters:
   - **Field Label:** e.g., `RAM Capacity`, `Storage SSD`, `CPU Model`, `Operating System`, `MAC Address (Wi-Fi)`, `Display Size`.
   - **Field Type:** `Text`, `Number`, or `Select Dropdown`.
   - **Options:** Comma-separated values for dropdown fields (e.g., `8GB, 16GB, 24GB, 32GB, 64GB`).
4. Custom fields render dynamically on the **Register Asset** form and automatically populate technical specification sections on **IT Equipment Allocation Forms**.

---

## 8. Depreciation, Asset Valuation & Decommissioning

### Straight-Line Depreciation

- **Formula:** $\text{Monthly Depreciation} = \frac{\text{Initial Unit Cost}}{\text{Useful Life Months}}$
- **Default Lifespans:** Configured in `app/Services/DepreciationService.php` and editable per category under **Categories & Specs** (e.g., Laptops: 36 months, Desktops: 48 months, Network Equipment: 60 months), with optional per-asset overrides (`useful_life_months`).
- **Book Value:** Calculated dynamically on each asset detail page (`/?page=asset&id=X`) and aggregated on the Executive Dashboard (`/?page=dashboard`).

### Asset Decommissioning & Salvage Recovery

1. On an active asset's detail page, click **Decommission / Dispose**.
2. Choose the disposal method: `Scrapped`, `E-Waste Recycled`, `Sold / Salvaged`, `Donated`, or `Lost / Stolen`.
3. Record any salvage/sale recovery value, currency, and formal business justification.
4. Confirming releases active employee custody assignments, updates status to `retired` (or `missing`), and logs an immutable disposal record.

---

## 9. Employee Clearance & Offboarding Workflow

When an employee separates from the company:

1. Navigate to **IT Clearance** (`/?page=clearance`) or open the employee's profile (`/?page=employees`) and click **Clearance**.
2. Review all outstanding devices currently assigned to the employee and select each item's return condition (`Good`, `Fair`, or `Damaged`).
3. Enter clearance handover notes and click **Process Complete Equipment Handover**:
   - Healthy devices (`Good`/`Fair`) return immediately to `available` inventory; `Damaged` devices are automatically routed to `maintenance` status.
   - Optionally deactivate the employee's directory profile (`inactive`).
   - Click **Print Official Clearance Certificate** (`/?page=clearance-print&id=X`) to generate the sign-off document.

---

## 10. REST API Keys, Audit Logs & Database Maintenance Utilities

### REST API Keys & Telemetry (`?page=settings&tab=api`)

- Generate scoped Bearer tokens (`nsg_live_...`) mapped to RBAC roles (`assets:read`, `assets:write`, `assignments:read`, `assignments:write`, `employees:read`, `employees:write`, `procurement:read`, `reports:read`) with configurable per-minute rate limits, optional IP allowlists, expiration dates, and live request telemetry logs.

### Audit Logs & Forensic Tracking (`/?page=audit-logs`)

- Every write operation (`create`, `update`, `assign`, `return`, `transfer`, `dispose_asset`, `save_quote_proposal`, `public_approve_quote_proposal`, `convert_quote_proposal`, `send_allocation_form`, `sign_allocation_form`, `bulk_import_row`, `update_settings`) writes an immutable audit event filterable by **Actor**, **Action Type**, **Target Entity**, or free-text search.

### CLI Database Seeding, Migration & Reset Utilities

Run these CLI scripts from the project root directory (`C:\xampp\htdocs\nsg_asset` or `/var/www/nsg_asset`):

- **Apply Incremental Database Migrations:**
  ```bash
  php scripts/migrate.php
  ```
- **Run Automated Health & Smoke Tests:**
  ```bash
  php scripts/smoke_test.php
  ```
- **Populate Full Multi-Branch Demo Dataset:** Wipes operational tables and seeds roles, branches (`DHK`/`BDT`, `NYC`/`USD`, `MNL`/`PHP`), departments, admin users, employees, categories, custom spec schemas, vendors, Quote Comparisons, Work Orders, Purchase Orders, Requisitions, Expense Claims, Allocation Forms, assets, warranties, and maintenance tickets aligned with the configured Global Prefix:
  ```bash
  php scripts/seed_demo_data.php
  ```
- **Clear Operational Data for Clean Production Launch (Preserves Users, Branding, Global Prefix, SMTP & Email Signature):**
  ```bash
  php scripts/clear_db_except_users.php
  ```
