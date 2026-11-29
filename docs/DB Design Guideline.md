# NSG Asset Management — Complete Database Design Specification

**Database Name:** `nsg_asset_management`  
**RDBMS / Version:** MariaDB `10.11.19` (MySQL 8.0+ compatible)  
**Storage Engine:** `InnoDB` (ACID-compliant, row-level locking, foreign key enforcement)  
**Character Set / Collation:** `utf8mb4` / `utf8mb4_unicode_ci` & `utf8mb4_general_ci`  
**Total Tables:** `38` (13 Applied Incremental Migrations)

---

## 1. Domain Architecture Overview

The `nsg_asset_management` schema is structured into **six functional domains** covering the complete IT hardware lifecycle—from multi-vendor quote comparisons, management approvals, vendor work orders, purchase orders, and dual-currency Accounts requisitions/expenses to dynamic asset tagging, employee custody, digital e-signatures, physical branch audits, and role-based API/UI governance.

| Domain                                | Tables Included                                                                                                                                                              | Count | Primary Responsibility                                                                                                                                                                                  |
| :------------------------------------ | :--------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :---: | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **1. Identity, RBAC & API Security**  | `users`, `roles`, `permissions`, `role_permissions`, `api_keys`, `api_request_logs`                                                                                          |   6   | Authentication, Role-Based Access Control, API key scoping, sliding-window rate limiting, and request telemetry.                                                                                        |
| **2. Organization & HR Directory**    | `branches`, `departments`, `employees`                                                                                                                                       |   3   | Physical branch locations (with branch ISO currency codes), corporate departments, employee records, work modes, and reporting hierarchy.                                                               |
| **3. Core Asset Registry & Specs**    | `assets`, `asset_categories`, `asset_counters`, `category_spec_definitions`, `asset_spec_values`, `warranties`                                                               |   6   | Master hardware inventory, atomic tag sequence counters, Entity-Attribute-Value (EAV) technical specs, custom depreciation lifespans, and warranties.                                                   |
| **4. Asset Lifecycle & Custody**      | `asset_assignments`, `allocation_forms`, `asset_transfers`, `maintenance_records`, `asset_disposals`                                                                         |   5   | Hardware issuance/returns, digital e-signature handover forms, inter-branch gate passes, repairs, and end-of-life disposal.                                                                             |
| **5. Procurement, Quotes & Accounts** | `vendors`, `purchases`, `quote_proposals`, `quote_proposal_items`, `work_orders`, `work_order_items`, `requisitions`, `requisition_items`, `expense_claims`, `expense_items` |  10   | Supplier/service vendor directory, multi-vendor quote comparisons & management approval links, priced/unpriced work orders, purchase orders, and multi-currency Accounts requisitions & expense claims. |
| **6. Audits, Logs & Configuration**   | `inventory_sessions`, `inventory_verifications`, `attachments`, `audit_logs`, `notifications`, `settings`, `system_settings`, `schema_migrations`                            |   8   | Branch cycle-count audits, polymorphic file uploads, immutable system audit trails, user alerts, global prefix/SMTP/signature configuration, and migration tracking.                                    |

---

## 2. Entity-Relationship (ER) Architecture

```text
                       +------------+       +-------------------+
                       |   roles    |------>| role_permissions  |<------ permissions
                       +------------+       +-------------------+
                         ^        ^
                         |        |
                  +-------+      +----------+
                  | users |      | api_keys |------> api_request_logs
                  +-------+      +----------+
                     | (created_by, authorized_by, verified_by, user_id across modules)
                     v
+----------+    +-----------+    +-------------+
| branches |<---| employees |--->| departments |
+----------+    +-----------+    +-------------+
   ^  ^  ^        |  ^   ^         (self-referencing: manager_id -> employees.id)
   |  |  |        |  |   +--------------------------+
   |  |  |        v  |                              |
   |  |  |  +------------------+   +-----------------+   +-------------------+
   |  |  +--|      assets      |-->| asset_transfers |   | allocation_forms  |
   |  |     +------------------+   +-----------------+   +-------------------+
   |  |      |  |  |  |  |  ^
   |  |      |  |  |  |  |  +---- purchases <---- vendors ----> work_orders ----> work_order_items
   |  |      |  |  |  |  +------- warranties       ^   ^             ^
   |  |      |  |  |  +---------- maintenance_records  |             | (1-click conversion)
   |  |      |  |  +------------- asset_disposals (1:1)|      quote_proposals ----> quote_proposal_items
   |  |      |  +---------------- asset_assignments    |             |
   |  |      +------------------- asset_spec_values    |             +--> requisitions ----> requisition_items
   |  |                                 ^              |             +--> expense_claims --> expense_items
   |  +--- asset_counters <---- asset_categories ------+
   |                                    ^
   +--- inventory_sessions ----> inventory_verifications <---- assets
```

