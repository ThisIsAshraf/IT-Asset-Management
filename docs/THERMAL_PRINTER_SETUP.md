# Rongta RP400H Thermal Label Printer — Windows & Admin Setup Guide

This guide covers configuring the **Rongta RP400H (TSPL 203 DPI)** thermal label printer on Windows workstations and matching the calibration defaults in **NSG IT Assets (`nsg_asset`)** so stickers print without clipping, blank-label skipping, or cross-label overflow.

---

## 1. Quick Reference: Windows Driver Settings by Roll Size

Open **Windows Settings → Bluetooth & devices → Printers & scanners → RONGTA RP400H(TSPL 203DPI) → Printing preferences**.

> **Important:** The Rongta TSPL Windows driver displays measurements in **inches (`in`)** by default. Do not type millimeter numbers directly into inch fields (for example, `3.00 in` = 76 mm, whereas `3 mm` = `0.12 in`).

| Driver Tab & Setting                           | 60 × 40 mm Roll _(Recommended — Bybsa BYB-23034)_     | 75 × 100 mm Roll _(Large Tag)_                            | 50 × 30 mm Roll _(Compact)_              |
| :--------------------------------------------- | :---------------------------------------------------- | :-------------------------------------------------------- | :--------------------------------------- |
| **Page Setup → Stock → Name**                  | `USER` _(or `60x40mm`)_                               | `USER` _(or `75x100mm`)_                                  | `USER` _(or `50x30mm`)_                  |
| **Page Setup → Stock → Type**                  | `Die-Cut Labels`                                      | `Die-Cut Labels`                                          | `Die-Cut Labels`                         |
| **Page Setup → Label Size → Width**            | **`2.36 in`** _(60.0 mm)_                             | **`2.95 in`** _(75.0 mm)_                                 | **`1.97 in`** _(50.0 mm)_                |
| **Page Setup → Label Size → Height**           | **`1.57 in`** _(40.0 mm)_                             | **`3.94 in`** _(100.0 mm)_                                | **`1.18 in`** _(30.0 mm)_                |
| **Page Setup → Exposed Liner (Left / Right)**  | `0.05 in` / `0.05 in`                                 | `0.05 in` / `0.05 in`                                     | `0.05 in` / `0.05 in`                    |
| **Stock → Media Settings → Method**            | **`Direct Thermal`** _(No ribbon)_                    | `Thermal Transfer` _(With ribbon)_ or `Direct Thermal`    | `Direct Thermal` _(or Thermal Transfer)_ |
| **Stock → Media Settings → Type**              | `Labels With Gaps`                                    | `Labels With Gaps`                                        | `Labels With Gaps`                       |
| **Stock → Media Settings → Gap Height**        | **`0.12 in`** _(3.0 mm)_                              | **`0.12 in`** _(3.0 mm)_                                  | **`0.12 in`** _(3.0 mm)_                 |
| **Stock → Media Settings → Gap Offset**        | **`0.00 in`**                                         | **`0.00 in`**                                             | **`0.00 in`**                            |
| **Stock → Media Handling → Post-Print Action** | `Tear Off` _(After Every Page)_                       | `Tear Off` _(After Every Page)_                           | `Tear Off` _(After Every Page)_          |
| **Stock → Media Handling → Feed Offset**       | **`0.00 in`** _(or `0.15–0.25 in` to align tear bar)_ | **`0.25 in`** _(adjust `0.15–0.35 in` to align tear bar)_ | **`0.00 in`** _(or `0.15–0.25 in`)_      |

---

## 2. Admin Panel Calibration Defaults (`Site Settings`)

Configure global defaults once in **Site Settings → Label & Sticker Style** (`?page=settings&tab=labels`) so every branch workstation opens **Label Print Studio** with the right roll dimensions and safe-zone inner margins:

