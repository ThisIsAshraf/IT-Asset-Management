# Universal Thermal Label Printer — Windows & Admin Setup Guide

This guide covers configuring the most common enterprise desktop thermal label printers (**Rongta, Xprinter, TSC, Zebra, Brother QL, and DYMO**) on Windows workstations and matching the calibration defaults in **NSG IT Assets (`nsg_asset`)** so stickers print without clipping, blank-label skipping, or cross-label overflow.

---

## 1. Universal Dimension Conversion Table (Millimeters ↔ Inches)

Most TSPL/ZPL Windows printer drivers display dimensions in **inches (`in`)** by default, whereas `nsg_asset` uses **millimeters (`mm`)**. Never enter raw millimeter numbers into inch fields (for example, `3.00 in` = 76 mm, whereas `3 mm` = `0.12 in`).

| Roll Preset Name                             | Metric (`mm`)     | Driver Inches (`in`)    | Typical Use Case                                                                        |
| :------------------------------------------- | :---------------- | :---------------------- | :-------------------------------------------------------------------------------------- |
| **60 × 40 mm Roll** _(Standard Recommended)_ | `60.0 × 40.0 mm`  | **`2.36 in × 1.57 in`** | Standard IT asset tags (QR + 1D Barcode + Serial #) for laptops, monitors, and desktops |
| **50 × 30 mm Roll** _(Compact)_              | `50.0 × 30.0 mm`  | **`1.97 in × 1.18 in`** | Compact stickers for chargers, headsets, mice, keyboards, and mobile devices            |
| **75 × 100 mm Roll** _(Large Tag)_           | `75.0 × 100.0 mm` | **`2.95 in × 3.94 in`** | Large warehouse boxes, servers, network racks, and shipping assets                      |
| **Standard Label Gap**                       | `3.0 mm`          | **`0.12 in`**           | Perforated/transparent gap between die-cut stickers                                     |

---

## 2. Admin Panel Calibration Defaults (`Site Settings`)

Configure global defaults once in **Site Settings → Label & Sticker Style** (`?page=settings&tab=labels`) so every branch workstation opens **Label Print Studio** with the right roll dimensions and safe-zone inner margins automatically:

| Admin Setting                | 60 × 40 mm Preset              | 50 × 30 mm Preset                           | 75 × 100 mm Preset             |
| :--------------------------- | :----------------------------- | :------------------------------------------ | :----------------------------- |
| **Default Sticker Template** | `2. Dual Hybrid Tag`           | `1. Classic Enterprise` or `2. Dual Hybrid` | `2. Dual Hybrid Tag`           |
| **Default Batch Sheet Mode** | `Thermal Label Printer (Roll)` | `Thermal Label Printer (Roll)`              | `Thermal Label Printer (Roll)` |
| **Roll Width (mm)**          | `60`                           | `50`                                        | `75`                           |
| **Roll Height (mm)**         | `40`                           | `30`                                        | `100`                          |
| **Left Offset (mm)**         | `3.0`                          | `2.5`                                       | `7.5`                          |
| **Top Offset (mm)**          | `2.5`                          | `2.0`                                       | `6.0`                          |

---

## 3. Windows Driver Setup by Printer Brand

Open **Windows Settings → Bluetooth & devices → Printers & scanners → [Your Printer] → Printing preferences** and apply the settings for your hardware model below:

### A. Rongta (RP400H / RP410 / RP420 — TSPL Driver)

1. **Page Setup → Stock → Edit (or New):**
   - **Name:** `USER` _(or `60x40mm`)_ | **Type:** `Die-Cut Labels`
   - **Width:** `2.36 in` _(60 mm)_ | **Height:** `1.57 in` _(40 mm)_
   - **Exposed Liner Widths:** Left `0.05 in`, Right `0.05 in`
2. **Stock tab:**
   - **Method:** `Direct Thermal` _(no ribbon, e.g., Bybsa BYB-23034)_ or `Thermal Transfer` _(with ribbon)_
   - **Type:** `Labels With Gaps`
   - **Gap Height:** `0.12 in` _(3.0 mm)_ | **Gap Offset:** `0.00 in`
   - **Post-Print Action:** `Tear Off` _(After Every Page)_
   - **Feed Offset:** `0.00 in` _(increase to `0.15–0.25 in` if the gap stops inside the slot before the tear bar)_
3. **Hardware Calibration:** Hold the **FEED** button until the LED flashes twice, then release.

### B. Xprinter (XP-420B / XP-460B / XP-365B / XP-370B — TSPL Driver)

1. **Page Setup tab:**
   - Click **New** under _Stock_ (or edit `USER`), set **Width = `60.0 mm`** (`2.36 in`) and **Height = `40.0 mm`** (`1.57 in`).
2. **Stock / Advanced tab:**
   - **Media Type:** `Label with Gaps`
   - **Gap Height:** `3.0 mm` (`0.12 in`) | **Gap Offset:** `0.0 mm`
   - **Print Method:** `Direct Thermal` _(XP-420B/365B are direct-thermal only)_
   - **Post-Print Action:** `Tear Off`
3. **Hardware Calibration:** Open **Xprinter Diagnostic Tool** → click **Calibrate Sensor** (or power off, hold **FEED**, power on until red/blue LED blinks, then release).

### C. TSC (TE200 / TE210 / TTP-244 Pro / DA210 — TSPL2 Driver)

1. **Page Setup tab:**
   - Select **Stock → New**, name it `Asset_60x40`, set **Type = `Die-Cut Labels`**, **Width = `2.36 in`** (`60 mm`), **Height = `1.57 in`** (`40 mm`).
2. **Stock tab:**
   - **Method:** `Direct Thermal` _(DA210)_ or `Thermal Transfer` _(TE200/TTP-244 with ribbon)_
   - **Type:** `Labels With Gaps` | **Gap Height:** `0.12 in` (`3.0 mm`)
   - **Post-Print Action:** `Tear Off` | **Feed Offset:** `0.00 in`
3. **Hardware Calibration:** With power ON, press and hold the **FEED** button until the LED blinks **amber/red 3 times** (Gap/Black Mark calibration), then release.

### D. Zebra (ZD220 / ZD230 / ZD421 / GK420d / GX430t — ZDesigner Driver)

1. **Page Setup tab:**
   - **Orientation:** `Portrait`
   - **Width:** `2.36 in` (`60.0 mm`) | **Height:** `1.57 in` (`40.0 mm`)
   - **Unprintable Area:** Left `0.00 in`, Right `0.00 in`, Top `0.00 in`, Bottom `0.00 in`
2. **Advanced Setup / Media Settings tab:**
   - **Media Type:** `Thermal Direct` _(ZD220d/GK420d)_ or `Thermal Transfer` _(ZD220t/ZD230t with ribbon)_
   - **Tracking Mode:** `Web Sensing` _(for die-cut gap labels)_
   - **Operation Mode:** `Tear Off`
3. **Hardware Calibration:** Hold the **FEED** button until the status light flashes **twice** (2-flash media calibration), then release.

### E. Brother QL Series (QL-700 / QL-800 / QL-820NWB / QL-1100)

_Note: Brother QL printers use proprietary DK drop-in rolls with auto-detected widths (`29 mm`, `38 mm`, `50 mm`, `54 mm`, `62 mm`)._

1. **Printing preferences → Basic tab:**
   - **Paper Size:** Select the installed DK roll width (e.g., `62mm` continuous `DK-22205` or `62mm × 29mm` die-cut `DK-11209`).
   - **Length:** Set to `40.0 mm` (`1.57 in`) if using a continuous `62 mm` tape roll.
   - **Options:** Check **Auto Cut** (`Cut Every 1 Label`) — Brother QL models include a built-in automatic cutter blade.
2. **Matching Admin Panel Setting:**
   - Set **Roll Width = `62` mm**, **Roll Height = `40` mm** (or `29` mm for DK-11209), **Left Offset = `3.0` mm**, **Top Offset = `2.0` mm**.

### F. DYMO LabelWriter (450 / 4XL / 550 / 5XL)

1. **Printing preferences → Advanced:**
   - Select the loaded DYMO label SKU (e.g., `30252 Address 1-1/8" × 3-1/2"` or `11354 Multi-Purpose 57mm × 32mm`).
   - **Print Quality:** `Barcode and Graphics` (300 DPI — prevents blurry QR codes).
2. **Matching Admin Panel Setting:**
   - Set **Roll Width = `57` mm**, **Roll Height = `32` mm** (for SKU 11354), **Left Offset = `2.5` mm**, **Top Offset = `2.0` mm**.

---

## 4. Universal Browser Print Dialog Checklist (Chrome / Edge / Firefox)

When clicking **Print Now** in **Asset Label & Sticker Studio** on a new workstation for the first time, verify these five settings:

1. **Destination:** Select your thermal label printer (not "Save as PDF" or an A4 office printer).
2. **Paper size:** Select `USER` or the exact custom label stock (`60×40mm` / `2.36 × 1.57 in`).
3. **Scale:** **`100%`** _(never use "Fit to page width" or "Shrink to fit")_.
4. **Margins:** **`None`** _(all page margins are controlled by `nsg_asset` Admin Panel offsets)_.
5. **Headers and footers:** **Unchecked / Off** _(prevents browser URL/timestamp text from pushing the bottom barcode onto the next label)_.

---

## 5. Universal Troubleshooting Matrix

| Symptom                                                            | Root Cause                                                                                                                                                                   | Universal Fix                                                                                                                                                                                 |
| :----------------------------------------------------------------- | :--------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Skips 1–2 blank labels or splits one sticker across two labels** | `Gap Height` is entered in millimeters instead of inches (e.g., `3.00 in` instead of `0.12 in`), or the gap sensor was not calibrated after loading a new roll size.         | Set **Gap Height = `0.12 in` (`3.0 mm`)** and **Tracking/Type = `Labels With Gaps` / `Web Sensing`**, then run the printer's **FEED** button calibration sequence.                            |
| **Left edge of QR code or barcode is clipped**                     | Roll guides have side-to-side play, or print head starts 2–3 mm inside the liner edge.                                                                                       | Slide both adjustable paper guides snugly against the backing paper without bending it, and increase **Left Offset (mm)** in **Site Settings → Label & Sticker Style** by `1.5–2.0 mm`.       |
| **Printer does not auto-cut after printing**                       | Most desktop barcode printers (Rongta RP400H, Xprinter XP-420B, TSC TE200, Zebra ZD220) use a manual serrated tear bar rather than an auto-cutter blade (unlike Brother QL). | Set **Post-Print Action / Operation Mode = `Tear Off`** and adjust **Feed Offset** (`0.15–0.35 in`) so the gap stops directly on the tear bar, then tear upward/diagonally.                   |
| **Labels feed out completely blank**                               | Roll is loaded upside-down, or **Method** is set to `Thermal Transfer` without an ink ribbon installed.                                                                      | Scratch the label surface with a fingernail — if it leaves a dark mark, it is **Direct Thermal** paper; set **Method = `Direct Thermal`** and ensure the printable side faces the print head. |
| **QR code scans slowly or looks fuzzy**                            | Browser print scale is not `100%`, or driver dithering/halftone is enabled.                                                                                                  | Set browser **Scale = `100%`** and set driver **Graphics / Dithering** to **`None` (1-bit Black & White / Barcode & Graphics)**.                                                              |