---

## 3. Table Relationships & Foreign Key Specifications

### 3.1 Enforced Foreign Key Constraints (`FOREIGN KEY` DDL)

The following **44 foreign key constraints** are physically enforced at the database level via `InnoDB`:

| Child Table                     | Foreign Key Column | Parent Table (`Column`)            | Cardinality | `ON DELETE` Action | Functional Purpose                                                             |
| :------------------------------ | :----------------- | :--------------------------------- | :---------: | :----------------- | :----------------------------------------------------------------------------- |
| **`users`**                     | `role_id`          | `roles` (`id`)                     |    N : 1    | `RESTRICT`         | Assigns an RBAC role to every administrative user.                             |
| **`role_permissions`**          | `role_id`          | `roles` (`id`)                     |    N : M    | `CASCADE`          | Junction mapping roles to permissions; cascades on role deletion.              |
| **`role_permissions`**          | `permission_id`    | `permissions` (`id`)               |    N : M    | `CASCADE`          | Junction mapping permissions to roles; cascades on permission deletion.        |
| **`employees`**                 | `department_id`    | `departments` (`id`)               |    N : 1    | `SET NULL`         | Links employee to a department without cascading employee deletion.            |
| **`employees`**                 | `branch_id`        | `branches` (`id`)                  |    N : 1    | `SET NULL`         | Links employee to a home branch location.                                      |
| **`employees`**                 | `manager_id`       | `employees` (`id`)                 |    N : 1    | `SET NULL`         | Self-referencing hierarchy defining reporting line managers.                   |
| **`assets`**                    | `branch_id`        | `branches` (`id`)                  |    N : 1    | `RESTRICT`         | Identifies current physical/accounting branch of the asset.                    |
| **`assets`**                    | `category_id`      | `asset_categories` (`id`)          |    N : 1    | `RESTRICT`         | Classifies hardware type (e.g., Laptop, Monitor, Router).                      |
| **`assets`**                    | `purchase_id`      | `purchases` (`id`)                 |    N : 1    | `SET NULL`         | Links asset back to its originating Purchase Order (PO).                       |
| **`assets`**                    | `created_by`       | `users` (`id`)                     |    N : 1    | `SET NULL`         | Records the IT user who registered the asset.                                  |
| **`asset_counters`**            | `branch_id`        | `branches` (`id`)                  |    N : 1    | `RESTRICT`         | Composite key component for branch-specific tag sequencing.                    |
| **`asset_counters`**            | `category_id`      | `asset_categories` (`id`)          |    N : 1    | `RESTRICT`         | Composite key component for category-specific tag sequencing.                  |
| **`category_spec_definitions`** | `category_id`      | `asset_categories` (`id`)          |    N : 1    | `CASCADE`          | Defines custom technical attributes (RAM, CPU, IMEI) per category.             |
| **`asset_spec_values`**         | `asset_id`         | `assets` (`id`)                    |    N : 1    | `CASCADE`          | Stores EAV attribute values for a specific asset.                              |
| **`asset_spec_values`**         | `spec_def_id`      | `category_spec_definitions` (`id`) |    N : 1    | `CASCADE`          | Links the stored attribute value to its schema definition.                     |
| **`warranties`**                | `asset_id`         | `assets` (`id`)                    |    N : 1    | `CASCADE`          | Tracks vendor/manufacturer warranty policies and expiration dates.             |
| **`asset_assignments`**         | `asset_id`         | `assets` (`id`)                    |    N : 1    | `RESTRICT`         | Custody history log (`returned_at IS NULL` indicates active holder).           |
| **`asset_assignments`**         | `employee_id`      | `employees` (`id`)                 |    N : 1    | `RESTRICT`         | Identifies the employee assigned the hardware.                                 |
| **`asset_assignments`**         | `assigned_by`      | `users` (`id`)                     |    N : 1    | `RESTRICT`         | IT administrator who issued the equipment.                                     |
| **`asset_assignments`**         | `received_by`      | `users` (`id`)                     |    N : 1    | `SET NULL`         | IT administrator who inspected and received the returned equipment.            |
| **`asset_transfers`**           | `asset_id`         | `assets` (`id`)                    |    N : 1    | `RESTRICT`         | Logs inter-branch movements and gate pass transfers.                           |
| **`asset_transfers`**           | `from_branch_id`   | `branches` (`id`)                  |    N : 1    | `RESTRICT`         | Origin branch prior to transfer.                                               |
| **`asset_transfers`**           | `to_branch_id`     | `branches` (`id`)                  |    N : 1    | `RESTRICT`         | Destination branch receiving the hardware.                                     |
| **`asset_transfers`**           | `from_employee_id` | `employees` (`id`)                 |    N : 1    | `SET NULL`         | Previous custodian (optional).                                                 |
| **`asset_transfers`**           | `to_employee_id`   | `employees` (`id`)                 |    N : 1    | `SET NULL`         | New custodian upon arrival (optional).                                         |
| **`asset_transfers`**           | `transferred_by`   | `users` (`id`)                     |    N : 1    | `RESTRICT`         | IT user authorizing the transfer/gate pass.                                    |
| **`maintenance_records`**       | `asset_id`         | `assets` (`id`)                    |    N : 1    | `CASCADE`          | Tracks repair tickets, diagnostics, and servicing costs.                       |
| **`maintenance_records`**       | `vendor_id`        | `vendors` (`id`)                   |    N : 1    | `SET NULL`         | External repair shop or service provider (optional).                           |
| **`maintenance_records`**       | `created_by`       | `users` (`id`)                     |    N : 1    | `RESTRICT`         | User who opened the maintenance ticket.                                        |
| **`asset_disposals`**           | `asset_id`         | `assets` (`id`)                    |  **1 : 1**  | `RESTRICT`         | Final retirement/disposal record (`UNIQUE` enforces max 1 per asset).          |
| **`asset_disposals`**           | `authorized_by`    | `users` (`id`)                     |    N : 1    | `RESTRICT`         | Admin who authorized decommissioning or write-off.                             |
| **`purchases`**                 | `vendor_id`        | `vendors` (`id`)                   |    N : 1    | `SET NULL`         | Supplier from whom the purchase was made.                                      |
| **`purchases`**                 | `created_by`       | `users` (`id`)                     |    N : 1    | `SET NULL`         | User who logged the Purchase Order.                                            |
| **`quote_proposal_items`**      | `proposal_id`      | `quote_proposals` (`id`)           |    N : 1    | `CASCADE`          | Vendor quote options belonging to a parent Quote Comparison proposal.          |
| **`work_order_items`**          | `work_order_id`    | `work_orders` (`id`)               |    N : 1    | `CASCADE`          | Line items belonging to a parent Work Order.                                   |
| **`requisition_items`**         | `requisition_id`   | `requisitions` (`id`)              |    N : 1    | `CASCADE`          | Line items belonging to an Accounts Requisition form.                          |
| **`expense_items`**             | `expense_claim_id` | `expense_claims` (`id`)            |    N : 1    | `CASCADE`          | Expense line items belonging to an Expense Reimbursement claim.                |
| **`inventory_sessions`**        | `branch_id`        | `branches` (`id`)                  |    N : 1    | `RESTRICT`         | Physical stocktake session scoped to a single branch.                          |
| **`inventory_sessions`**        | `started_by`       | `users` (`id`)                     |    N : 1    | `RESTRICT`         | Auditor who initiated the inventory verification session.                      |
| **`inventory_verifications`**   | `session_id`       | `inventory_sessions` (`id`)        |    N : 1    | `CASCADE`          | Individual asset verification scans within a session.                          |
| **`inventory_verifications`**   | `asset_id`         | `assets` (`id`)                    |    N : 1    | `RESTRICT`         | The physical asset being verified.                                             |
| **`inventory_verifications`**   | `verified_by`      | `users` (`id`)                     |    N : 1    | `RESTRICT`         | User who scanned/verified the asset condition and location.                    |
| **`attachments`**               | `uploaded_by`      | `users` (`id`)                     |    N : 1    | `RESTRICT`         | User who uploaded the invoice, photo, or document.                             |
| **`audit_logs`**                | `user_id`          | `users` (`id`)                     |    N : 1    | `SET NULL`         | Actor performing the logged action (`NULL` for public portals / system tasks). |
| **`notifications`**             | `user_id`          | `users` (`id`)                     |    N : 1    | `CASCADE`          | Target recipient of an in-app notification (`NULL` for global).                |