| Admin Setting                | 60 × 40 mm Preset              | 75 × 100 mm Preset             | 50 × 30 mm Preset                           |
| :--------------------------- | :----------------------------- | :----------------------------- | :------------------------------------------ |
| **Default Sticker Template** | `2. Dual Hybrid Tag`           | `2. Dual Hybrid Tag`           | `1. Classic Enterprise` or `2. Dual Hybrid` |
| **Default Batch Sheet Mode** | `Thermal Label Printer (Roll)` | `Thermal Label Printer (Roll)` | `Thermal Label Printer (Roll)`              |
| **Roll Width (mm)**          | `60`                           | `75`                           | `50`                                        |
| **Roll Height (mm)**         | `40`                           | `100`                          | `30`                                        |
| **Left Offset (mm)**         | `3.0`                          | `7.5`                          | `2.5`                                       |
| **Top Offset (mm)**          | `2.5`                          | `6.0`                          | `2.0`                                       |

---

## 3. Physical Hardware Setup & Gap Sensor Calibration

1. **Load the Roll & Ribbon:**
   - Open the top cover of the Rongta RP400H and place the label roll on the spindle (use a **500-label roll** max so the outer diameter stays under the `127 mm / 5"` cover limit).
   - If using **Direct Thermal** labels (e.g., Bybsa `BYB-23034`), remove any ink ribbon. If using **Thermal Transfer** labels, ensure the ink ribbon is installed flat without wrinkles.
2. **Center the Orange Side Guides:**
   - Slide the left and right adjustable guides firmly against both edges of the backing paper without bending or curling the liner, then push the lid down until both latches click.
3. **Calibrate the Label Gap Sensor:**
   - With the printer powered on, **press and hold the `FEED` button** until the status LED flashes twice (about 3 seconds), then release.
   - The printer will feed 2–3 labels automatically to detect the exact label height and `3 mm` gap.
   - **Verify:** Press `FEED` once briefly — exactly **one** label advances and stops with the gap resting directly on the serrated tear bar.

---

## 4. Browser Print Dialog Checklist (Firefox / Chrome / Edge)

When clicking **Print Now** in **Asset Label & Sticker Studio** on a new PC for the first time, verify these settings in the browser print dialog:

- **Destination:** `RONGTA RP400H(TSPL 203DPI)`
- **Paper size:** `USER` _(or the custom stock name created in Step 1)_
- **Scale:** `100%` _(never use "Fit to page width")_
- **Margins:** `None`
- **Print headers and footers:** **Unchecked / Off** _(prevents browser URL/date headers from pushing the bottom barcode onto the next label)_

---

## 5. Troubleshooting Quick Fixes

| Symptom                                                                     | Cause                                                                                                                  | Fix                                                                                                                                                            |
| :-------------------------------------------------------------------------- | :--------------------------------------------------------------------------------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Printer skips huge blank spaces or splits one sticker across two labels** | `Gap Height` is set to `3.00 in` instead of `0.12 in`, or the gap sensor was not calibrated after changing roll sizes. | Set **Gap Height = `0.12 in`** in **Printing preferences → Stock**, then hold **FEED** until the LED flashes twice.                                            |
| **Left side of QR code or barcode is clipped**                              | Roll guides have side-to-side play, or `Left Offset` is too small for the print head margin.                           | Snug the orange guides against the backing paper and increase **Left Offset (mm)** in **Site Settings → Label & Sticker Style** by `1.5–2.0 mm`.               |
| **Printer does not auto-cut the paper**                                     | The Rongta RP400H does not have a motorized cutter blade; it uses a manual serrated tear bar.                          | Keep **Post-Print Action = `Tear Off`** and adjust **Feed Offset** (`0.15–0.35 in`) until the gap rests directly on the tear bar, then tear upward/diagonally. |
| **Labels print completely blank**                                           | Roll is loaded upside-down, or **Method** is set to `Thermal Transfer` without a ribbon installed.                     | Confirm thermal side faces up (scratch test leaves a dark mark on Direct Thermal paper) and set **Method = `Direct Thermal`**.                                 |
