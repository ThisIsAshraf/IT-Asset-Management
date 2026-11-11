# NSG IT Asset Management System — User & Field Operator Guide

Welcome to the **NSG IT Asset Management System**. This guide provides day-to-day operational instructions for IT Technicians, Support Specialists, and Inventory Field Operators.

---

## 1. Authentication & System Access

1. Open your web browser and navigate to the application URL (e.g., `http://localhost/nsg_asset/public/`).
2. Log in with your corporate email address and assigned password.
3. Upon authentication, you will be redirected to the **System Dashboard**.

---

## 2. Dashboard & Alert Monitoring

The Dashboard provides immediate visibility into your office assets and critical items needing attention:

- **Top Metric Cards:** Instant counts of Total Assets, In-Stock (Available), Assigned devices, and assets currently under Maintenance.
- **Notification Badges:** If the brand header shows a colored badge (e.g., `NSG · IT Assets [3]`), click through to view:
  - Devices with warranties expiring within 30 days.
  - Overdue audit checks (assets not verified on the floor in >90 days).
  - Offboarded employees holding unreturned hardware.

---

## 3. Registering a New Asset

1. From the navigation bar, click **Assets** and select **+ Register Asset** (or navigate to `/?page=asset-create`).
2. Fill in the core parameters:
   - **Asset Name:** Clear descriptive title (e.g., `Dell Latitude 5450`).
   - **Branch:** Select the physical office where the hardware resides (Dhaka, New York, or Manila).
   - **Category:** Choose category (Laptop, Desktop, Monitor, Mobile, Network).
   - **Procurement:** Link an existing PO (Purchase Order) or select _Direct Purchase_.
   - **Serial Number:** Enter the OEM chassis serial/service tag.
   - **Cost & Currency:** Initial purchase valuation and currency code (USD, BDT, etc.).
   - **Condition:** Set current condition (`New`, `Good`, `Fair`, `Damaged`).
3. Fill in dynamic category specification fields (RAM, Storage, CPU, Display Size, etc.) defined for that category.
4. Click **Register Asset**. The system will automatically generate a permanent, collision-free asset tag (e.g., `NSG-DHK-100001`).

---

## 4. Hardware Custody: Assignments & Returns

### Assigning an Asset to an Employee

1. Navigate to **Assignments** (`/?page=assignments`).
2. In the **Assign Device** panel:
   - Select an available asset from the dropdown list.
   - Select the recipient active employee.
   - Specify assignment date, initial handover condition, and notes.
3. Click **Assign Asset**. The device status changes from `available` to `assigned`.

### Returning an Asset to Pool

1. Go to **Assignments** and locate the employee under **Active Handouts**.
2. Click **Return to Stock**.
3. Inspect the physical item, specify the return condition (`Good`, `Fair`, or `Damaged`), and add hand-in notes.
4. Confirm return. The hardware is unlinked from the employee and returned to the branch available stock.

---

## 5. Inter-Branch Transfers & Relocations

When equipment is physically moved between offices or reassigned across locations:

1. Open the specific asset profile (`/?page=asset&id=X`).
2. Click the blue **Transfer Asset** button in the header.
3. Choose the **Destination Branch** (e.g., Transferring from _DHK_ to _NYC_).
4. _(Optional)_ Select an employee at the destination branch, or leave as _Unassigned (In Stock)_.
5. Provide a transfer justification reason.
6. Click **Confirm Transfer**.
   - The system logs a movement record in the **Transfer & Relocation History** table.
   - The permanent asset tag remains identical to preserve asset provenance.

---

## 6. Barcode Printing & Mobile Camera Scanning

### Generating & Printing Labels

1. On any asset details page, click **Print Asset Label**.
2. For multiple labels: navigate to **Reports > Asset Labels** to generate a standard sticker sheet.
3. The system renders 1D **Code 128 barcodes** with the human-readable tag, asset name, and branch code. Print using standard label printers or laser label sheets.

### Scanning with Camera or Physical Scanner

1. Click **Scan Barcode** in the top navigation bar (`/?page=scanner`).
2. **Camera Scanning:** Grant camera permission on your phone, tablet, or webcam. Point the camera at any NSG barcode tag. The camera will detect the barcode and redirect you directly to that asset profile.
3. **Hardware USB/Bluetooth Gun:** If using a physical barcode wedge scanner, click into the lookup input box, scan the tag, and press Enter.

---

## 7. Maintenance & Repair Tickets

### Opening a Ticket

1. When hardware fails, navigate to **Maintenance** (`/?page=maintenance`).
2. Select the asset, issue summary, estimated repair cost, and assign a repair vendor (or select _In-House_).
3. Click **Dispatch to Maintenance**. The device status switches to `maintenance`.

### Resolving & Returning to Stock

1. Under **Maintenance > Active Tickets**, find the open ticket and click **Resolve**.
2. Choose the outcome:
   - **Repaired & Functional:** Select post-service condition (`Good` or `Fair`), input actual invoice cost, upload the receipt PDF/image, and complete. The device returns to `available` inventory.
   - **Irreparable:** Automatically flags the asset as `retired` / `damaged` and routes it to the decommissioned archive.

---

## 8. Physical Floor Audits & Inventory Verification

1. Go to **Inventory Sessions** (`/?page=inventory`).
2. Open or join an active audit session for your branch.
3. Scan each device in the room using the barcode scanner.
4. Verify physical condition and match against the records.
5. Devices verified in the session will update their `last_verified` timestamp, clearing any 90-day ghost asset alerts.