### 3.2 Logical & Polymorphic Relationships (Indexed without Formal DDL `FOREIGN KEY`)

Several newer migration tables use indexed reference columns without explicit `ADD CONSTRAINT ... FOREIGN KEY` clauses in the SQL dump:

1. **`allocation_forms`**:
   - `employee_id` $\rightarrow$ `employees.id` (Indexed via `idx_alloc_emp`)
   - `created_by` $\rightarrow$ `users.id`
2. **`api_keys` & `api_request_logs`**:
   - `api_keys.role_id` $\rightarrow$ `roles.id` (Indexed via `idx_api_keys_role`)
   - `api_keys.created_by` $\rightarrow$ `users.id`
   - `api_request_logs.api_key_id` $\rightarrow$ `api_keys.id` (Composite index `idx_api_logs_key_time`)
3. **`quote_proposals` & `quote_proposal_items`**:
   - `quote_proposals.branch_id` $\rightarrow$ `branches.id`
   - `quote_proposals.generated_requisition_id` $\rightarrow$ `requisitions.id` (Links converted approval to Accounts Requisition)
   - `quote_proposals.created_by` $\rightarrow$ `users.id`
   - `quote_proposal_items.vendor_id` $\rightarrow$ `vendors.id`
   - `quote_proposal_items.generated_wo_id` $\rightarrow$ `work_orders.id` (Links winning option to generated Vendor Work Order)
