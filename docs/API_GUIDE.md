# NSG IT Asset Management — REST API v1 Developer & Integration Guide

**System:** Noor Staffing Group (NSG) IT Asset Management  
**API Version:** `v1` (`1.1.0`)  
**Database Engine:** MariaDB (`nsg_asset_management`, 38 Tables)  
**Environments:** Local Development (`Windows / XAMPP`) & Production (`AlmaLinux / Nginx / PHP-FPM`)  
**Authentication:** Bearer API Key (`SHA-256` hashed, Role & Scope RBAC, Sliding-Window Rate-Limited)  
**Data Format:** JSON (`application/json`)  
**OpenAPI Specification:** `GET /api/v1/openapi.json`

---

## Table of Contents

1. [Architecture & Base URLs](#1-architecture--base-urls)
2. [Authentication, RBAC & Security Controls](#2-authentication-rbac--security-controls)
3. [Standard Response Envelopes, Headers & HTTP Status Codes](#3-standard-response-envelopes-headers--http-status-codes)
4. [Pagination, Filtering & Date Formats](#4-pagination-filtering--date-formats)
5. [Postman Environment & Collection Setup](#5-postman-environment--collection-setup)
6. [Complete Endpoint Reference](#6-complete-endpoint-reference)
   - [6.1 System Health & OpenAPI Spec](#61-system-health--openapi-spec)
   - [6.2 Assets (`/assets`)](#62-assets-assets)
   - [6.3 Assignments & Custody (`/assignments`)](#63-assignments--custody-assignments)
   - [6.4 Employees, Branches & Departments (`/employees`, `/branches`, `/departments`)](#64-employees-branches--departments-employees-branches-departments)
   - [6.5 Procurement, Quote Comparisons, Work Orders, Requisitions, Expenses & Categories](#65-procurement-quote-comparisons-work-orders-requisitions-expenses--categories)
   - [6.6 Executive Reports & KPIs (`/reports/summary`)](#66-executive-reports--kpis-reportssummary)
7. [cURL Quick-Reference Examples](#7-curl-quick-reference-examples)
8. [Server Routing & Troubleshooting](#8-server-routing--troubleshooting)

---

## 1. Architecture & Base URLs

The REST API v1 module is isolated inside `app/Api/` and shares the core transactional model and service layer (`AssetService`, `AssignmentModel`, `AssetModel`, `OrganizationModel`, `CatalogProcurementModel`, `QuoteProposalModel`, `WorkOrderModel`, `RequisitionExpenseModel`, `DashboardReportModel`) with the web application. Every write operation executes inside ACID database transactions, enforces foreign key integrity, increments asset tag and document sequences atomically using the configured Global Prefix (`{PREFIX}-{BRANCH}-{CATEGORY}{SEQUENCE}`), and records immutable audit trail entries.

| Environment           | Host / Stack                                    | Base API URL                               | Fallback Query URL                           |
| :-------------------- | :---------------------------------------------- | :----------------------------------------- | :------------------------------------------- |
| **Local Development** | Windows XAMPP (`Apache / PHP`)                  | `http://localhost/nsg_asset/public/api/v1` | `http://localhost/nsg_asset/public/?api=/v1` |
| **Production Server** | AlmaLinux (`192.168.68.133`, `Nginx / PHP-FPM`) | `https://192.168.68.133/api/v1`            | `https://192.168.68.133/?api=/v1`            |

### Required & Optional HTTP Headers

| Header          | Value                          | Required On                                      |
| :-------------- | :----------------------------- | :----------------------------------------------- |
| `Authorization` | `Bearer nsg_live_<your_token>` | All endpoints except `/health` & `/openapi.json` |
| `Accept`        | `application/json`             | All endpoints                                    |
| `Content-Type`  | `application/json`             | All `POST`, `PATCH`, and `PUT` requests          |
| `X-Request-Id`  | `req_custom_trace_id`          | Optional correlation ID echoed in responses      |

---

## 2. Authentication, RBAC & Security Controls

### 2.1 Issuing API Keys

API keys are managed exclusively by `Super Admin` users in the Admin Panel under:

- **Local:** `http://localhost/nsg_asset/public/?page=settings&tab=api`
- **Production:** `https://192.168.68.133/?page=settings&tab=api`

When a key is created:

1. A cryptographically random token prefixed with `nsg_live_` is generated and displayed **once**.
2. Only the `SHA-256` hash (`key_hash`) and short prefix (`key_prefix`) are persisted in the `api_keys` table.
3. Every request is logged in `api_request_logs` with `api_key_id`, HTTP `method`, `endpoint`, `status_code`, `ip_address`, `user_agent`, and `duration_ms`.

### 2.2 Role-Based Access Control (RBAC)

Each API key is bound to a system role in the `roles` table:

| Role ID | Role Name             | Permitted API Operations                                                      |
| :------ | :-------------------- | :---------------------------------------------------------------------------- |
| `1`     | `Super Admin`         | Full read and write access (subject to assigned key scopes)                   |
| `2`     | `IT Administrator`    | Full read and write access (subject to assigned key scopes)                   |
| _Other_ | _Read-Only / Auditor_ | Restricted to `GET` endpoints; blocked (`403 ROLE_FORBIDDEN`) on write routes |

### 2.3 Granular Permission Scopes

In addition to role checks, each API key enforces explicit permission scopes stored in `api_keys.scopes`:

| Scope               | Grants Access To                                                                                                                                                                                                         |
| :------------------ | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `assets:read`       | `GET /assets`, `GET /assets/{identifier}`, `GET /categories`                                                                                                                                                             |
| `assets:write`      | `POST /assets`, `PATCH /assets/{id}`                                                                                                                                                                                     |
| `assignments:read`  | `GET /assignments`                                                                                                                                                                                                       |
| `assignments:write` | `POST /assignments/assign`, `POST /assignments/return`                                                                                                                                                                   |
| `employees:read`    | `GET /employees`, `GET /employees/{identifier}`, `GET /branches`, `GET /departments`                                                                                                                                     |
| `employees:write`   | `POST /employees`                                                                                                                                                                                                        |
| `procurement:read`  | `GET /purchases`, `GET /quote-proposals`, `GET /quote-proposals/{id}`, `GET /work-orders`, `GET /work-orders/{id}`, `GET /requisitions`, `GET /requisitions/{id}`, `GET /expenses`, `GET /expenses/{id}`, `GET /vendors` |
| `procurement:write` | `POST /purchases`                                                                                                                                                                                                        |
| `reports:read`      | `GET /reports/summary`                                                                                                                                                                                                   |

### 2.4 IP Allowlisting, Expiration & Rate Limiting

- **IP Allowlist (`allowed_ips`):** Optional comma-separated IPv4/IPv6 list (e.g., `192.168.68.10, 10.0.0.25`). Requests from unlisted IPs return `403 IP_FORBIDDEN`.
- **Expiration (`expires_at`):** Optional expiration timestamp. Expired keys return `403 KEY_EXPIRED`.
- **Rate Limit (`rate_limit_per_min`):** Sliding 60-second window per key (default `120` requests/minute). Every authenticated response emits `X-RateLimit-Limit` and `X-RateLimit-Remaining` headers; exceeding the limit returns `429 RATE_LIMITED` with `Retry-After: 60`.

---

## 3. Standard Response Envelopes, Headers & HTTP Status Codes

### 3.1 Standard Response Headers

Every API response includes correlation and rate-limit telemetry headers:

- `X-Request-Id` — Unique correlation ID (`req_...` or echoed client `X-Request-Id`)
- `X-RateLimit-Limit` — Configured requests per minute for the authenticated key
- `X-RateLimit-Remaining` — Remaining requests available in the current 60-second window
- `Retry-After` — Seconds to wait before retrying (included on `429` responses)

### 3.2 Success Response (`200 OK`, `201 Created`)

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:30:00+00:00",
  "data": { ... },
  "meta": {
    "page": 1,
    "per_page": 25,
    "total": 125
  }
}
```

_(The `meta` object is included on paginated list endpoints.)_

### 3.3 Error Response (`4xx` / `5xx`)

```json
{
  "success": false,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:30:00+00:00",
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "branch_id, category_id, and name are required."
  }
}
```

### 3.4 HTTP Status & Error Code Reference

| HTTP Status | Error Code                                                                                                                               | Cause                                                                                               |
| :---------- | :--------------------------------------------------------------------------------------------------------------------------------------- | :-------------------------------------------------------------------------------------------------- |
| `200`       | —                                                                                                                                        | Request succeeded                                                                                   |
| `201`       | —                                                                                                                                        | Resource created (`POST /assets`, `POST /assignments/assign`, `POST /employees`, `POST /purchases`) |
| `204`       | —                                                                                                                                        | CORS preflight `OPTIONS` response                                                                   |
| `401`       | `UNAUTHORIZED` / `INVALID_TOKEN`                                                                                                         | Missing or invalid `Authorization: Bearer` or `X-API-Key` token                                     |
| `403`       | `KEY_REVOKED` / `KEY_EXPIRED`                                                                                                            | API key disabled (`is_active = 0`) or past `expires_at`                                             |
| `403`       | `INSUFFICIENT_SCOPE`                                                                                                                     | API key lacks the required scope for the endpoint                                                   |
| `403`       | `ROLE_FORBIDDEN`                                                                                                                         | Bound role is not `Super Admin` or `IT Administrator` on a write route                              |
| `403`       | `IP_FORBIDDEN`                                                                                                                           | Client IP is not in `allowed_ips`                                                                   |
| `404`       | `ENDPOINT_NOT_FOUND`                                                                                                                     | Unknown HTTP method or route path                                                                   |
| `404`       | `ASSET_NOT_FOUND` / `EMPLOYEE_NOT_FOUND` / `PROPOSAL_NOT_FOUND` / `WORK_ORDER_NOT_FOUND` / `REQUISITION_NOT_FOUND` / `EXPENSE_NOT_FOUND` | Requested ID, tag, code, or serial does not exist                                                   |
| `422`       | `VALIDATION_ERROR` / `API_EXCEPTION`                                                                                                     | Missing required fields, invalid JSON, or domain constraint failure                                 |
| `429`       | `RATE_LIMITED`                                                                                                                           | Key exceeded `rate_limit_per_min` within the last 60 seconds                                        |
| `500`       | `DATABASE_ERROR`                                                                                                                         | Unexpected MariaDB / PDO execution error                                                            |

---

## 4. Pagination, Filtering & Date Formats

- **Pagination Query Parameters:**
  - `page` — `1`-indexed page number (default: `1`, minimum: `1`)
  - `per_page` — Items per page (default: `50`, minimum: `1`, maximum: `200`)
- **Dates & Timestamps:**
  - Date-only fields (`assigned_at`, `purchase_date`, `wo_date`, `submitted_date`, `expiry_date`) use ISO `YYYY-MM-DD` (e.g., `2026-11-29`).
  - Datetime fields (`created_at`, `updated_at`, `returned_at`, `approved_at`) use `YYYY-MM-DD HH:MM:SS`.
- **Global Organization Prefix Convention (`{PREFIX}`):**
  - Primary tags follow `{PREFIX}-{BRANCH_CODE}-{CATEGORY_CODE}{5_DIGIT_SEQ}` (e.g., `NSG-DHK-100001`).
  - Legacy tags (`previous_asset_tag`, e.g., `NSGBD-LAP-0001`) are preserved and searchable.
  - Procurement documents follow `{PREFIX}-RFQ-{YYYY}-0001`, `{PREFIX}-WO-{YYYY}-0001`, `{PREFIX}-PO-{YYYY}-0001`, `{PREFIX}-REQ-{YYYY}-0001`, and `{PREFIX}-EXP-{YYYY}-0001`.

---

## 5. Postman Environment & Collection Setup

Configure **two environments** in Postman and **one shared collection** using `{{base_url}}` and `{{api_token}}`—or import `{{base_url}}/openapi.json` directly into Postman—so every request works identically across local and production servers.

### 5.1 Postman Global Setting

- Open **Settings** (`Ctrl + ,`) → **General** → set **SSL certificate verification** to **OFF** (required for LAN IP `https://192.168.68.133` self-signed TLS certificates).

### 5.2 Environment 1: `NSG Localhost (Windows)`

| Variable             | Type      | Initial / Current Value                    |
| :------------------- | :-------- | :----------------------------------------- |
| `base_url`           | `default` | `http://localhost/nsg_asset/public/api/v1` |
| `api_token`          | `secret`  | `nsg_live_<your_localhost_token>`          |
| `asset_id`           | `default` | `24`                                       |
| `asset_tag`          | `default` | `NSG-DHK-100001`                           |
| `previous_asset_tag` | `default` | `NSGBD-LAP-0001`                           |
| `employee_id`        | `default` | `1`                                        |
| `employee_code`      | `default` | `NSG-DHK-ACC-001`                          |

### 5.3 Environment 2: `NSG Production (AlmaLinux)`

| Variable             | Type      | Initial / Current Value            |
| :------------------- | :-------- | :--------------------------------- |
| `base_url`           | `default` | `https://192.168.68.133/api/v1`    |
| `api_token`          | `secret`  | `nsg_live_<your_production_token>` |
| `asset_id`           | `default` | `24`                               |
| `asset_tag`          | `default` | `NSG-DHK-100001`                   |
| `previous_asset_tag` | `default` | `NSGBD-LAP-0001`                   |
| `employee_id`        | `default` | `1`                                |
| `employee_code`      | `default` | `NSG-DHK-ACC-001`                  |

### 5.4 Collection-Level Inheritance

1. Create a Collection named **`NSG IT Asset API v1`** (or click **Import → Link** in Postman and paste `http://localhost/nsg_asset/public/api/v1/openapi.json`).
2. Open the Collection's **Authorization** tab → set **Auth Type** to **`Bearer Token`** and **Token** to `{{api_token}}`.
3. Leave every request's **Authorization** set to **`Inherit auth from parent`**.
4. Add `Content-Type: application/json` and `Accept: application/json` to all `POST` and `PATCH` requests.

---

## 6. Complete Endpoint Reference

### 6.1 System Health & OpenAPI Spec

#### 1. `GET /health` — Service Health Check

Verifies API routing and PHP-FPM/Apache responsiveness without requiring authentication.

- **Postman URL:** `{{base_url}}/health`
- **Local URL:** `http://localhost/nsg_asset/public/api/v1/health`
- **Production URL:** `https://192.168.68.133/api/v1/health`
- **Auth / Scope:** Public (No token required)

**Sample Response (`200 OK`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:32:10+00:00",
  "data": {
    "service": "NSG IT Asset Management REST API",
    "version": "v1",
    "status": "operational",
    "spec": "/api/v1/openapi.json"
  }
}
```

#### 2. `GET /openapi.json` — OpenAPI 3.1 Specification

Returns the machine-readable OpenAPI 3.1 JSON schema for Postman, Swagger UI, or automated client generation.

- **Postman URL:** `{{base_url}}/openapi.json`
- **Local URL:** `http://localhost/nsg_asset/public/api/v1/openapi.json`
- **Production URL:** `https://192.168.68.133/api/v1/openapi.json`
- **Auth / Scope:** Public (No token required)

---

### 6.2 Assets (`/assets`)

#### 1. `GET /assets` — List & Filter Hardware Assets

Returns paginated hardware records joined with branch, category, active custodian, and purchase order details.

- **Postman URL:** `{{base_url}}/assets?page=1&per_page=25`
- **Required Scope:** `assets:read`
- **Optional Query Parameters:**
  - `page` (int, default `1`)
  - `per_page` (int, default `50`, max `200`)
  - `status` (`available` | `assigned` | `maintenance` | `retired` | `missing`)
  - `branch_id` (int, e.g., `1` for Dhaka Office, `2` for New York Branch)
  - `category_id` (int, e.g., `1` Laptop, `2` Monitor, `3` Headphone, `4` Keyboard&Mouse, `5` Phone, `6` Camera, `7` Printer, `8` TV, `9` Networks)
  - `q` (string — searches `asset_tag`, `previous_asset_tag`, `serial_number`, `name`, `manufacturer`, `model`)

**Sample Response (`200 OK`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:35:00+00:00",
  "data": [
    {
      "id": 1,
      "asset_tag": "NSG-DHK-100001",
      "previous_asset_tag": "NSGBD-LAP-0001",
      "name": "IdeaPadSlim 1",
      "manufacturer": "Lenevo",
      "model": null,
      "serial_number": "MP2QWP7E",
      "status": "assigned",
      "condition_status": "good",
      "unit_cost": "51500.00",
      "currency": "BDT",
      "useful_life_months": null,
      "branch_id": 1,
      "branch_code": "DHK",
      "branch_name": "Dhaka Office",
      "category_id": 1,
      "category_code": 1,
      "category_name": "Laptop",
      "employee_id": 15,
      "employee_code": "NSG-HQ-GEN-001",
      "assigned_to": "Mohammad Shamsul Arefin",
      "po_number": null,
      "purchase_date": null,
      "created_at": "2026-11-16 10:09:50",
      "updated_at": "2026-11-18 22:38:30"
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 25,
    "total": 125
  }
}
```

---

#### 2. `GET /assets/{identifier}` — Get Single Asset Details

Retrieves complete asset details including straight-line depreciation metrics, custom technical specifications, warranty coverage, and branch transfer history.

- **Postman URLs:**
  - By primary tag: `{{base_url}}/assets/{{asset_tag}}` (`.../assets/NSG-DHK-100001`)
  - By legacy tag: `{{base_url}}/assets/{{previous_asset_tag}}` (`.../assets/NSGBD-LAP-0001`)
  - By numeric ID: `{{base_url}}/assets/{{asset_id}}` (`.../assets/24`)
  - By serial number: `{{base_url}}/assets/MP2QWP7E`
- **Required Scope:** `assets:read`

**Sample Response (`200 OK`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:36:12+00:00",
  "data": {
    "asset": {
      "id": 1,
      "asset_tag": "NSG-DHK-100001",
      "previous_asset_tag": "NSGBD-LAP-0001",
      "name": "IdeaPadSlim 1",
      "manufacturer": "Lenevo",
      "model": null,
      "serial_number": "MP2QWP7E",
      "status": "assigned",
      "condition_status": "good",
      "unit_cost": "51500.00",
      "currency": "BDT"
    },
    "depreciation": {
      "initial_cost": 51500,
      "current_value": 51500,
      "accumulated_depreciation": 0,
      "useful_life_months": 36
    },
    "specs": [],
    "warranties": [],
    "transfers": []
  }
}
```

---

#### 3. `POST /assets` — Register New Asset

Creates a new hardware asset inside a transaction, atomically increments `asset_counters`, generates the next `{PREFIX}-{BRANCH}-{CATEGORY}{SEQUENCE}` tag, and writes an audit log entry.

- **Postman URL:** `{{base_url}}/assets`
- **Required Scope:** `assets:write`
- **Allowed Roles:** `Super Admin`, `IT Administrator`
- **Request Body Schema:**
  - `branch_id` _(int, required)_ — Target branch ID (`1` = DHK, `2` = NYC)
  - `category_id` _(int, required)_ — Target category ID (`1`–`9`)
  - `name` _(string, required)_ — Asset display/product name (e.g., `"Dell Latitude 5540"`)
  - `manufacturer` _(string, optional)_ — Brand/OEM (e.g., `"Dell"`, `"HP"`, `"Lenovo"`)
  - `model` _(string, optional)_ — Model identifier
  - `serial_number` _(string, optional)_ — Manufacturer serial number
  - `previous_asset_tag` _(string, optional)_ — Legacy tag if migrated
  - `condition_status` _(enum, optional, default `"good"`)_ — `"new"` | `"good"` | `"fair"` | `"damaged"`
  - `unit_cost` _(number, optional)_ — Acquisition cost
  - `currency` _(char(3), optional, default `"USD"`)_ — `"BDT"`, `"USD"`, `"PHP"`, etc.
  - `useful_life_months` _(int, optional)_ — Custom depreciation lifespan in months
  - `purchase_id` _(int, optional)_ — Foreign key to `purchases.id`
  - `notes` _(string, optional)_ — Free-text notes

**Sample Request Body:**

```json
{
  "branch_id": 1,
  "category_id": 1,
  "name": "Dell Latitude 5540",
  "manufacturer": "Dell",
  "model": "Latitude 5540",
  "serial_number": "SN-POSTMAN-001",
  "condition_status": "good",
  "unit_cost": 125000.0,
  "currency": "BDT",
  "useful_life_months": 36,
  "notes": "Registered via Postman REST API"
}
```

**Sample Response (`201 Created`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:38:00+00:00",
  "data": {
    "id": 130,
    "asset_tag": "NSG-DHK-100032",
    "name": "Dell Latitude 5540",
    "manufacturer": "Dell",
    "model": "Latitude 5540",
    "serial_number": "SN-POSTMAN-001",
    "status": "available",
    "condition_status": "good",
    "unit_cost": "125000.00",
    "currency": "BDT"
  }
}
```

---

#### 4. `PATCH /assets/{id}` (or `PUT /assets/{id}`) — Update Existing Asset

Partially updates mutable attributes of an existing asset by numeric `id`.

- **Postman URL:** `{{base_url}}/assets/{{asset_id}}` (`.../assets/24`)
- **Required Scope:** `assets:write`
- **Allowed Roles:** `Super Admin`, `IT Administrator`
- **Updatable Fields:** `name`, `manufacturer`, `model`, `serial_number`, `condition_status`, `unit_cost`, `currency`, `purchase_id`, `notes`, `previous_asset_tag`, `useful_life_months`

**Sample Request Body:**

```json
{
  "name": "Lenevo Ideapad 3",
  "manufacturer": "Lenevo",
  "model": "Ideapad 3",
  "serial_number": "SN-DHK-100024",
  "condition_status": "good",
  "unit_cost": 82000.0,
  "currency": "BDT",
  "notes": "Updated specs via REST API"
}
```

---

### 6.3 Assignments & Custody (`/assignments`)

#### 1. `GET /assignments` — List Hardware Custody Records

Lists active or historical employee hardware assignments.

- **Postman URL:** `{{base_url}}/assignments?active_only=1&page=1&per_page=50`
- **Required Scope:** `assignments:read`
- **Query Parameters:**
  - `active_only` (`1` = currently assigned where `returned_at IS NULL`, `0` = all historical + active records; default `1`)
  - `page`, `per_page`

**Sample Response (`200 OK`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:40:00+00:00",
  "data": [
    {
      "id": 99,
      "asset_id": 8,
      "asset_tag": "NSG-DHK-100008",
      "asset_name": "ThinkPad",
      "manufacturer": "Lenevo",
      "model": null,
      "serial_number": "PC08C1S2",
      "employee_id": 54,
      "employee_code": "NSG-DHK-FL-002",
      "employee_name": "BD Application/Excel Test Device",
      "employee_email": null,
      "assigned_at": "2026-11-17",
      "returned_at": null,
      "condition_out": "good",
      "condition_in": null,
      "notes": null,
      "return_notes": null
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 50,
    "total": 97
  }
}
```

---

#### 2. `POST /assignments/assign` — Assign Asset(s) to Employee

Assigns one or more `available` assets to an `active` employee and transitions those assets to `status = 'assigned'`.

- **Postman URL:** `{{base_url}}/assignments/assign`
- **Required Scope:** `assignments:write`
- **Allowed Roles:** `Super Admin`, `IT Administrator`
- **Request Body Schema:**
  - `employee_id` _(int, required)_ — Target active employee ID (e.g., `1`)
  - `asset_ids` _(int[], required)_ — Array of available asset IDs (e.g., `[24]`); also accepts single `asset_id`
  - `assigned_at` _(date `YYYY-MM-DD`, optional, default today)_ — Assignment date
  - `condition_out` _(enum, optional, default `"good"`)_ — `"new"` | `"good"` | `"fair"` | `"damaged"`
  - `notes` _(string, optional)_ — Handover remarks

**Sample Request Body:**

```json
{
  "employee_id": 1,
  "asset_ids": [24],
  "assigned_at": "2026-11-29",
  "condition_out": "good",
  "notes": "Assigned via Postman REST API"
}
```

**Sample Response (`201 Created`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:42:00+00:00",
  "data": {
    "assigned_count": 1,
    "employee_id": 1,
    "asset_ids": [24]
  }
}
```

---

#### 3. `POST /assignments/return` — Return Assigned Asset to Inventory

Closes an active custody record (`returned_at = NOW()`, `condition_in`, `return_notes`, `received_by`), logs an audit entry, and updates the asset's status (`available` if `new`/`good`/`fair`, or `maintenance` if `damaged`).

- **Postman URL:** `{{base_url}}/assignments/return`
- **Required Scope:** `assignments:write`
- **Allowed Roles:** `Super Admin`, `IT Administrator`
- **Request Body Schema:**
  - `asset_id` _(int, required)_ — Currently assigned asset ID
  - `condition_in` _(enum, optional, default `"good"`)_ — `"new"` | `"good"` | `"fair"` | `"damaged"`
  - `return_notes` _(string, optional)_ — Return inspection remarks (also accepts `notes`)

**Sample Request Body:**

```json
{
  "asset_id": 24,
  "condition_in": "good",
  "return_notes": "Returned in working order via Postman REST API"
}
```

**Sample Response (`200 OK`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:43:15+00:00",
  "data": {
    "asset_id": 24,
    "assignment_id": 100,
    "new_status": "available"
  }
}
```

---

### 6.4 Employees, Branches & Departments (`/employees`, `/branches`, `/departments`)

#### 1. `GET /employees` — List Corporate Employees & Custodians

Returns paginated employee directory records with branch, department, manager hierarchy, and active assigned hardware count.

- **Postman URL:** `{{base_url}}/employees?status=active&page=1&per_page=50`
- **Required Scope:** `employees:read`
- **Optional Query Parameters:**
  - `status` (`active` | `inactive` | `terminated`)
  - `branch_id` (int)
  - `q` (string — searches `employee_code`, `name`, `email`)
  - `page`, `per_page`

---

#### 2. `GET /employees/{identifier}` — Get Single Employee + Assigned Hardware

Retrieves a single employee profile along with all currently assigned (`returned_at IS NULL`) hardware assets.

- **Postman URLs:**
  - By employee code: `{{base_url}}/employees/{{employee_code}}` (`.../employees/NSG-DHK-ACC-001`)
  - By numeric ID: `{{base_url}}/employees/{{employee_id}}` (`.../employees/1`)
  - By corporate email: `{{base_url}}/employees/zarina@noorinc.com`
- **Required Scope:** `employees:read`

**Sample Response (`200 OK`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:45:00+00:00",
  "data": {
    "id": 1,
    "employee_code": "NSG-DHK-ACC-001",
    "name": "Zarina Assaubayeva",
    "email": "zarina@noorinc.com",
    "phone": null,
    "department_id": 4,
    "branch_id": 2,
    "work_mode": "onsite",
    "job_title": "Accounting & Banking Manager",
    "is_manager": 1,
    "manager_id": null,
    "status": "active",
    "assigned_assets": []
  }
}
```

---

#### 3. `POST /employees` — Create New Employee Record

Registers a new employee in the directory and records an audit log entry. Automatically generates `employee_code` (`{PREFIX}-{BRANCH}-{DEPT}-{NNN}`) if omitted.

- **Postman URL:** `{{base_url}}/employees`
- **Required Scope:** `employees:write`
- **Allowed Roles:** `Super Admin`, `IT Administrator`
- **Request Body Schema:**
  - `name` _(string, required)_ — Full name
  - `employee_code` _(string, optional)_ — Custom unique code (auto-generated if omitted)
  - `email` _(string, optional)_ — Corporate email
  - `phone` _(string, optional)_ — Contact number
  - `branch_id` _(int, optional)_ — Foreign key to `branches.id`
  - `department_id` _(int, optional)_ — Foreign key to `departments.id`
  - `job_title` _(string, optional)_ — Role title
  - `work_mode` _(enum, optional, default `"wfh"`)_ — `"onsite"` | `"wfh"` | `"hybrid"`
  - `is_manager` _(0 | 1, optional, default `0`)_ — Manager flag
  - `manager_id` _(int, optional)_ — Reporting manager's `employees.id`

**Sample Request Body:**

```json
{
  "name": "Tariqul Islam",
  "email": "tariqul.api@noorstaffing.com",
  "phone": "+8801700000000",
  "branch_id": 1,
  "department_id": 1,
  "job_title": "Systems Engineer",
  "work_mode": "onsite",
  "is_manager": 0
}
```

---

#### 4. `GET /branches` — List Office Branches

Returns all configured corporate branches (`DHK`, `NYC`, `MNL`, etc.) including each branch's local `currency_code` (`BDT`, `USD`, `PHP`).

- **Postman URL:** `{{base_url}}/branches`
- **Required Scope:** `employees:read`

---

#### 5. `GET /departments` — List Organizational Departments

Returns all corporate departments (`IT Enterprise`, `Products Development`, `Sales`, `Accounting`, etc.).

- **Postman URL:** `{{base_url}}/departments`
- **Required Scope:** `employees:read`

---

### 6.5 Procurement, Quote Comparisons, Work Orders, Requisitions, Expenses & Categories

#### 1. `GET /purchases` & `POST /purchases` — List & Create Purchase Orders

Returns paginated purchase orders joined with branch, vendor details, and linked asset counts (`GET`), or creates a new Purchase Order (`POST`).

- **Postman URL:** `{{base_url}}/purchases?page=1&per_page=50`
- **Required Scope:** `procurement:read` (`GET`) / `procurement:write` (`POST`, `Super Admin` & `IT Administrator`)

**Sample `POST /purchases` Request Body:**

```json
{
  "branch_id": 1,
  "vendor_id": 3,
  "purchase_date": "2026-11-29",
  "total_amount": 257600.0,
  "currency": "BDT",
  "notes": "Created via Postman REST API"
}
```

---

#### 2. `GET /quote-proposals` & `GET /quote-proposals/{id}` — Vendor Quote Comparisons

Lists paginated multi-vendor Quote Comparison proposals (`{PREFIX}-RFQ-{YYYY}-0001`) or retrieves a single proposal with its categorized vendor quote options, structured Laptop specs, and management approval status.

- **Postman URLs:**
  - List all: `{{base_url}}/quote-proposals?page=1&per_page=50`
  - Single comparison matrix: `{{base_url}}/quote-proposals/2`
- **Required Scope:** `procurement:read`

---

#### 3. `GET /work-orders` & `GET /work-orders/{id}` — Vendor Work Orders

Lists paginated Vendor Work Orders (`{PREFIX}-WO-{YYYY}-0001`) or retrieves a single Work Order with its itemized line items, terms, and signatory metadata.

- **Postman URLs:**
  - List all: `{{base_url}}/work-orders?page=1&per_page=50`
  - Single work order: `{{base_url}}/work-orders/1`
- **Required Scope:** `procurement:read`

---

#### 4. `GET /requisitions` & `GET /requisitions/{id}` — Accounts Requisitions

Lists paginated multi-currency Accounts Requisition Forms (`{PREFIX}-REQ-{YYYY}-0001`) or retrieves a single requisition with its line items and local/HQ currency totals.

- **Postman URLs:**
  - List all: `{{base_url}}/requisitions?page=1&per_page=50`
  - Single requisition: `{{base_url}}/requisitions/1`
- **Required Scope:** `procurement:read`

---

#### 5. `GET /expenses` & `GET /expenses/{id}` — Expense Reimbursement Claims

Lists paginated Expense Reimbursement Claims (`{PREFIX}-EXP-{YYYY}-0001`) or retrieves a single claim with itemized receipts and local/HQ currency conversions.

- **Postman URLs:**
  - List all: `{{base_url}}/expenses?page=1&per_page=50`
  - Single expense claim: `{{base_url}}/expenses/1`
- **Required Scope:** `procurement:read`

---

#### 6. `GET /vendors` — List Approved Hardware Vendors

Returns all registered vendors (`Star Tech Ltd`, `Ryans Computers Ltd`, `Aim Computer & Communication System`, etc.).

- **Postman URL:** `{{base_url}}/vendors`
- **Required Scope:** `procurement:read`

---

#### 7. `GET /categories` — List Asset Categories

Returns all hardware categories with their numeric tag prefix codes (`1` = Laptop, `2` = Monitor, etc.).

- **Postman URL:** `{{base_url}}/categories`
- **Required Scope:** `assets:read`

---

### 6.6 Executive Reports & KPIs (`/reports/summary`)

#### `GET /reports/summary` — Fleet Counts & Financial Valuation Summary

Returns real-time hardware status counts, damaged hardware count, base currency, total acquisition cost, and depreciated fleet book value.

- **Postman URL:** `{{base_url}}/reports/summary`
- **Required Scope:** `reports:read`

**Sample Response (`200 OK`):**

```json
{
  "success": true,
  "request_id": "req_8f9a2b1c4d5e6f7a8b9c0d1e",
  "timestamp": "2026-11-29T10:50:00+00:00",
  "data": {
    "counts": {
      "total": 125,
      "available": 3,
      "assigned": 97,
      "maintenance": 0,
      "retired": 23,
      "missing": 0
    },
    "damaged_count": 23,
    "base_currency": "USD",
    "total_initial_cost": 13305.01,
    "total_fleet_value": 13305.01
  }
}
```

---

## 7. cURL Quick-Reference Examples

### Localhost (Windows Git Bash)

```bash
# 1. Public Health Check & OpenAPI Schema
curl -s http://localhost/nsg_asset/public/api/v1/health
curl -s http://localhost/nsg_asset/public/api/v1/openapi.json

# 2. Fetch Single Asset by Tag
curl -s -H "Authorization: Bearer nsg_live_YOUR_TOKEN" \
     -H "Accept: application/json" \
     http://localhost/nsg_asset/public/api/v1/assets/NSG-DHK-100001

# 3. Assign Asset #24 to Employee #1
curl -s -X POST http://localhost/nsg_asset/public/api/v1/assignments/assign \
     -H "Authorization: Bearer nsg_live_YOUR_TOKEN" \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"employee_id":1,"asset_ids":[24],"condition_out":"good","notes":"Assigned via cURL"}'

# 4. List Vendor Quote Comparisons
curl -s -H "Authorization: Bearer nsg_live_YOUR_TOKEN" \
     -H "Accept: application/json" \
     http://localhost/nsg_asset/public/api/v1/quote-proposals
```

### Production Server (AlmaLinux `192.168.68.133`)

```bash
# 1. Public Health Check (-k allows self-signed LAN certificate)
curl -sk [https://192.168.68.133/api/v1/health](https://192.168.68.133/api/v1/health)

# 2. Executive Fleet Summary
curl -sk -H "Authorization: Bearer nsg_live_YOUR_TOKEN" \
      -H "Accept: application/json" \
      [https://192.168.68.133/api/v1/reports/summary](https://192.168.68.133/api/v1/reports/summary)
```

---

## 8. Server Routing & Troubleshooting

### 8.1 Nginx Clean URL Routing on AlmaLinux

If `https://192.168.68.133/api/v1/health` returns an Nginx `404 Not Found` HTML page instead of JSON, ensure your Nginx `server {}` block routes `/api/` requests to `public/index.php`:

```nginx
location /api/ {
    try_files $uri $uri/ /index.php?$query_string;
}
```

Validate and reload Nginx after editing:

```bash
nginx -t && systemctl reload nginx
```

### 8.2 Apache Authorization Header on Localhost XAMPP

`public/.htaccess` includes `CGIPassAuth On` and a rewrite rule preserving `HTTP:Authorization` so PHP-CGI/FastCGI receives `Authorization: Bearer ...` cleanly without stripping it.

### 8.3 Common Integration Pitfalls

- **401 Unauthorized on Localhost after DB Restore:** API keys are stored in the `api_keys` table. If you restore a production database snapshot onto localhost, use the production `nsg_live_...` token (or generate a new key on localhost).
- **422 Validation Error on `POST /assets`:** Ensure you send `"name"` (required) and `"manufacturer"` (optional)—do not send `"brand"`.
- **422 API Exception on `POST /assignments/assign`:** Only assets with `status = 'available'` can be assigned. Check `GET /assets?status=available` first.
