# ADR 044 — Remove the Company settings page

- **Status:** Accepted (2026-12-04, owner request: "the company is OmniProduct, no need to edit it")
- **Amends:** spec 06 §2 (Settings pages: the **Company** tab)

## Context

Settings exposed a **Company** tab for the legal name, trade name, address, TIN, contacts, receipt header and
footer, and the company logo. The product is single-tenant and the company is fixed as **OmniProduct**, so no
account holder needs to change those values. The tab also carried the only frontend use of the company logo
upload, which added a form, a file picker and a separate upload endpoint to maintain.

Receipts and payslips still read the company values from the settings store (`company.legal_name`,
`company.address`, `company.tin`, and the receipt header and footer).

## Decision

1. **Remove the Company tab from Settings.** The settings page now opens on **Regional**, and the Settings
   navigation entry points at `/admin/settings/regional`.
2. **Remove the company form's dedicated frontend code**, including the logo field and its upload UI. A stale
   `/admin/settings/company` link shows the existing "Settings not found" state and links to Regional.
3. **Keep the stored company values and their schema definitions.** They are read by the sales receipt and the
   payslip, and written by the staging demo seeder and the logo pipeline. The backend behaviour is otherwise
   unchanged.
4. **Keep the Regional, Security, Privacy, POS and Payroll tabs** as they were. Reading settings still needs
   `settings.read`; changing them still needs `settings.manage` and re-authentication.

## Consequences

- The company identity can no longer be changed from the app. A future change needs a code or data migration,
  not a settings edit.
- The company logo has no management UI. Existing logo objects and the public download remain for compatibility.
- The settings page is smaller and has one less group to load, and its labels no longer include unused company
  fields.