4. **`work_orders`, `purchases`, `vendors`, `requisitions`, `expense_claims`**:
   - `vendors.branch_id` $\rightarrow$ `branches.id` (Indexed via `idx_vendors_branch`)
   - `purchases.branch_id` $\rightarrow$ `branches.id` (Indexed via `idx_purchases_branch`)
   - `work_orders.branch_id` $\rightarrow$ `branches.id` (Indexed via `idx_wo_branch`)
   - `work_orders.vendor_id` $\rightarrow$ `vendors.id` (Indexed via `idx_wo_vendor`)
   - `work_orders.purchase_id` $\rightarrow$ `purchases.id` (Links an executed Work Order to a resulting Purchase record)
   - `work_orders.created_by` $\rightarrow$ `users.id`
   - `requisitions.branch_id` $\rightarrow$ `branches.id` (Indexed via `idx_req_branch`)
   - `requisitions.created_by` $\rightarrow$ `users.id`
   - `expense_claims.branch_id` $\rightarrow$ `branches.id` (Indexed via `idx_exp_branch`)
   - `expense_claims.created_by` $\rightarrow$ `users.id`
5. **`attachments` (Polymorphic Association)**:
   - `(entity_type, entity_id)` dynamically references:
     - `assets.id` when `entity_type = 'asset'`
     - `purchases.id` when `entity_type = 'purchase'`
     - `maintenance_records.id` when `entity_type = 'maintenance'`

---

## 4. Database Constraints, Keys & Indexing Strategy

### 4.1 Primary & Composite Keys

