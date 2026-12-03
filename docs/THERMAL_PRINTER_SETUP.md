# Universal Thermal & A4 Label Printer — Windows & Admin Setup Guide

This guide covers configuring all supported label sizes and enterprise printer brands (**Rongta, Xprinter, TSC, Zebra, Brother QL, DYMO, and A4 Laser/Inkjet**) on Windows workstations and matching the calibration defaults in **NSG IT Assets (`nsg_asset`)** so stickers print cleanly without edge clipping, blank-label skipping, or cross-label overflow.

---

## 1. Master Size Matrix: Windows Driver Values & Admin Panel Offsets

Most TSPL/ZPL Windows printer drivers display dimensions in **inches (`in`)** by default, whereas `nsg_asset` uses **millimeters (`mm`)**. Never type raw millimeter numbers into inch fields (for example, `3.00 in` = 76 mm, whereas `3 mm` = `0.12 in`).

| Label Preset / Roll Size                 | Metric (`W × H mm`)                | Windows Driver (`W × H in`) | Gap Height (`mm` / `in`)             | Admin `Left Offset` | Admin `Top Offset` | Recommended Use Case                                                       |
| :--------------------------------------- | :--------------------------------- | :-------------------------- | :----------------------------------- | :------------------ | :----------------- | :------------------------------------------------------------------------- |
| **60 × 40 mm Roll** _(Standard)_         | `60.0 × 40.0 mm`                   | **`2.36 in × 1.57 in`**     | `3.0 mm` / **`0.12 in`**             | **`3.0 mm`**        | **`2.5 mm`**       | Standard IT asset tags (QR + 1D Barcode + Serial #) for laptops & monitors |
| **50 × 30 mm Roll** _(Compact)_          | `50.0 × 30.0 mm`                   | **`1.97 in × 1.18 in`**     | `3.0 mm` / **`0.12 in`**             | **`2.5 mm`**        | **`2.0 mm`**       | Compact stickers for headsets, chargers, mice, keyboards, and phones       |
| **40 × 30 mm Roll** _(Mini)_             | `40.0 × 30.0 mm`                   | **`1.57 in × 1.18 in`**     | `3.0 mm` / **`0.12 in`**             | **`2.0 mm`**        | **`2.0 mm`**       | Small accessories, power adapters, cables, and docking stations            |
| **75 × 100 mm Roll** _(Large Tag)_       | `75.0 × 100.0 mm`                  | **`2.95 in × 3.94 in`**     | `3.0 mm` / **`0.12 in`**             | **`7.5 mm`**        | **`6.0 mm`**       | Large warehouse cartons, servers, network racks, and shipping assets       |
| **100 × 150 mm Roll** _(4×6")_           | `100.0 × 150.0 mm`                 | **`3.94 in × 5.91 in`**     | `3.0 mm` / **`0.12 in`**             | **`8.0 mm`**        | **`6.0 mm`**       | Logistics dispatch, pallet labels, and branch transfer boxes               |
| **57 × 32 mm Roll** _(DYMO 11354)_       | `57.0 × 32.0 mm`                   | **`2.24 in × 1.26 in`**     | Auto-detected                        | **`2.5 mm`**        | **`2.0 mm`**       | DYMO LabelWriter multi-purpose asset labels                                |
| **62 × 29 mm Roll** _(Brother DK-11209)_ | `62.0 × 29.0 mm`                   | **`2.44 in × 1.14 in`**     | Auto-detected                        | **`3.0 mm`**        | **`2.0 mm`**       | Brother QL die-cut small address/asset labels                              |
| **A4 Sheet (3×8 = 24 Stickers)**         | `64.0 × 34.0 mm` _(210×297 sheet)_ | **A4 (`8.27 × 11.69 in`)**  | Grid Gap: `2.5 mm`, Margin: `8.0 mm` | Auto (`2.6 mm`)     | Auto (`2.2 mm`)    | Office laser/inkjet printing on pre-cut 24-up A4 sticker sheets            |
| **A4 Sheet (4×10 = 40 Stickers)**        | `48.0 × 25.0 mm` _(210×297 sheet)_ | **A4 (`8.27 × 11.69 in`)**  | Grid Gap: `2.0 mm`, Margin: `8.0 mm` | Auto (`2.6 mm`)     | Auto (`2.2 mm`)    | Office laser/inkjet printing on pre-cut 40-up A4 sticker sheets            |

---

## 2. Admin Panel Configuration (`Site Settings` & `Label Print Studio`)

### A. Global System Defaults (`Site Settings → Label & Sticker Style`)

Navigate to **Data & Admin → Site Settings → Label & Sticker Style** (`?page=settings&tab=labels`) and configure your organization's default printer profile:

1. **Default Sticker Template:**
   - `2. Dual Hybrid Tag` — Best for **`60×40mm`**, **`75×100mm`**, and **`100×150mm`** (Bold asset tag header + left QR + device/serial info + bottom 1D barcode).
   - `1. Classic Enterprise Header` — Best for **`50×30mm`** and **`40×30mm`** compact tags.
   - `3. Square QR Property Tag` — Best for square **`45×45mm`** or **`50×50mm`** QR-only property tags.
2. **Default Batch Sheet Mode:** Select **`Thermal Label Printer (Roll)`** (or **`A4 Sticker Sheet (Grid)`** if a branch uses standard office laser printers).
3. **Roll Width (mm) & Roll Height (mm):** Enter the exact millimeter dimensions from **Section 1** (e.g., `60` × `40`, `50` × `30`, `40` × `30`, `75` × `100`, or `100` × `150`).
4. **Left Offset (mm) & Top Offset (mm):** Enter the safe-zone inner padding from **Section 1** so QR codes and barcodes never touch or clip against the sticker border.
5. Click **Save Label Settings**.

### B. Per-Job Switching (`Asset Label & Sticker Studio`)

When printing from any asset or batch report (`?page=label-sheet`), staff can switch sizes on the fly using the top toolbar (**Width**, **Height**, **Left / Top Pad (mm)**, or the quick **Presets** buttons) without changing global defaults.

---

## 3. Windows Driver Setup by Printer Brand (All Sizes)

Open **Windows Settings → Bluetooth & devices → Printers & scanners → [Your Printer] → Printing preferences** and apply your brand's settings using the exact `Width`, `Height`, and `Gap` values from **Section 1**.

### A. Rongta (RP400H / RP410 / RP420 — TSPL Driver)

1. **Page Setup → Stock → Edit (or New):**
   - **Name:** `USER` _(or create named stocks: `50x30mm`, `60x40mm`, `75x100mm`, `100x150mm`)_
   - **Type:** `Die-Cut Labels`
   - **Label Size (Width × Height):** Enter the exact inches for your active roll from **Section 1**:
     - `40 × 30 mm` → Width: **`1.57 in`**, Height: **`1.18 in`**
     - `50 × 30 mm` → Width: **`1.97 in`**, Height: **`1.18 in`**
     - `60 × 40 mm` → Width: **`2.36 in`**, Height: **`1.57 in`**
     - `75 × 100 mm` → Width: **`2.95 in`**, Height: **`3.94 in`**
     - `100 × 150 mm` → Width: **`3.94 in`**, Height: **`5.91 in`**
   - **Exposed Liner Widths:** Left `0.05 in`, Right `0.05 in`
2. **Stock tab:**
   - **Method:** `Direct Thermal` _(no ribbon)_ or `Thermal Transfer` _(with ribbon installed)_
   - **Type:** `Labels With Gaps`
   - **Gap Height:** **`0.12 in`** _(3.0 mm)_ | **Gap Offset:** **`0.00 in`**
   - **Post-Print Action:** `Tear Off` _(After Every Page)_
   - **Feed Offset:** **`0.00 in`** for `50×30` / `60×40` _(or **`0.20–0.30 in`** for `75×100` / `100×150` so the gap stops directly on the serrated tear bar)_
3. **Hardware Calibration:** Slide both orange paper guides snugly against the backing paper, close the lid, and **press and hold `FEED`** until the status LED flashes twice, then release.

### B. Xprinter (XP-420B / XP-460B / XP-365B / XP-370B — TSPL Driver)

1. **Page Setup tab:**
   - Click **New** under _Stock_ (or edit `USER`) and enter your active roll size (`40×30mm`, `50×30mm`, `60×40mm`, `75×100mm`, or `100×150mm` — convert to `in` using **Section 1** if the driver shows inches).
2. **Stock / Advanced tab:**
   - **Print Method:** `Direct Thermal` _(XP-420B / XP-365B / XP-370B are direct-thermal printers)_
   - **Media Type:** `Label with Gaps`
   - **Gap Height:** `3.0 mm` (**`0.12 in`**) | **Gap Offset:** `0.0 mm` (**`0.00 in`**)
   - **Post-Print Action:** `Tear Off`
3. **Hardware Calibration:** Open **Xprinter Diagnostic Tool** → click **Calibrate Sensor** (or power off, hold **FEED**, power on until the red/blue LED blinks, then release).

### C. TSC (TE200 / TE210 / TTP-244 Pro / DA210 — TSPL2 Driver)

1. **Page Setup tab:**
   - Click **Stock → New**, name the stock after your roll size (e.g., `60x40mm`, `50x30mm`, `75x100mm`), set **Type = `Die-Cut Labels`**, and enter **Width × Height** from **Section 1**.
2. **Stock tab:**
   - **Method:** `Direct Thermal` _(DA210)_ or `Thermal Transfer` _(TE200 / TE210 / TTP-244 with ribbon)_
   - **Type:** `Labels With Gaps` | **Gap Height:** **`0.12 in`** _(3.0 mm)_
   - **Post-Print Action:** `Tear Off` | **Feed Offset:** `0.00 in` _(or `0.20 in` to align tear bar)_
3. **Hardware Calibration:** With power ON, hold the **FEED** button until the LED blinks **amber/red 3 times** (Gap/Black Mark calibration), then release.

### D. Zebra (ZD220 / ZD230 / ZD421 / GK420d / GX430t — ZDesigner Driver)

1. **Page Setup tab:**
   - **Orientation:** `Portrait`
   - **Width & Height:** Enter the exact inches for your active roll from **Section 1** (`1.57×1.18 in`, `1.97×1.18 in`, `2.36×1.57 in`, `2.95×3.94 in`, or `3.94×5.91 in`).
   - **Unprintable Area:** Left `0.00 in`, Right `0.00 in`, Top `0.00 in`, Bottom `0.00 in`
2. **Advanced Setup / Media Settings tab:**
   - **Media Type:** `Thermal Direct` _(ZD220d / GK420d)_ or `Thermal Transfer` _(ZD220t / ZD230t with ribbon)_
   - **Tracking Mode:** `Web Sensing` _(for die-cut gap labels)_
   - **Operation Mode:** `Tear Off`
3. **Hardware Calibration:** Hold the **FEED** button until the status light flashes **twice** (2-flash media calibration), then release.

### E. Brother QL Series (QL-700 / QL-800 / QL-820NWB / QL-1100)

_Brother QL printers auto-detect proprietary DK drop-in roll widths (`29 mm`, `38 mm`, `50 mm`, `54 mm`, `62 mm`, `102 mm`)._

1. **Printing preferences → Basic tab:**
   - **Paper Size:** Select the installed DK roll SKU:
     - `DK-11209` (`62 × 29 mm`) → Set Admin Panel to **Width `62` mm, Height `29` mm, Left `3.0` mm, Top `2.0` mm**.
     - `DK-11201` (`29 × 90 mm`) → Set Admin Panel to **Width `90` mm, Height `29` mm, Left `3.5` mm, Top `2.0` mm**.
     - `DK-22205` (`62 mm` continuous tape) → Set **Length = `40.0 mm`** in driver and **Width `62` mm, Height `40` mm** in Admin Panel.
   - **Options:** Check **Auto Cut** (`Cut Every 1 Label`) — Brother QL models include a built-in motorized cutter blade.

### F. DYMO LabelWriter (450 / 4XL / 550 / 5XL)

1. **Printing preferences → Advanced:**
   - Select the loaded DYMO SKU:
     - `11354 Multi-Purpose (57 × 32 mm)` → Set Admin Panel to **Width `57` mm, Height `32` mm, Left `2.5` mm, Top `2.0` mm**.
     - `30252 Address (28 × 89 mm)` → Set Admin Panel to **Width `89` mm, Height `28` mm, Left `3.5` mm, Top `2.0` mm**.
     - `1744907 Shipping (104 × 159 mm)` → Set Admin Panel to **Width `104` mm, Height `159` mm, Left `8.0` mm, Top `6.0` mm**.
   - **Print Quality:** Select **`Barcode and Graphics`** (300 DPI) for sharp QR code edges.

### G. Standard Office Laser / Inkjet Printers (A4 Sticker Sheets)

1. **Printing preferences:** Set **Paper Size = `A4` (`210 × 297 mm`)**, **Quality = `Normal` or `High`**.
2. **Label Print Studio:** Select **Printer / Paper Type = `A4 Grid Sheet`** and click either **`A4 (3×8 = 24)`** (`64×34mm`) or **`A4 (4×10 = 40)`** (`48×25mm`).

---

## 4. Universal Browser Print Dialog Checklist (Chrome / Edge / Firefox)

When clicking **Print Now** in **Asset Label & Sticker Studio** on a workstation for the first time, verify these five settings:

1. **Destination:** Select your thermal label printer (or A4 office printer).
2. **Paper size:** Select `USER` / the exact custom label stock (`40×30`, `50×30`, `60×40`, `75×100`, `100×150`) — or `A4` for A4 sticker sheets.
3. **Scale:** **`100%`** _(never use "Fit to page width" or "Shrink to fit")_.
4. **Margins:** **`None`** _(all safe-zone margins are controlled by `nsg_asset` Admin Panel offsets)_.
5. **Headers and footers:** **Unchecked / Off** _(prevents browser URL/date text from pushing the bottom barcode onto the next label)_.

---

## 5. Universal Troubleshooting Matrix

| Symptom                                                            | Root Cause                                                                                                                                                                       | Universal Fix                                                                                                                                                                                 |
| :----------------------------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Skips 1–2 blank labels or splits one sticker across two labels** | `Gap Height` was entered in millimeters instead of inches (e.g., `3.00 in` instead of `0.12 in`), or the gap sensor was not recalibrated after changing roll sizes.              | Set **Gap Height = `0.12 in` (`3.0 mm`)** and **Tracking/Type = `Labels With Gaps` / `Web Sensing`**, then run the printer's **FEED** button calibration sequence.                            |
| **Left edge of QR code or barcode is clipped**                     | Roll guides have side-to-side play, or the print head starts 2–3 mm inside the liner edge.                                                                                       | Slide both adjustable paper guides snugly against the backing paper without bending it, and increase **Left Offset (mm)** in **Site Settings → Label & Sticker Style** by `1.5–2.0 mm`.       |
| **Printer does not auto-cut after printing**                       | Most desktop barcode printers (Rongta RP400H, Xprinter XP-420B, TSC TE200, Zebra ZD220) use a manual serrated tear bar rather than a motorized cutter blade (unlike Brother QL). | Set **Post-Print Action / Operation Mode = `Tear Off`** and adjust **Feed Offset** (`0.15–0.35 in`) so the gap stops directly on the tear bar, then tear upward/diagonally.                   |
| **Labels feed out completely blank**                               | Roll is loaded upside-down, or **Method** is set to `Thermal Transfer` without an ink ribbon installed.                                                                          | Scratch the label surface with a fingernail — if it leaves a dark mark, it is **Direct Thermal** paper; set **Method = `Direct Thermal`** and ensure the printable side faces the print head. |
| **QR code scans slowly or looks fuzzy**                            | Browser print scale is not `100%`, or driver dithering/halftone is enabled.                                                                                                      | Set browser **Scale = `100%`** and set driver **Graphics / Dithering** to **`None` (1-bit Black & White / Barcode & Graphics)**.                                                              |
