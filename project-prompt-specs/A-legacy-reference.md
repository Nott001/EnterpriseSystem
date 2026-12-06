# A — Legacy Reference (old C# WinForms app)

> Reference only. It records what the old app (`Data_Structure/Lesson1`, .NET
> Framework 4.7.2 + SQL Server) did, so the new system reproduces its intended
> behavior and avoids its mistakes. **Where this appendix and a spec disagree,
> the spec wins.**

## 1. What the old app had

| Old form | What it did | New home |
|---|---|---|
| `login_page` | Username/password check, routing by account type (Administrator, Cashier1, Cashier2, HR Staff, Accounting Staff, IT Staff) | Spec 05 (Administrator → Super Admin or Administrator; IT Staff → Administrator; HR Staff → HR; Accounting Staff → Accounting; Cashier1/2 → Cashier, with the terminal from terminal assignment) |
| `Main_form` | MDI admin window with menus to every module | Spec 06 shell |
| `POS1_shortened` | 20 DB-driven items per POS ID; discount radio buttons (Senior 30%, Regular 10%, Employee 15%, None); cash keypad; running totals; save sale; receipt | Specs 08–09 |
| `POS2_shortened` | 2 fixed bundles (₱1,000 − ₱200; ₱1,299 − ₱194.85) + 20 DB items; order list; total bills; change | Specs 08–09 |
| `POS_Admin` | Edit names/prices/pictures per POS ID (`pos_nameTbl`, `pos_priceTbl`, `pos_picTbl`, 20 fixed columns each) | Spec 08 (normalized, unlimited) |
| `Employee_registration` | Employee master with personal, address, education and employment data | Spec 07 |
| `Payroll_shortened` + `Payroll_helper_class` | Semi-monthly payroll: hours × rate (basic, honorarium, other), PhilHealth/SSS/Pag-IBIG/tax, loans, net, payslip preview | Spec 10 (`LEGACY_2019` rule set) |
| `lesson_5/Activity_lesson5` | Monthly payroll with newer rates (5% SSS step, 5% PhilHealth, ₱200 Pag-IBIG, TRAIN 2023 /12, flat ₱750 WISP) | Spec 10 (`PH_2025` and, for the monthly payroll group, `PH_2025_MONTHLY`; corrected) |
| `user_account` | Accounts linked to employees, account type, terminal no. | Specs 05, 07 (account link) and 08 (terminal assignment) |
| `*_reports` | Filterable grids for employees, payroll, accounts, sales | Spec 11 |
| `lesson_2/Activity_lesson2` | Tuition calculator (units × ₱1,700 + misc fees) | **Not carried over** (not in the new scope) |

## 2. Legacy calculations (as implemented, for comparison)

- **POS line:** `discount = price × qty × rate`; `discounted = price × qty − discount`.
- **POS 2 bundle line:** `discounted = price × qty − fixed_discount` (discount subtracted once per line).
- **Payroll (main form, per cut-off):**
  - `PhilHealth = clamp(gross × 1.375%, 137.50, 550.00)`
  - `SSS = min(gross × 3.63%, 581.30)`
  - `Pag-IBIG = 100.00`
  - `tax = TRAIN 2018 on gross × 24, ÷ 24`, **but with the 32% bracket missing** (see §3)
  - `net = gross − (contributions + loans)`

**Legacy SSS table** (2019 employee share, used by `LEGACY_2019_TABLE`; gross
per cut-off):