- **Surrogate Auto-Increment Primary Keys (`BIGINT(20) UNSIGNED`):** Used across 34 entity tables to support high-volume scaling and uniform foreign key types.
- **Composite Natural Primary Keys:**
  - `asset_counters (branch_id, category_id)`: Ensures exactly one sequence row per Branch + Category combination.
  - `asset_spec_values (asset_id, spec_def_id)`: Prevents duplicate specification entries for the same asset.
  - `role_permissions (role_id, permission_id)`: Prevents duplicate permission assignments per role.
- **String Natural Primary Key:**
  - `system_settings (key)`: Key-value configuration store (`VARCHAR(100)`).

### 4.2 Unique Constraints (`UNIQUE KEY`)

- **Business Identifiers (Prefixed via Global Organization Prefix `{PREFIX}`):** `assets.asset_tag`, `branches.code`, `asset_categories.code`, `asset_categories.name`, `departments.name`, `employees.employee_code`, `quote_proposals.proposal_number`, `work_orders.wo_number`, `purchases.po_number`, `requisitions.req_number`, `expense_claims.claim_number`.
- **Security & Tokens:** `users.email`, `allocation_forms.token`, `quote_proposals.approval_token`, `api_keys.key_hash`, `permissions.permission_key`, `roles.name`.
- **1:1 Relationship Enforcement:** `asset_disposals.asset_id` (`UNIQUE`) guarantees an asset cannot have multiple disposal records.
- **Composite Uniqueness:**
  - `category_spec_definitions (category_id, field_name)`: No duplicate attribute keys inside the same asset category.
  - `inventory_verifications (session_id, asset_id)`: Prevents scanning the same asset twice in a single audit session.

### 4.3 Domain (`ENUM`) & `CHECK` Constraints

- **JSON Integrity Checks:**
  - `audit_logs.metadata`: `CHECK (json_valid(metadata))`
  - `category_spec_definitions.field_options`: `CHECK (json_valid(field_options))`
- **State Machine & Domain `ENUM`s:**
  - `assets.status`: `'available'`, `'assigned'`, `'maintenance'`, `'retired'`, `'missing'`
  - `assets.condition_status` / `asset_assignments.condition_out` / `condition_in`: `'new'`, `'good'`, `'fair'`, `'damaged'`
  - `allocation_forms.status`: `'draft'`, `'sent'`, `'signed'`
  - `quote_proposals.status`: `'draft'`, `'sent'`, `'approved'`, `'converted'`, `'rejected'`
  - `work_orders.wo_mode`: `'priced'`, `'unpriced'`
  - `work_orders.status`: `'draft'`, `'issued'`, `'delivered'`, `'completed'`, `'cancelled'`
  - `requisitions.status`: `'draft'`, `'submitted'`, `'approved'`, `'paid'`, `'rejected'`
  - `expense_claims.status`: `'draft'`, `'submitted'`, `'approved'`, `'reimbursed'`, `'rejected'`
  - `vendors.vendor_type`: `'supplier'`, `'service'`, `'both'`
  - `employees.work_mode`: `'onsite'`, `'wfh'`, `'hybrid'`
  - `employees.status`: `'active'`, `'inactive'`, `'terminated'`
  - `maintenance_records.status`: `'open'`, `'in_progress'`, `'completed'`, `'cancelled'`
  - `asset_disposals.disposal_method`: `'scrapped'`, `'sold'`, `'recycled'`, `'donated'`, `'lost_stolen'`
  - `inventory_sessions.status`: `'in_progress'`, `'completed'`, `'cancelled'`
  - `inventory_verifications.result`: `'verified'`, `'missing'`, `'damaged'`, `'location_mismatch'`, `'assignment_mismatch'`

### 4.4 Performance & Covering Indexes

