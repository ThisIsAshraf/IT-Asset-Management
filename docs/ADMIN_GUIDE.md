# Administrator Guidelines

## 1. Asset ID policy
Use `NSG-{BRANCH}-{CATEGORY}{SEQUENCE}`. Example `NSG-DHK-100001`.
- Branch codes should be short, unique, uppercase and stable (DHK, NYC, MNL, MUM, LIM, BOG).
- Category codes are centrally controlled numeric codes.
- Sequence is 5 digits, starts at 00001 for each branch/category pair.
- Never change an assigned asset tag, branch code, or category code after assets exist.
- Never recycle a tag, even if an asset is disposed or deleted.
- Moving an asset does not rewrite its original tag. Keep current location in the asset record.
- The asset counter table must be updated only through the transactional allocator.

## 2. Suggested initial branch codes
| Country | City/branch | Suggested code |
|---|---|---|
| Bangladesh | Dhaka | DHK |
| USA | New York | NYC |
| Philippines | Manila | MNL |
| India | Mumbai | MUM |
| Peru | Lima | LIM |
| Colombia | Bogotá | BOG |

Confirm codes with NSG before importing data. These are suggestions, not an assertion of the actual office list.

## 3. Category code policy
The seed list is a starting proposal. Reserve code 0 for miscellaneous assets. Do not change or reuse codes already used by registered assets. For more than 10 categories, redesign the format to use a two-character category code before issuing assets; do not silently expand the current format.

## 4. Daily inventory procedure
1. Create a session for a branch and date.
2. Scan the QR code or search by Asset ID.
3. Confirm device physically exists.
4. Confirm employee and actual location.
5. Record condition and discrepancy.
6. Reconcile missing or mismatched items with the branch owner.
7. Complete the session and export PDF/CSV evidence.
8. Preserve notes and audit history.

## 5. Asset registration
1. Confirm branch and category are correct.
2. Search serial number to avoid duplicates.
3. Enter manufacturer, model, serial, purchase date, cost, vendor and warranty.
4. Record condition and attach supporting invoice/photographs (upload UI extension required).
5. Print and attach the QR label.
6. Assign only after the asset is physically received and checked.

## 6. Assignment and return
- Record the employee, date, condition and accessories.
- Obtain employee acknowledgement using NSG's approved process.
- On return, record condition and any missing accessories.
- Never delete historical assignment rows.

## 7. Reporting
Export the asset register to CSV for spreadsheet workflows and PDF for fixed-layout reporting. Always filter by branch, category, status and date before sharing reports. Avoid sending personal employee data to recipients who do not need it.

## 8. Security and operations
- Individual named user accounts only.
- Strong passwords and least-privilege roles.
- HTTPS in production.
- Restrict public access to internal inventory.
- Daily database backup and regular restore tests.
- Keep software dependencies patched.
- Do not store passwords, API keys or sensitive employee data in notes.
- Follow applicable privacy and retention requirements in each operating country.
