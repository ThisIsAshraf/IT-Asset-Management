# NSG IT Asset Management System — User & Field Operator Guide

Welcome to the **NSG IT Asset Management System**. This guide provides day-to-day operational instructions for IT Technicians, Support Specialists, Procurement Coordinators, and Inventory Field Operators.

---

## 1. Authentication & System Access

1. Open your web browser and navigate to the application URL (e.g., `http://localhost/nsg_asset/public/`).
2. Log in with your corporate email address and assigned password, or click **Sign in with Google** / **Sign in with Microsoft** if Single Sign-On is enabled for your account.
3. Upon authentication, you will be redirected to the **System Dashboard**.

---

## 2. Dashboard & Alert Monitoring

The Dashboard (`/?page=dashboard`) provides immediate visibility into your global and branch fleet and critical items needing attention:

- **Top Metric Cards:** Instant counts of Total Assets, Available, Assigned, Maintenance, Retired, and Missing devices, plus **Net Depreciated Fleet Value** converted into the system Base Currency.
- **System Alerts & Action Items:** Displays urgent operational notices with direct **Review** links for:
  - Devices with warranties expiring within 30 days.
  - Overdue maintenance tickets or unassigned damaged assets.
  - Overdue floor audit checks (assets not verified on the floor in >90 days).
  - Offboarded employees holding unreturned hardware.

---

## 3. Procurement Workflows: Quote Comparisons, Work Orders & Accounts Forms

All procurement documents follow your organization's global prefix configured in **Site Settings → Branding & Theme** (default `NSG`).

### 3.1 Vendor Quote Comparisons & Boss Approval Portal (`/?page=quote-proposals`)

1. Navigate to **Quote Comparisons** (`/?page=quote-proposals`) to view the searchable, paginated directory of proposals across all branches.
2. Click **New Quote Comparison Matrix** to create a side-by-side comparison:
   - Enter the **Proposal Title**, **Office / Branch** (which automatically sets the local currency and exchange rate), **Requested By**, and **Department**.
   - Add competing vendor options grouped by registered **Device Category**:
     - **Laptop** rows display structured hardware fields for **CPU**, **RAM**, **Storage**, **Display**, and **LAN Port**, plus optional custom spec columns via **Add Spec Column**.
     - Other categories (Monitor, Headphone, UPS, etc.) provide a consolidated **Specifications** field.
3. Click **View** on any proposal in the directory to open its comparison matrix, then click **Email Boss for Approval** (or **Copy Link**) to send the secure approval URL to management.
   - Management opens the public approval portal (no login required), reviews unit and total prices in both local and HQ currencies, selects winning options, enters their name, and clicks **Approve Selected Items**.
   - Once submitted, the approval link automatically **locks** and logs the decision in the **Approval & Link Activity Log**. If changes are needed later, click **Re-open & New Link** to invalidate the old URL and issue a fresh token.
4. Once approved, use **1-Click Procurement Automation** (`Convert Approved Items`) at the bottom of the matrix to automatically generate separate **Vendor Work Orders** (grouped by winning vendor) and **Accounts Requisition / Expense Claim** forms.

### 3.2 Vendor Work Orders (`/?page=work-orders`) & Purchase Orders (`/?page=purchases`)

- **Vendor Work Orders (`{PREFIX}-WO-{YYYY}-0001`):** Create **Priced**, **Unpriced (Pending Quote)**, or **Service/Installation** Work Orders with auto-filled vendor contacts, built-in Terms & Conditions presets, live number-to-words conversion, A4 Print/PDF export, direct vendor email dispatch (with CC/BCC and attachments), and 1-click **Convert to PO**.
- **Procurement & POs (`{PREFIX}-PO-{YYYY}-0001`):** Log formal Purchase Orders, filter by branch, attach vendor invoices (PDF/Photo), and link registered assets to track procurement spend.

### 3.3 Accounts Requisitions & Expense Claims (`/?page=requisitions-expenses`)

- **Requisition Forms (`{PREFIX}-REQ-{YYYY}-0001`):** Submit itemized hardware/software purchase requests with automatic branch-to-HQ currency conversion, A4 PDF generation, and direct email dispatch to Accounts.
- **Expense Reimbursement Claims (`{PREFIX}-EXP-{YYYY}-0001`):** Log out-of-pocket IT supply, courier, or transportation expenses, attach receipts/invoices, track approval/reimbursement status, and export A4 PDFs.

---

## 4. Registering & Editing Assets

### Registering a New Asset

1. From the sidebar navigation, click **Register Asset** (`/?page=asset-create`).
2. Fill in the core asset details:
   - **Asset Name:** Clear descriptive title (e.g., `Lenovo IdeaPad Slim 3 15IRH8`).
   - **Office / Branch:** Select the physical office where the hardware resides (e.g., Dhaka, New York, or Manila).
   - **Category:** Choose category (`Laptop`, `Monitor`, `Headphone`, `Keyboard&Mouse`, `Phone`, `Camera`, `Printer`, `TV`, `Networks`, etc.).
   - **Manufacturer & Model:** Enter brand and model identifier.
   - **Serial Number:** Enter the OEM chassis serial/service tag.
   - **Previous Asset Tag _(Optional)_:** Enter any legacy tracking ID from prior spreadsheets so it remains searchable alongside the new tag.
   - **Unit Cost & Currency:** Enter the purchase cost and choose any configured currency. When selecting a foreign currency, a live conversion preview displays the equivalent in the system **Base Currency**, with an optional checkbox to **automatically convert and store the cost in Base Currency** upon registration.
   - **Initial Condition:** Set current condition (`New`, `Good`, `Fair`, `Damaged`).
   - **Linked Purchase Order _(Optional)_:** Link an existing PO or leave as _None / Standalone Procurement_.