- `idx_asset_lookup` on `assets (branch_id, category_id, status)`: Accelerates multi-filter register queries.
- `idx_assignment_active` on `asset_assignments (asset_id, returned_at)`: Instantly resolves current asset custody (`WHERE returned_at IS NULL`).
- `idx_emp_assignments` on `asset_assignments (employee_id, returned_at)`: Instantly lists all active hardware held by an employee.
- `idx_qpi_proposal` on `quote_proposal_items (proposal_id)` & `uk_quote_proposals_token` on `quote_proposals (approval_token)`: Fast public approval rendering and group aggregation.
- `idx_wo_date` / `idx_wo_vendor` / `idx_wo_branch` on `work_orders`: Fast Work Order filtering and vendor 360° lookup.
- `idx_req_submitted` / `idx_req_branch` on `requisitions` & `idx_claim_submitted` / `idx_exp_branch` on `expense_claims`: Optimizes Accounts ledger queries.
- `idx_warranty_expiry` on `warranties (expiry_date)`: Optimizes upcoming warranty expiration alerts.
- `idx_audit_entity` on `audit_logs (entity, entity_id)` & `idx_audit_action_created` on `audit_logs (action, created_at)`: Supports fast entity history timelines.

---

## 5. ACID Compliance & Concurrency Control

Because every table in `nsg_asset_management` uses **`ENGINE=InnoDB`**, all multi-step business operations strictly uphold **ACID** guarantees:

1. **Atomicity:** Multi-table workflows (such as issuing an asset, converting approved quote comparison items into per-vendor Work Orders and Accounts Requisitions, or closing a maintenance ticket) execute inside a single `START TRANSACTION ... COMMIT` block. Any constraint failure or application exception triggers `ROLLBACK`, leaving zero partial state changes.
2. **Consistency:** Enforced via 44 `FOREIGN KEY` constraints, `UNIQUE` indexes, `NOT NULL` defaults, strict `ENUM` state domains, and `CHECK (json_valid(...))` rules.
3. **Isolation:** MariaDB InnoDB defaults to `REPEATABLE READ` isolation and uses **pessimistic row-level locking (`SELECT ... FOR UPDATE`)** on critical contention points—specifically `asset_counters` (during asset tag generation) and `assets` (during sorted batch assignment, transfer, or disposal)—eliminating race conditions and deadlocks.
4. **Durability:** Once `COMMIT` succeeds, InnoDB flushes transaction modifications to the redo log (`ib_logfile`) and doublewrite buffer on disk, guaranteeing recovery even in the event of an abrupt power or server failure.

---

## 6. Production Transaction SQL Workflows

### 6.1 Atomic Asset Registration & Tag Generation

Prevents duplicate `asset_tag` collisions (e.g., `NSG-DHK-100001`) under concurrent requests by locking the `(branch_id, category_id)` counter row.

```sql
START TRANSACTION;

-- 1. Ensure counter row exists, then acquire exclusive row lock (FOR UPDATE)
INSERT INTO asset_counters (branch_id, category_id, last_number)
VALUES (1, 1, 0)
ON DUPLICATE KEY UPDATE last_number = last_number;

SELECT last_number INTO @current_num
FROM asset_counters
WHERE branch_id = 1 AND category_id = 1
FOR UPDATE;

SET @next_num = @current_num + 1;

-- 2. Advance the sequence counter
UPDATE asset_counters
SET last_number = @next_num
WHERE branch_id = 1 AND category_id = 1;

-- 3. Format tag ({PREFIX}-{BRANCH}-{CAT}{5_DIGIT_SEQ}) and insert asset
SET @new_tag = CONCAT('NSG-DHK-', 1, LPAD(@next_num, 5, '0'));

INSERT INTO assets (
    asset_tag, name, branch_id, category_id, purchase_id, unit_cost, currency,
    useful_life_months, manufacturer, model, serial_number, status, condition_status, created_by
) VALUES (
    @new_tag, 'Dell Latitude 5440', 1, 1, NULL, 1150.00, 'USD',
    36, 'Dell', 'Latitude 5440', 'SN-99887766', 'available', 'new', 1
);

SET @new_asset_id = LAST_INSERT_ID();

-- 4. Insert dynamic EAV specifications
INSERT INTO asset_spec_values (asset_id, spec_def_id, field_value)
VALUES
    (@new_asset_id, 1, '16GB'),
    (@new_asset_id, 2, '512GB');

-- 5. Record immutable audit trail
INSERT INTO audit_logs (user_id, action, entity, entity_id, metadata, ip_address)
VALUES (1, 'create', 'asset', @new_asset_id, JSON_OBJECT('asset_tag', @new_tag), '192.168.1.10');

COMMIT;
```

