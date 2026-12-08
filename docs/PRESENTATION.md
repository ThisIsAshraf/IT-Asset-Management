# NSG IT Asset Management System — Executive Demo Runsheet

**Duration:** 15–20 Minutes | **Presenter:** IT Administration | **Audience:** Executive Management

---

## Pre-Demo 2-Minute Setup

1. **Browser Window 1 (Admin):** Logged in as `Super Admin` on `?page=dashboard`.
2. **Browser Window 2 (Incognito):** Open and ready to paste/open the public employee e-signature link without affecting your admin session.
3. **Verify Test Assets:** Confirm a PO-linked Laptop (e.g., `NSG-DHK-100040`) and Monitor (e.g., `NSG-DHK-200021`) are ready, and clear any leftover draft test forms if needed.

---

## Live Walkthrough Sequence

| Step                               | Screen & Route                                                                          | Action & Talking Point                                                                                                                                                                                                                                                   | Time      |
| :--------------------------------- | :-------------------------------------------------------------------------------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :-------- |
| **1. Executive Pulse**             | **Dashboard** (`?page=dashboard`)<br>**Notifications** (`?page=notifications`)          | Open with total fleet value, active custody vs. available stock KPIs, and automated alerts for expiring warranties and overdue maintenance.                                                                                                                              | **2 min** |
| **2. Quote-to-PO Control**         | **Quote Comparisons** $\rightarrow$ **Work Orders** $\rightarrow$ **Procurement & POs** | Show how vendor quotes get approved online, converted into Work Orders and Purchase Orders, and automatically populate serialized hardware records.                                                                                                                      | **3 min** |
| **3. Asset Intelligence & Labels** | **All Assets** (`?page=assets`)<br>**Custom Label Studio**                              | Open a Laptop and a Monitor to demonstrate category-specific technical specs, automatic straight-line depreciation/net book value, and QR/barcode label printing.                                                                                                        | **2 min** |
| **4. Paperless E-Signature**       | **Custody / Assignments** $\rightarrow$ **Allocation Forms** (`?page=allocation-forms`) | **Hero Moment:** Select an employee; show how the form auto-populates category-aware specs (omitting CPU/RAM/Wi-Fi for monitors), supports CC/BCC & attachments, and emails an e-sign link. Open **Sign Link** in Window 2, sign, and download the SHA-256 verified PDF. | **4 min** |
| **5. Warranties & Floor Audits**   | **Warranties** (`?page=warranties`)<br>**Audit Sessions** (`?page=inventory`)           | Show **Auto-Fetch from POs** and the separated tabs (**Laptops [2y]**, **Charging Adapters [1y]**, **Monitors [3y]**, **Peripherals [1y]**), followed by QR barcode floor audit scanning.                                                                                | **3 min** |
| **6. Employee Offboarding**        | **IT Clearance** (`?page=clearance`)                                                    | Demonstrate batch-returning hardware for a departing employee and generating an instant **IT Asset Clearance Certificate**.                                                                                                                                              | **2 min** |
| **7. Finance & Governance**        | **Reports** (`?page=reports`)<br>**Audit Logs** & **Site Settings**                     | Export multi-currency (`USD`/`BDT`) PDF/CSV reports, show the immutable Audit Log, and finish in **Site Settings** (live A4 PDF template customizer, RBAC permissions, Super Admin-only delete locks, and automated backups).                                            | **3 min** |

---

## Executive Q&A Quick Reference

- **Data Security & Deletions:** All delete and purge operations across the entire application are strictly locked to `Super Admin` at both the UI and server router layers, with full user/IP audit trails.
- **E-Signature Validity:** Signed handover forms embed the employee's typed legal name, UTC timestamp, client IP address, and a tamper-evident **SHA-256 verification hash** directly on the PDF.
- **Financial & Multi-Currency Reporting:** PO-linked assets automatically calculate straight-line depreciation and book value, with live `USD`/`BDT` reporting and one-click PDF/CSV exports.
- **Zero-Developer Customization & Disaster Recovery:** Logos, PDF layouts, legal declarations, category warranty terms, and email signatures are editable via live previews in **Site Settings**, backed by scheduled database + attachment archives.