| From | To | EE | From | To | EE |
|---|---|---|---|---|---|
| 0 | 999.99 | 0.00 | 8,250 | 8,749.99 | 308.80 |
| 1,000 | 1,249.99 | 36.30 | 8,750 | 9,249.99 | 327.00 |
| 1,250 | 1,749.99 | 54.50 | 9,250 | 9,749.99 | 345.20 |
| 1,750 | 2,249.99 | 72.70 | 9,750 | 10,249.99 | 363.30 |
| 2,250 | 2,749.99 | 90.80 | 10,250 | 10,749.99 | 381.50 |
| 2,750 | 3,249.99 | 109.00 | 10,750 | 11,249.99 | 399.70 |
| 3,250 | 3,749.99 | 127.20 | 11,250 | 11,749.99 | 417.80 |
| 3,750 | 4,249.99 | 145.30 | 11,750 | 12,249.99 | 436.00 |
| 4,250 | 4,749.99 | 163.50 | 12,250 | 12,749.99 | 454.20 |
| 4,750 | 5,249.99 | 181.70 | 12,750 | 13,249.99 | 472.30 |
| 5,250 | 5,749.99 | 199.80 | 13,250 | 13,749.99 | 490.50 |
| 5,750 | 6,249.99 | 218.00 | 13,750 | 14,249.99 | 508.70 |
| 6,250 | 6,749.99 | 236.20 | 14,250 | 14,749.99 | 526.80 |
| 6,750 | 7,249.99 | 254.30 | 14,750 | 15,249.99 | 545.00 |
| 7,250 | 7,749.99 | 272.50 | 15,250 | 15,749.99 | 563.20 |
| 7,750 | 8,249.99 | 290.70 | 15,750 | — | 581.30 |

## 3. Legacy defects: do not repeat (each has a test in the new specs)

| # | Defect in the old app | Where | Prevented by |
|---|---|---|---|
| 1 | Tax skipped the 32% bracket: ₱100,000/cut-off withheld ₱18,750 instead of ₱25,750, and tax *dropped* above ₱83,333.33 | `Payroll_helper_class.cs:87` | Spec 10 rule set monotonic validation, PAY-P3, PAY-TAX |
| 2 | POS 2 added to totals on **every keystroke** in the quantity box ("12" counted as 1 + 12) | `POS2_shortened.quantity_box_TextChanged` | Spec 09: totals derived from the cart, never accumulated in events |
| 3 | POS 1 change computed against the **current line**, not the cart total | `Price_Item_Value.ComputePaymentSummary` | POS-01 fixture |
| 4 | Pressing Calculate twice double-counted the item | same | Idempotent derivation and idempotency keys |
| 5 | "New transaction" reset the wrong field, so the total discount carried over | `Price_Item_Value.ResetTotals` | Cart store `reset()` test |
| 6 | Removing an order-list line didn't change the totals | `POS2_shortened.button3_Click` | Spec 09 cart store |
| 7 | Discount not recomputed when qty changed after choosing a discount | POS 1 radio handlers | Derived totals |
| 8 | Gross computed only when the "other income hours" field changed; basic pay not recomputed when the rate changed | `Payroll_shortened` TextChanged handlers | Spec 10: explicit compute and preview |
| 9 | Net used an unrounded in-memory gross, so displayed values could disagree by ₱0.01 | `Payroll_helper_class.ComputeDeductions` | Integer centavos, round per line |
| 10 | Monthly form: full 5% PhilHealth premium charged to the employee; flat ₱750 WISP double-counted; tax on gross; integer division `2202500/12` | `lesson_5/Activity_lesson5.cs` | `PH_2025` rule set + fixtures |
| 11 | Legacy PhilHealth table: gross exactly ₱10,000 fell through to ₱550; typo 275.25; an unreachable row | `Other Acts/Activity5_lesson3.cs` | Formula-based method + tests |
| 12 | Tuition totals used `+=` on fields (double counting on recalculation) | `lesson_2/Activity_lesson2.cs` | n/a (not carried over); same principle |
| 13 | Crashes on non-numeric input (`Convert.ToInt32`) | many forms | Server validation + Problem Details |
| 14 | Hard-coded DB **`sa` password** in six source files committed to git | `*_dbconnection.cs` | CRY-04, Gitleaks. **Also rotate that password on any server where it is still valid** |
| 15 | SQL built by string concatenation (SQL injection) in login, payroll, employees, accounts, reports | many | VAL-02 |
| 16 | Plaintext passwords (and a `confirm_password` column) | `useraccountTbl` | AUTH-01 |
| 17 | Denormalized 20-column item tables | `pos_*Tbl` | Spec 08 model |
| 18 | Absolute `C:\Users\...` image paths stored in the DB | many | `FileStorage` + object keys |
| 19 | Sale save stored the last line's price/qty with a concatenated item string | `POS2_shortened.save_button_Click` | Spec 09 normalized lines with snapshots |