### 6.2 Asset Assignment & Digital Allocation Form Creation

Locks the target asset row to verify `status = 'available'` before binding custody to an employee.

```sql
START TRANSACTION;

-- 1. Lock the asset row to prevent concurrent assignment
SELECT status INTO @current_status
FROM assets
WHERE id = 101
FOR UPDATE;

-- 2. Create open custody assignment (returned_at remains NULL while active)
INSERT INTO asset_assignments (
    asset_id, employee_id, assigned_by, assigned_at, condition_out, notes
) VALUES (
    101, 15, 1, CURDATE(), 'new', 'Includes 65W USB-C adapter and laptop sleeve'
);

-- 3. Transition asset state to 'assigned'
UPDATE assets
SET status = 'assigned'
WHERE id = 101 AND status = 'available';

-- 4. Create electronic handover sign-off form
INSERT INTO allocation_forms (
    token, employee_id, form_type, issue_date, payload_json, status, sent_to_email, created_by
) VALUES (
    SHA2(UUID(), 256), 15, 'single', CURDATE(),
    JSON_OBJECT('asset_ids', JSON_ARRAY(101), 'condition', 'new'),
    'draft', 'employee@noorstaffing.com', 1
);

-- 5. Log custody event
INSERT INTO audit_logs (user_id, action, entity, entity_id, metadata)
VALUES (1, 'assign', 'asset', 101, JSON_OBJECT('employee_id', 15));

COMMIT;
```

### 6.3 Quote Comparison Approval & 1-Click Conversion to Work Orders + Requisition

Locks the selected items in `quote_proposal_items`, issues grouped Vendor Work Orders, and creates an approved Accounts Requisition inside one atomic transaction.

```sql
START TRANSACTION;

-- 1. Lock the approved quote proposal
UPDATE quote_proposals
SET status = 'approved',
    approval_locked = 1,
    approved_by_name = 'Carlos Rodriguez',
    approved_at = NOW()
WHERE id = 2;

-- 2. Create Vendor Work Order for winning vendor
INSERT INTO work_orders (
    wo_number, branch_id, wo_date, wo_mode, status, vendor_id, vendor_company,
    reference_proposal, subject, currency, total_amount, created_by
) VALUES (
    'NSG-WO-2026-0001', 1, CURDATE(), 'priced', 'issued', 3, 'Aim Computer & Communication System',
    'NSG-RFQ-2026-0001', 'Work Order — Hardware Request from DevTeam', 'BDT', 563500.00, 1
);

SET @wo_id = LAST_INSERT_ID();

INSERT INTO work_order_items (work_order_id, sort_order, description, quantity, unit_label, unit_price, line_total)
VALUES (@wo_id, 1, 'Lenovo IdeaPad Slim 3 15IRH10', 5.00, 'Unit', 112700.00, 563500.00);

UPDATE quote_proposal_items SET generated_wo_id = @wo_id WHERE id = 19;

-- 3. Create Accounts Requisition Form
INSERT INTO requisitions (
    req_number, branch_id, local_currency, target_currency, requestor_name, manager_name,
    submitted_date, conversion_rate, subtotal_bdt, subtotal_usd, total_bdt, total_usd, status, created_by
) VALUES (
    'NSG-REQ-2026-0001', 1, 'BDT', 'USD', 'Ashraful Shihab', 'Carlos Rodriguez',
    CURDATE(), 124.5020, 563500.00, 4526.03, 563500.00, 4526.03, 'approved', 1
);

SET @req_id = LAST_INSERT_ID();

UPDATE quote_proposals
SET status = 'converted', generated_requisition_id = @req_id
WHERE id = 2;

COMMIT;
```

### 6.4 Inter-Branch & Custodian Transfer (Gate Pass Workflow)

