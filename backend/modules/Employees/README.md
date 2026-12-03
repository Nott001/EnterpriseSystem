# Employees module

- **Owns:** Employee records, departments, positions, photos.
- **Tables:** `hr_` (`hr_departments`, `hr_positions`, `hr_employee_sequences`, `hr_employees`). `app_rw` has no DELETE on any of them: records are archived, units deactivated.
- **Built in spec:** 07. Decisions: ADR 028.
- **Published contracts:** `EmployeeDirectory` (`find`, `search`, `payDefaults`, `activeInPayrollGroup`), `EmployeeSummary`, `PayDefaults`, and the events `EmployeeRegistered`, `EmployeeUpdated` and `EmployeeArchived` (published after commit). The module also binds Identity's `EmployeeLookup` (directory fields only), so user accounts can link to employees.
- **Endpoints:** `/employees` (list, register; the CSV export is the Reporting pipeline's `employees.directory`, read through `Contracts/EmployeeExportRows`), `/employees/{id}` (read, PATCH with If-Match, `reveal`, `timeline`, `photo`, `archive`, `reinstate`), `/departments` and `/positions`. Guards and step-up are in `Http/routes.php` and `docs/openapi.yaml`.
- **Sensitive data:** `Infrastructure/Persistence/EmployeeSensitiveData` is the only class that touches ciphertexts (AES-256-GCM) and the SSS and TIN blind indexes. GET responses always mask sensitive fields; `POST /employees/{id}/reveal` returns them after re-auth and audits the field names only. Field classes live in `Application/EmployeeFields` and are checked against `docs/privacy/data-inventory.md` by a test.
- **Settings:** `employees.number_pattern` (default `EMP-{YYYY}-{seq:4}`) and `employees.min_hire_age` (default 18).
- **Frontend:** `frontend/src/modules/people/` (list, profile, form, departments and positions); the employee picker is in `modules/admin-users/employee-picker.js`.

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
