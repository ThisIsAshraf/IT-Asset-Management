# Feature Matrix and Implementation Notes

| Feature | Included baseline |
|---|---|
| Login/password hashing | Yes |
| Dashboard metrics | Yes |
| Dynamic branch/category database | Schema and list views |
| Category-specific specifications | JSON field + common device fields |
| Global branch/category Asset ID | Yes, transactional counter |
| Asset register/search/detail | Yes |
| Employee directory | Schema and list view |
| Assignment and return | Yes |
| Transfer history | Database schema; UI workflow is extension point |
| QR label generation | Yes, requires Composer dependencies |
| Barcode printing | Label layout ready; barcode image generation not bundled |
| Daily inventory session | Yes |
| QR scanning | QR label links to authenticated asset detail; mobile camera scanner UI is extension point |
| Maintenance | Create/list baseline |
| Vendors/procurement | Schema; administration forms are extension points |
| Warranty tracking | Fields and schema; scheduled notification worker is extension point |
| Reports | Asset register preview |
| CSV export | Yes |
| PDF export | Yes |
| PDF labels | Browser print label; dedicated PDF label sheet is extension point |
| Audit log | Core mutation logging |
| Role foundation | Roles and route-level checks |
| Granular permissions | Schema foundation; enforce per action before production |
| Bulk Excel import | Not yet implemented |
| Email notifications | Not yet implemented |
| File upload UI | Schema and storage guidance; upload handler must be added before use |
| Depreciation | Not yet implemented |
| Employee clearance | Not yet implemented |
| Advanced report builder | Not yet implemented |

This matrix is deliberately transparent: the ZIP provides a runnable foundation and working core workflows, not a claim that every enterprise feature is production-complete. Complete the listed extension points and security review before operational rollout.