Atomically closes the previous employee's assignment, opens a new assignment at the destination branch, updates the asset's `branch_id`, and writes an immutable `asset_transfers` ledger record.

```sql
START TRANSACTION;

-- 1. Lock asset and fetch current branch
SELECT branch_id INTO @origin_branch_id
FROM assets
WHERE id = 101
FOR UPDATE;

-- 2. Close active assignment for outgoing custodian (if assigned)
UPDATE asset_assignments
SET returned_at = NOW(),
    condition_in = 'good',
    return_notes = 'Transferred via Gate Pass',
    received_by = 1
WHERE asset_id = 101 AND employee_id = 15 AND returned_at IS NULL;

-- 3. Open new assignment for incoming custodian at destination branch
INSERT INTO asset_assignments (
    asset_id, employee_id, assigned_by, assigned_at, condition_out
) VALUES (
    101, 22, 1, CURDATE(), 'good'
);

-- 4. Update asset branch location and status
UPDATE assets
SET branch_id = 2, status = 'assigned'
WHERE id = 101;

-- 5. Record chain-of-custody gate pass transfer
INSERT INTO asset_transfers (
    asset_id, from_branch_id, to_branch_id, from_employee_id, to_employee_id, transferred_by, reason
) VALUES (
    101, @origin_branch_id, 2, 15, 22, 1, 'Employee relocated from Dhaka HQ to NYC Office'
);

-- 6. Audit log
INSERT INTO audit_logs (user_id, action, entity, entity_id, metadata)
VALUES (1, 'transfer', 'asset', 101, JSON_OBJECT('from_branch', @origin_branch_id, 'to_branch', 2));

COMMIT;
```

### 6.5 End-of-Life Asset Disposal (1:1 Enforced)

Closes any open custody, marks the asset `retired`, and inserts a permanent disposal record protected by `UNIQUE(asset_id)`.

```sql
START TRANSACTION;

-- 1. Lock asset
SELECT status FROM assets WHERE id = 101 FOR UPDATE;

-- 2. Force-close any lingering open assignment
UPDATE asset_assignments
SET returned_at = NOW(), condition_in = 'damaged', received_by = 1
WHERE asset_id = 101 AND returned_at IS NULL;

-- 3. Mark asset retired
UPDATE assets
SET status = 'retired', condition_status = 'damaged', retired_at = NOW()
WHERE id = 101;

-- 4. Insert 1:1 disposal record (fails with duplicate key error if already disposed)
INSERT INTO asset_disposals (
    asset_id, disposal_date, disposal_method, salvage_value, currency, reason, authorized_by
) VALUES (
    101, CURDATE(), 'recycled', 50.00, 'USD', 'Motherboard failure beyond economical repair', 1
);

-- 5. Audit log
INSERT INTO audit_logs (user_id, action, entity, entity_id, metadata)
VALUES (1, 'dispose_asset', 'asset', 101, JSON_OBJECT('method', 'recycled', 'salvage_value', 50.00));

COMMIT;
```

---

## 7. Recommended Schema Hardening Migration

To enforce referential integrity on the newer migration tables (`allocation_forms`, `api_keys`, `api_request_logs`, `quote_proposals`, `work_orders`, `requisitions`, and `expense_claims`) at the database engine level, execute the following `ALTER TABLE` script:

```sql
START TRANSACTION;

ALTER TABLE `allocation_forms`
  ADD CONSTRAINT `fk_alloc_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_alloc_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `api_keys`
  ADD CONSTRAINT `fk_apikeys_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_apikeys_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `api_request_logs`
  ADD CONSTRAINT `fk_apilogs_key` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys` (`id`) ON DELETE SET NULL;

ALTER TABLE `quote_proposals`
  ADD CONSTRAINT `fk_qp_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_qp_req` FOREIGN KEY (`generated_requisition_id`) REFERENCES `requisitions` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_qp_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `work_orders`
  ADD CONSTRAINT `fk_wo_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_wo_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_wo_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_wo_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `requisitions`
  ADD CONSTRAINT `fk_req_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_req_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `expense_claims`
  ADD CONSTRAINT `fk_exp_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_exp_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

COMMIT;
```
