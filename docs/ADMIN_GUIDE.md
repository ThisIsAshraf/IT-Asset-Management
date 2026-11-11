# NSG IT Asset Management System — Administrator & Operations Guide

This guide covers system administration, role-based security, financial configuration, schema customization, automated backups, and production maintenance for the **NSG IT Asset Management System**.

---

## 1. Role-Based Access Control (RBAC)

The system enforces strict multi-tier role authorization:

| Role                 | Access Scope                                                                                                                                                                                            |
| :------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Super Admin**      | Unrestricted access across all branches. User account creation, password resets, role toggles, department/branch configuration, custom category schema fields, asset decommissioning, database backups. |
| **IT Administrator** | Multi-branch operational management: Asset lifecycle, procurement/PO creation, vendor directory, assignments, transfers, maintenance tickets, and inventory verification sessions.                      |

---

## 2. User & Access Administration

Access this module via **Users** (`/?page=users`) — _Restricted to Super Admin_.

### Creating an Administrator Account

1. Go to `/?page=users`.
2. Under **Create User Account**, input:
   - **Full Name** and **Email Address**.
   - **Password** (minimum 6 characters; stored using strong `BCRYPT` hashing).
   - **Role Permission** (`Super Admin` or `IT Administrator`).
3. Click **Create Account**. The action is written to the immutable audit log.

### Toggling Access & Emergency Deactivation

- In the user list table, click **Disable** next to any active operator.
- Disabled accounts are blocked at authentication.
- Admins cannot disable their own active account.

### Administrative Password Reset

- Click **Password** on any operator row, enter the new password in the modal, and save.

---

## 3. Dynamic Category Specifications Engine

Define custom hardware specification schemas per category without writing SQL code:

1. Navigate to **Asset Categories** (`/?page=categories`).
2. Click **Custom Fields** next to a category (e.g., _Laptop_).
3. Add custom schema parameters:
   - **Field Label:** (e.g., `RAM Capacity`, `GPU Model`, `Port Count`).
   - **Field Type:** `Text`, `Number`, or `Select Dropdown`.
   - **Options:** If selecting `Select Dropdown`, provide comma-separated values (e.g., `8GB, 16GB, 32GB, 64GB`).
4. Custom fields render automatically on the asset registration screen whenever that category is chosen.

---

## 4. Depreciation & Asset Valuation

The system features built-in straight-line depreciation calculation:

- **Formula:** $\text{Monthly Depreciation} = \frac{\text{Initial Unit Cost}}{\text{Useful Life Months}}$
- **Default Lifespans:** Configured in `app/DepreciationService.php` based on standard category codes (e.g., Laptops: 36 months, Desktops: 48 months, Network: 60 months).
- **Book Value:** Calculated dynamically on each asset details view based on purchase date or asset creation date.

### Asset Decommissioning & Salvage Recovery

When an asset reaches end-of-life or is damaged beyond repair:

1. On the asset details page, click **Decommission / Dispose**.
2. Select the method: `Scrapped`, `E-Waste Recycled`, `Sold / Salvaged`, `Donated`, or `Lost / Stolen`.
3. Enter recovered salvage value and business justification reason.
4. Confirming releases any active employee assignments, sets status to `retired` (or `missing`), and seals the asset record.

---

## 5. Employee Clearance & Offboarding Workflow

When a staff member departs:

1. Navigate to **Employees** (`/?page=employees`) and click on the employee profile.
2. Select **Clearance Workflow** (`/?page=clearance&id=X`).
3. Review all items currently in the employee's custody.
4. Click **Complete Clearance & Return All Assets**.
   - All held devices are unlinked, logged, and returned to `available` inventory.
   - Employee status switches to `inactive`.
   - Prevents missing hardware during offboarding.

---

## 6. Audit Logs & Forensic Tracking

Every write action (`create`, `update`, `assign`, `return`, `transfer`, `dispose_asset`) generates an immutable audit record:

- View system-wide logs under **Audit Trail** (`/?page=audit-logs`).
- Filter by:
  - **Actor:** User who executed the action.
  - **Action Type:** Verb (`transfer`, `assign`, `create`, etc.).
  - **Target Entity:** Filter by `asset`, `employee`, `purchase`, etc.
  - **Search Keyword:** IP address, tag, or JSON payload values.
- Asset detail pages display an embedded **Audit Trail Log** showing the history of that physical unit.

---

## 7. Database Seeding & Maintenance Utilities

Run these CLI scripts from the project root (`C:\xampp\htdocs\nsg_asset\` or `/var/www/nsg_asset/`):

### Populate Demo Dataset

Populates test branches (DHK, NYC, MNL), users, categories, vendors, POs, assets, warranties, and maintenance tickets:

```bash
php scripts/seed_demo_data.php
```