3. Fill in dynamic **Category-Specific Specifications** (`RAM`, `Storage`, `Processor`, `Operating System`, `Display`, `MAC Address`, etc.) that appear automatically for the chosen category.
4. Click **Register Asset & Generate Unique Tag**. The system generates a permanent, collision-free asset tag (e.g., `NSG-DHK-100001`).

### Searching & Editing Existing Assets

- Use **All Assets** (`/?page=assets`) to search by permanent Asset Tag, **Previous Asset Tag**, device name, serial number, or assigned employee.
- On any asset detail page (`/?page=asset&id=X`), click **Edit Asset** to update metadata, legacy tags, cost/currency, custom useful life months, or condition.

---

## 5. Hardware Custody: Assignments, Allocation Forms & Returns

### Assigning an Asset to an Employee

1. Navigate to **Custody / Assignments** (`/?page=assignments`).
2. In the **Assign Asset to Employee** panel:
   - Select one or more available assets from the list.
   - Select the recipient active employee.
3. Click **Assign Device(s)**. The device status changes from `available` to `assigned`.

### Generating & Sending IT Equipment Allocation Forms (Handover & E-Signature)

1. Navigate to **Allocation Forms** (`/?page=allocation-forms`) in the sidebar—or click **Handover Form** next to any active assignment row under **Custody / Assignments**.
2. Select the employee and click **Load Devices**.
   - **1 Assigned Device:** Automatically loads the **Single-Item Allocation Form** with pre-filled checkboxes for Equipment Category, Brand, RAM, Storage, Connectivity, and Accessories.
   - **2+ Assigned Devices:** Automatically loads the **Multi-Item Allocation Form** with the bundled Asset Inventory table and Primary Device Details.
3. Review or update **Accessories Included**, **Defect Issues (if any)**, and **Assigned By (IT Issuer)**.
4. Choose your action:
   - **Generate & Download PDF:** Downloads the single-page A4 handover PDF immediately.
   - **Generate & Email for E-Signature:** Emails the PDF attachment (with your organization's global email signature) and a secure 1-click electronic signature link to the employee's email address on file. Once signed by the employee, the signed PDF copy with its cryptographic verification hash can be downloaded from the **Recent Allocation Forms** panel.

### Returning an Asset to Stock & Offboarding Clearance

- **Single Return:** Go to **Custody / Assignments** (`/?page=assignments`), locate the active record, select the return condition (`Good`, `Fair`, or `Damaged`), and click **Return**.
- **Employee Offboarding Clearance:** Navigate to **IT Clearance** (`/?page=clearance`), select the departing employee, choose the return condition for each held device (`Damaged` items automatically route to `maintenance`), process the batch return, and print the official **Clearance Certificate**.

---

## 6. Inter-Branch Transfers & Gate Pass Slips

When equipment is physically moved between offices or reassigned across locations:

1. Open the specific asset profile (`/?page=asset&id=X`).
2. Click **Transfer Asset** in the header.
3. Choose the **Destination Branch** (e.g., transferring from `DHK` to `NYC`), optionally assign a custodian at the destination branch, enter a **Transfer Reason / Authorization**, and click **Confirm Transfer**.
4. Open **Branch Transfers** (`/?page=transfers`) to view the movement history and click **Gate Pass** to print the A4 **Asset Movement & Gate Pass Slip** with QR verification code and security sign-off blocks.

---

## 7. Barcode Printing & Mobile Camera Scanning

### Generating & Printing Labels

1. On any asset detail page, click **Print Asset Label** (`/?page=label&id=X`), or use **Custom Label Studio** (`/?page=label-studio`) to batch-print calibrated barcode/QR sticker sheets.
2. The system renders **Code 128B SVG barcodes** and **QR codes** with the human-readable tag, asset name, and branch code.

### Scanning with Camera or Physical Scanner

1. Click **Scan Barcode** in the sidebar (`/?page=scanner`).
2. **Camera Scanning:** Grant camera permission on your phone, tablet, or webcam and point the camera at any NSG barcode/QR tag to jump directly to that asset profile.
3. **Hardware USB/Bluetooth Scanner:** Click into the lookup input box, scan the tag, and press Enter.

---

## 8. Maintenance & Repair Tickets

### Opening a Ticket

1. When hardware fails, navigate to **Maintenance & Repairs** (`/?page=maintenance`).
2. Select the asset, enter the issue summary, estimated repair cost/currency, and assign a repair vendor (or select _In-House_).
3. Click **Dispatch to Maintenance**. The device status switches to `maintenance`.

### Resolving & Returning to Stock

1. Under **Maintenance & Repairs**, locate the open ticket and click **Resolve**.
2. Choose the outcome:
   - **Repaired & Functional:** Select post-service condition (`Good` or `Fair`), input actual invoice cost, optionally attach the vendor repair invoice, and complete. The device returns to `available` inventory (or its assigned custodian).
   - **Irreparable:** Marks the asset as `retired` / `damaged` and routes it to decommissioned disposal records.

---

## 9. Physical Floor Audits & Inventory Verification

1. Go to **Audit Sessions** (`/?page=inventory`).
2. Create or open an active audit session for your branch.
3. Scan each device in the room using the barcode scanner or manual tag entry (`Location Mismatch` alerts trigger automatically if a device belongs to another branch).
4. Once floor scanning is finished, click **Complete & Close Session** (optionally marking unchecked branch devices as `Missing`) and export the CSV reconciliation report.
