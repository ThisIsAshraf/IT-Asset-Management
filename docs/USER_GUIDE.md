# NSG IT Asset Management System — User & Field Operator Guide

Welcome to the **NSG IT Asset Management System**. This guide provides day-to-day operational instructions for IT Technicians, Support Specialists, and Inventory Field Operators.

---

## 1. Authentication & System Access

1. Open your web browser and navigate to the application URL (e.g., `http://localhost/nsg_asset/public/`).
2. Log in with your corporate email address and assigned password.
3. Upon authentication, you will be redirected to the **System Dashboard**.

---

## 2. Dashboard & Alert Monitoring

The Dashboard (`/?page=dashboard`) provides immediate visibility into your office assets and critical items needing attention:

- **Top Metric Cards:** Instant counts of Total Assets, Available, Assigned, Maintenance, Retired, and Missing devices.
- **System Alerts & Action Items:** Displays urgent operational notices with direct **Review** links for:
  - Devices with warranties expiring within 30 days.
  - Overdue audit checks (assets not verified on the floor in >90 days).
  - Offboarded employees holding unreturned hardware.

---

## 3. Registering & Editing Assets

### Registering a New Asset

1. From the sidebar navigation, click **Register Asset** (`/?page=asset-create`).
2. Fill in the core asset details:
   - **Asset Name:** Clear descriptive title (e.g., `Dell Latitude 5450`).
   - **Office / Branch:** Select the physical office where the hardware resides (e.g., Dhaka, New York, or Manila).
   - **Category:** Choose category (`Laptop`, `Desktop`, `Monitor`, `Mobile`, `Network`, etc.).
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
- On any asset detail page (`/?page=asset&id=X`), click **Edit Asset** to update metadata, legacy tags, cost/currency, or condition.

---

## 4. Hardware Custody: Assignments, Allocation Forms & Returns

### Assigning an Asset to an Employee

1. Navigate to **Custody / Assignments** (`/?page=assignments`).
2. In the **Assign Asset to Employee** panel:
   - Select an available asset from the dropdown list.
   - Select the recipient active employee.
3. Click **Assign Device**. The device status changes from `available` to `assigned`.

### Generating & Sending IT Equipment Allocation Forms (Handover & E-Signature)

1. Navigate to **Allocation Forms** (`/?page=allocation-forms`) in the sidebar—or click **Handover Form** next to any active assignment row under **Custody / Assignments**.
2. Select the employee and click **Load Devices**.
   - **1 Assigned Device:** Automatically loads the **Single-Item Allocation Form** with pre-filled checkboxes for Equipment Category, Brand, RAM, Storage, Connectivity, and Accessories.
   - **2+ Assigned Devices:** Automatically loads the **Multi-Item Allocation Form** with the bundled Asset Inventory table and Primary Device Details.
3. Review or update **Accessories Included**, **Defect Issues (if any)**, and **Assigned By (IT Issuer)**.
4. Choose your action:
   - **Generate & Download PDF:** Downloads the single-page A4 handover PDF immediately.
   - **Generate & Email for E-Signature:** Emails the PDF attachment and a secure 1-click electronic signature link to the employee's email address on file. Once signed by the employee, the signed PDF copy can be downloaded from the **Recent Allocation Forms** panel.

### Returning an Asset to Stock

1. Go to **Custody / Assignments** (`/?page=assignments`) and locate the record under **Active Device Assignments**.
2. Select the return condition (`Good`, `Fair`, or `Damaged`) from the dropdown on that row and click **Return**.
3. The hardware is unlinked from the employee and returned to the branch `available` stock pool.

---

## 5. Inter-Branch Transfers & Relocations

When equipment is physically moved between offices or reassigned across locations:

1. Open the specific asset profile (`/?page=asset&id=X`).
2. Click the blue **Transfer Asset** button in the header.
3. Choose the **Destination Branch** (e.g., transferring from `DHK` to `NYC`).
4. _(Optional)_ Select an employee at the destination branch, or leave as _Leave Unassigned (In Stock)_.
5. Provide a **Transfer Reason / Authorization**.
6. Click **Confirm Transfer**:
   - The system logs a movement record in the **Transfer & Relocation History** table.
   - The permanent asset tag remains identical to preserve asset provenance.

---

## 6. Barcode Printing & Mobile Camera Scanning

### Generating & Printing Labels

1. On any asset detail page, click **Print Asset Label** (`/?page=label&id=X`).
2. For batch labels: navigate to **Reports & Labels** (`/?page=reports`), filter your desired assets, and click **Print Label Sheet**.
3. The system renders **Code 128 barcodes** with the human-readable tag, asset name, and branch code.

### Scanning with Camera or Physical Scanner

1. Click **Scan Barcode** in the sidebar (`/?page=scanner`).
2. **Camera Scanning:** Grant camera permission on your phone, tablet, or webcam and point the camera at any NSG barcode tag to jump directly to that asset profile.
3. **Hardware USB/Bluetooth Scanner:** Click into the lookup input box, scan the tag, and press Enter.

---

## 7. Maintenance & Repair Tickets

### Opening a Ticket

1. When hardware fails, navigate to **Maintenance & Repairs** (`/?page=maintenance`).
2. Select the asset, enter the issue summary, estimated repair cost, and assign a repair vendor (or select _In-House_).
3. Click **Dispatch to Maintenance**. The device status switches to `maintenance`.

### Resolving & Returning to Stock

1. Under **Maintenance & Repairs**, locate the open ticket and click **Resolve**.
2. Choose the outcome:
   - **Repaired & Functional:** Select post-service condition (`Good` or `Fair`), input actual invoice cost, and complete. The device returns to `available` inventory.
   - **Irreparable:** Marks the asset as retired/damaged and routes it to decommissioned records.

---

## 8. Physical Floor Audits & Inventory Verification

1. Go to **Audit Sessions** (`/?page=inventory`).
2. Create or open an active audit session for your branch.
3. Scan each device in the room using the barcode scanner or manual tag entry.
4. Verify physical condition against system records.
5. Verified devices update their `last_verified` timestamp, clearing overdue audit alerts.
