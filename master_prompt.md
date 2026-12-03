# MASTER PROMPT — SE-RI'S CHOICE BUSINESS MANAGEMENT SYSTEM

## Lyceum of the Philippines University – Cavite · Elective 2 · Webpage Design

Build a web-based Business Management System for SE-RI'S Choice Enterprise. The app reuses the 5-cart POS from Prelim (`index.php` + `pos_logic.php`) and expands into a full admin tool with Login, Dashboard, POS, Products, Reports, Employee, Payroll, and User Account modules — all behind authentication, all backed by Postgres.

---

## 0. HARD RULES (every phase)

### Tech stack (locked)
- **Backend:** Pure PHP 8+ (no framework, no Composer required). PDO for Postgres.
- **Database:** Postgres 15+.
- **Frontend:** Server-rendered PHP templates + Bootstrap 4 utility classes where helpful + the project's custom `assets/css/style.css` (Figma design system tokens).
- **JavaScript:** jQuery allowed for small UI behaviors (discount auto-submit, keypad, modal open/close, toast auto-dismiss). No React, Vue, AJAX, or `fetch()` for POS logic. Mini TypeScript/JS modules are allowed for pure UI sugar (modals, toasts), never for business math.
- **Sessions:** PHP `$_SESSION` + database-backed `sessions` table for persistence if needed.
- **No** build tooling. The app runs with `php -S localhost:9000 -t site`.

### Design system (locked)
- **Source of truth:** Figma file "Business Management System — Design System (v2)" at https://www.figma.com/design/Kyc7ezMc6hwphffLBdSyri
- **Palette:** orange primary `#FD7E14`, navy accents `#1F2432`, gray scale, light surfaces. All tokens already live as CSS variables in `assets/css/style.css` (`--color-brand`, `--sp-*`, `--r-*`, etc.) — never hardcode a color/size.
- **Font:** Inter (loaded via Google Fonts).
- **Layout shell:** fixed left Sidebar (260px, light theme, orange active pill) + 64px top Navigation Header + scrollable content area.

### Security & correctness (every phase)
- All DB access via **prepared statements** (PDO with named parameters). Zero string-concatenation SQL.
- Every form POST must carry a **CSRF token** (`$_SESSION['csrf']`) and be validated server-side.
- Every mutating route follows **Post/Redirect/Get** — refresh must never replay an action.
- Every page except `/login` requires an authenticated user (middleware check at the top of each page).
- Passwords stored with `password_hash(..., PASSWORD_BCRYPT)`, verified with `password_verify`.
- Money math is PHP-only. Peso format: `₱1,299.00` via `number_format($n, 2, '.', ',')`.
- Validate ALL POST input against a whitelist before persisting. Never trust submitted prices or IDs.

### UX contracts (every phase)
- **Save button** → persist to DB → show success **toast** ("Saved" / "Updated" / "Deleted") → redirect back (PRG).
- **Cancel button** → clear form state (no DB write) → redirect back to the list/empty form. For the user's "strict admin requirement" — on Employee Registration specifically, Cancel also clears any in-form values before redirect.
- **Delete button** → open **confirmation modal** ("Delete this record?") → on confirm, POST delete → toast + redirect.
- **Popbox on save** (strict admin requirement): a modal/alert that says `Saved successfully` after Employee Registration save. Use a Bootstrap modal auto-opened by server-rendered flash.
- Error messages appear inline below the field + a red toast at the top.
- Loading states: disable the submit button while the form is submitting (prevents double-submit).

### File structure
```
site/
├── index.php                     # front controller (router)
├── config.php                    # DB credentials, app constants
├── bootstrap.php                 # session start, autoload helpers, auth guard, csrf
├── db.php                        # PDO factory
├── layout.php                    # app shell (sidebar + nav header + content slot)
├── auth/
│   ├── login.php
│   └── logout.php
├── pages/
│   ├── dashboard.php
│   ├── pos.php                   # prelim POS integrated
│   ├── products.php
│   ├── sales_report.php
│   ├── employee_register.php
│   ├── employee_report.php
│   ├── payroll.php
│   ├── payroll_report.php
│   └── user_account.php
├── partials/
│   ├── sidebar.php               # ported from Figma Sidebar component
│   ├── nav_header.php            # ported from Figma Navigation Header
│   ├── toast.php                 # flash renderer
│   ├── confirm_modal.php         # reusable delete-confirm
│   └── auth_shell.php            # centered card layout for /login
├── assets/
│   ├── css/style.css             # Figma design tokens (already written)
│   ├── js/app.js                 # toast auto-dismiss, modal glue, keypad
│   └── img/
├── migrations/
│   ├── 001_users.sql
│   ├── 002_products.sql
│   ├── 003_transactions.sql
│   ├── 004_employees.sql
│   ├── 005_payroll.sql
│   └── seed.sql                  # seed admin user + sample products
└── master_prompt.md              # this file
```

### Routing convention
Front controller `index.php` reads `?page=<key>` and includes the matching file from `pages/`. Default page = `dashboard`. The sidebar `nav items` link to `?page=<key>` with the matching active-state styling applied when `$_GET['page']` matches.

### Flash messages (toast)
`$_SESSION['flash']` = `['level' => 'ok'|'err', 'text' => '...']`. The layout reads and clears it on every render. The toast partial shows it top-right for 3s then fades.

### Done criteria (every phase)
A phase is "done" when:
1. All fields from the PDF/this prompt render on the page, labeled correctly.
2. All buttons work (persist, cancel, delete) with PRG + toast.
3. Validation blocks bad input and surfaces field-level errors.
4. The page passes a visual sanity check against the Figma reference at normal zoom.
5. The sidebar nav item for this phase is active when the page is open.
6. A refresh after submit does not replay the action.

---

## PHASE 0 — FOUNDATION (always run first)

**Goal:** stand up the app shell so every later phase has a place to live.

### 0.1 Database bootstrap
Create a Postgres database called `seris_bms`.

**`migrations/001_users.sql`:**
```sql
CREATE TABLE users (
  id            SERIAL PRIMARY KEY,
  employee_no   VARCHAR(20) UNIQUE,
  username      VARCHAR(40) NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  first_name    VARCHAR(80) NOT NULL,
  middle_name   VARCHAR(80),
  last_name     VARCHAR(80) NOT NULL,
  suffix        VARCHAR(10),
  department    VARCHAR(80),
  designation   VARCHAR(80),
  user_type     VARCHAR(20) NOT NULL DEFAULT 'admin',   -- admin | cashier | hr
  user_status   VARCHAR(20) NOT NULL DEFAULT 'active',  -- active | inactive
  photo_path    TEXT,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

**`migrations/seed.sql`:** seed a default admin:
```sql
INSERT INTO users (username, password_hash, first_name, last_name, user_type)
VALUES ('admin', '<bcrypt of "admin123">', 'Taka', 'Admin', 'admin');
```

### 0.2 `config.php`
```php
<?php
return [
  'db' => [
    'host' => '127.0.0.1', 'port' => 5432, 'name' => 'seris_bms',
    'user' => 'postgres',  'pass' => 'postgres',
  ],
  'app_name' => "SE-RI'S Choice Enterprise",
  'session_name' => 'seris_bms',
];
```

### 0.3 `db.php`
PDO factory: returns a singleton PDO handle with `ATTR_ERRMODE => EXCEPTION`, `ATTR_DEFAULT_FETCH_MODE => FETCH_ASSOC`, and persistent connection off.

### 0.4 `bootstrap.php`
- `session_start()` with the configured name.
- Load `config.php` + `db.php`.
- Define helpers: `e($str)` (htmlspecialchars), `csrf()` (generate + return token), `csrf_check()` (validate, 403 on fail), `flash($level, $text)`, `read_flash()`, `peso($n)`, `require_login()`, `current_user()`.

### 0.5 `partials/sidebar.php`
Light-theme sidebar with these nav items in this order (match Figma):

**Main** — Dashboard  
**Point of Sale** — POS Terminal · Products · POS Sales Report  
**Human Resources** — Employee Registration · Employee Report  
**Payroll** — Payroll · Payroll Report  
**Administration** — User Account  
**Session** — Logout

Each item: icon placeholder + label. The item whose `page` key matches `$_GET['page']` gets the orange-filled pill (`.nav-item.active`).

### 0.6 `partials/nav_header.php`
64px white bar, bottom border. Left: menu toggle + search input. Right: store picker ("SE-RI'S Store"), avatar circle with the current user's initials. (Omit "Add New" and "POS" buttons from the Figma reference for this app — those were aspirational.)

### 0.7 `layout.php`
Wraps a content slot with sidebar + nav header. Renders flash via `partials/toast.php`.

### 0.8 `auth/login.php` (Login page from PDF page 2)
Centered card on a light page. Layout:
- Logo placeholder + title: "**SE-RI'S Choice Web Application**"
- `username` input
- `password` input (type=password)
- **LOG IN** button (orange, full width)
- "Forgot Password?" link (non-functional placeholder)

Flow: on POST, fetch user by username, `password_verify`, set `$_SESSION['user_id']`, redirect to `?page=dashboard`. On failure: flash error "Invalid username or password."

### 0.9 `auth/logout.php`
Destroy session, redirect to `?page=login`.

### 0.10 Done when
- `http://localhost:9000/?page=login` shows the login card.
- Logging in as `admin` / `admin123` lands on an empty Dashboard page with sidebar + nav header rendering correctly.
- Hitting `?page=dashboard` without a session redirects to `?page=login`.
- Sidebar highlights the active section.

---

## PHASE 1 — POS TERMINAL (Nav item: **POS Terminal**)

**Goal:** port the Prelim 5-cart POS (`index.php` + `pos_logic.php`) into `pages/pos.php` inside the new app shell, swapping session-only storage for Postgres-backed transactions.

### 1.1 Schema
**`migrations/002_products.sql`:**
```sql
CREATE TABLE products (
  id          VARCHAR(40) PRIMARY KEY,         -- "dota2", "sofa3s"
  aisle       VARCHAR(20) NOT NULL,            -- games|books|sports|computer|furniture
  name        VARCHAR(120) NOT NULL,
  category    VARCHAR(80),
  price       NUMERIC(12,2) NOT NULL,
  image_url   TEXT,
  active      BOOLEAN NOT NULL DEFAULT TRUE,
  created_at  TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

**`migrations/003_transactions.sql`:**
```sql
CREATE TABLE transactions (
  id            SERIAL PRIMARY KEY,
  sale_id       VARCHAR(10) UNIQUE NOT NULL,   -- "0001"
  aisle         VARCHAR(20) NOT NULL,
  discount_type VARCHAR(20) NOT NULL,          -- senior|card|employee|none
  discount_rate NUMERIC(5,4) NOT NULL,
  subtotal      NUMERIC(12,2) NOT NULL,
  discount_amt  NUMERIC(12,2) NOT NULL,
  total         NUMERIC(12,2) NOT NULL,
  cash_given    NUMERIC(12,2) NOT NULL,
  change_due    NUMERIC(12,2) NOT NULL,
  cashier_id    INT REFERENCES users(id),
  created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE transaction_items (
  id            SERIAL PRIMARY KEY,
  transaction_id INT NOT NULL REFERENCES transactions(id) ON DELETE CASCADE,
  product_id    VARCHAR(40) NOT NULL REFERENCES products(id),
  quantity      INT NOT NULL,
  unit_price    NUMERIC(12,2) NOT NULL,
  line_total    NUMERIC(12,2) NOT NULL
);
```

### 1.2 Port rules
- Keep everything from Prelim's `master_prompt.md` Appendix B ("5 separate carts" decision) — the aisle structure stays.
- Seed `products` from Prelim's `$CATALOG` via `migrations/seed.sql`.
- Replace `$CATALOG` lookups with `SELECT * FROM products WHERE aisle = ? AND active = TRUE`.
- Replace `$_SESSION['transactions']` with INSERTs into `transactions` + `transaction_items` on SAVE.
- LOAD/UPDATE read/write from the DB by `sale_id`.
- Cashier ID on each transaction = `current_user()->id`.
- Everything else (PRG, PHP-only math, single form, hidden CALCULATE, discount auto-submit via jQuery, keypad behavior) stays identical.

### 1.3 Done when
- The POS Terminal page renders inside the new app shell (sidebar visible, nav header visible).
- The Phase 22 test from Prelim passes: Dota 2 ×2 + Hollow Knight ×1 + Senior 20% + Cash ₱3,000 → Change ₱122.40.
- SAVE writes a row to `transactions` + child rows to `transaction_items`.
- LOAD + UPDATE edit the same `sale_id` without duplicating.
- NEW clears the aisle cart.
- Refresh after SAVE does not insert a second transaction.

---

## PHASE 2 — PRODUCTS (Nav item: **Products**)

**Goal:** CRUD for the product catalog that feeds the POS.

### 2.1 List page (`pages/products.php`)
Table matching Figma Table component. Columns: **SKU · Product Name · Aisle · Category · Price · Image · Status · Actions**. Each row has an Edit (pencil) and Delete (trash) button in the Actions column. Search bar above (by name or SKU). "**+ Add Product**" button (orange, right side of the header).

### 2.2 Add / Edit form (modal or inline page)
Fields: `id` (disabled on edit), `aisle` (select: games|books|sports|computer|furniture), `name`, `category`, `price`, `image_url`, `active` (checkbox).

Buttons: **Save** (orange) · **Cancel** (outline).

### 2.3 Delete
Opens confirm modal ("Delete product X? This cannot be undone.") → DELETE on confirm.

### 2.4 Done when
- Products list shows all seeded products with search working.
- Add/Edit/Delete all persist to `products`.
- Toasts fire on every mutation.
- POS Terminal immediately reflects new/edited products.

---

## PHASE 3 — POS SALES REPORT (Nav item: **POS Sales Report**)

**Goal:** searchable, read-only table of saved transactions (matches PDF page 12 "POS Sales List").

### 3.1 Page (`pages/sales_report.php`)
Figma Table component. Columns (exactly from PDF):
**Product Name · Quantity · Product Price · Discount Amount · Discounted Amount · Discount Option · Cash Given · Change · Sale ID**

One row per `transaction_items` row joined to `transactions` and `products`.

Search bar at top-right: label "Sale Id No.", red "SEARCH" button → filters by `sale_id` LIKE `%query%`.

Pagination: 20 rows per page (optional for v1; show all if fewer than 100).

### 3.2 Submit = save to DB
This is a read page — "submit" in the user's requirement means the search query itself is logged to a `report_queries` table with the user, timestamp, query, and result count. (One table reused across all four report pages.)

**`migrations/006_report_queries.sql`:**
```sql
CREATE TABLE report_queries (
  id          SERIAL PRIMARY KEY,
  user_id     INT NOT NULL REFERENCES users(id),
  report_type VARCHAR(40) NOT NULL,   -- sales|employee|payroll|user_account
  query_text  TEXT,
  result_count INT NOT NULL,
  created_at  TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

### 3.3 Done when
- Every saved POS transaction appears here, newest first.
- Search by sale id narrows the list correctly.
- Each search POST writes a `report_queries` row.

---

## PHASE 4 — EMPLOYEE REGISTRATION (Nav item: **Employee Registration**)

**Goal:** full employee intake form from PDF page 4. Strict admin requirement: Save + Cancel buttons; after Save a modal popbox appears saying "Saved"; Cancel wipes the form.

### 4.1 Schema
**`migrations/004_employees.sql`:**
```sql
CREATE TABLE employees (
  id                    SERIAL PRIMARY KEY,
  employee_no           VARCHAR(20) UNIQUE NOT NULL,
  first_name            VARCHAR(80) NOT NULL,
  middle_name           VARCHAR(80),
  last_name             VARCHAR(80) NOT NULL,
  suffix                VARCHAR(10),
  date_of_birth         DATE,
  gender                VARCHAR(20),           -- Male|Female|Other
  nationality           VARCHAR(40) DEFAULT 'Filipino',
  civil_status          VARCHAR(20),           -- Single|Married|Widowed|Separated
  department            VARCHAR(80),
  designation           VARCHAR(80),
  qualified_dep_status  VARCHAR(20),           -- S or ME1 / S2 or ME2 / S3 or ME3 / etc.
  employee_status       VARCHAR(40),           -- Permanent|Contractual|Part Time|Resident|...
  paydate               DATE,
  contact_no            VARCHAR(30),
  email                 VARCHAR(120),
  social_media          VARCHAR(40),           -- Facebook|Instagram|X|LinkedIn|None
  social_media_id       VARCHAR(80),
  address_line_1        VARCHAR(160),
  address_line_2        VARCHAR(160),
  city_municipality     VARCHAR(80),
  state_province        VARCHAR(80),
  country               VARCHAR(80) DEFAULT 'Philippines',
  zip_code              VARCHAR(20),
  picture_path          TEXT,
  photo_upload          TEXT,                  -- stored file path
  created_at            TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at            TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

### 4.2 Form sections (match PDF page 4 layout exactly)

**Header:** `SE-RI'S EMPLOYEE PERSONAL INFORMATION` (serif display, centered).

**Photo + Identity block** (grey card):
- Photo upload (Choose File) on the left
- First Name · Middle Name · Last Name · Suffix (row 1)
- Date of Birth (date picker) · Gender (select: `-- select one --` / Male / Female / Other) · Nationality (select, default Filipino) · Civil Status (select: `-- select one --` / Single / Married / Widowed / Separated) (row 2)

**Job block** (grey card):
- Department · Designation · Qualified Dep. Status (select: `-- select one --` / S or ME1 / S2 or ME2 / S3 or ME3 / ME4) (row 1)
- Employee Status · Paydate (date) · Employee Number (row 2)

**Contact Info block** (heading "**Contact Info**"):
- Contact No. · Email (row 1)
- Other (Social Media) (select: `-- select one --` / Facebook / Instagram / X / LinkedIn / None) · Social Media Account ID/No. (row 2)

**Address block** (heading "**Address**"):
- Address Line 1 (full width)
- Address Line 2 (full width)
- City/Municipality · State/Province (row)
- Country (select, default Philippines) · Zip Code (row)
- Picture Path (full width)

**Buttons row** (bottom left):
- **Save** — orange — `name="save"` → INSERT, flash + popbox "Employee saved successfully"
- **Cancel** — outline — `name="cancel"` → clear in-memory form state, redirect back to empty form

### 4.3 Strict admin popbox requirement
After successful Save, the next GET renders a Bootstrap modal that auto-opens on page load with text: **"Employee saved successfully"** and a single OK button that closes it. Implement by setting `$_SESSION['popbox'] = 'Employee saved successfully';` before redirect; `layout.php` reads it and emits the modal + JS to call `.modal('show')` on DOMContentLoaded.

### 4.4 Validation
- `first_name`, `last_name`, `employee_no` required.
- `employee_no` unique (DB constraint + friendly error).
- `email` must match `filter_var(..., FILTER_VALIDATE_EMAIL)` if provided.
- `date_of_birth` must be a valid date, not in the future.

### 4.5 Done when
- Form matches PDF layout and field names 1:1.
- Save inserts a row, redirects, popbox appears.
- Cancel redirects to an empty form with no flash.
- Duplicate employee_no shows a friendly error, no crash.

---

## PHASE 5 — EMPLOYEE REPORT (Nav item: **Employee Report**)

**Goal:** search + table of registered employees (matches PDF page 12 "Company Employee's List").

### 5.1 Page
Heading: "**Company Employee's List**". Search bar label "Employee Number", red SEARCH button. Table columns:
**Employee Number · Employee Name · Date of Birth · Qual. Dependents · Civil Status · Department · Designation · Employee Status**

Row click opens a read-only detail panel (optional for v1).

### 5.2 Submit = save to DB
Every search writes a `report_queries` row (type = `employee`).

### 5.3 Done when
- All registered employees appear.
- Searching by Employee Number filters correctly.
- Search submissions are logged.

---

## PHASE 6 — PAYROLL (Nav item: **Payroll**)

**Goal:** payroll computation form from PDF page 5. Search an employee, fill incomes + deductions, compute gross/net, save.

### 6.1 Schema
**`migrations/005_payroll.sql`:**
```sql
CREATE TABLE payroll_records (
  id                     SERIAL PRIMARY KEY,
  employee_id            INT NOT NULL REFERENCES employees(id),
  paydate                DATE NOT NULL,
  -- basic income
  basic_rate             NUMERIC(12,2) DEFAULT 0,
  basic_hours            NUMERIC(10,2) DEFAULT 0,
  basic_income           NUMERIC(12,2) DEFAULT 0,
  -- honorarium
  hono_rate              NUMERIC(12,2) DEFAULT 0,
  hono_hours             NUMERIC(10,2) DEFAULT 0,
  hono_income            NUMERIC(12,2) DEFAULT 0,
  -- other
  other_rate             NUMERIC(12,2) DEFAULT 0,
  other_hours            NUMERIC(10,2) DEFAULT 0,
  other_income           NUMERIC(12,2) DEFAULT 0,
  -- deductions
  sss_contribution       NUMERIC(12,2) DEFAULT 0,
  philhealth_contribution NUMERIC(12,2) DEFAULT 0,
  pagibig_contribution   NUMERIC(12,2) DEFAULT 0,
  tax_contribution       NUMERIC(12,2) DEFAULT 0,
  sss_loan               NUMERIC(12,2) DEFAULT 0,
  pagibig_loan           NUMERIC(12,2) DEFAULT 0,
  faculty_savings_dep    NUMERIC(12,2) DEFAULT 0,
  faculty_savings_loan   NUMERIC(12,2) DEFAULT 0,
  salary_loan            NUMERIC(12,2) DEFAULT 0,
  other_loans            NUMERIC(12,2) DEFAULT 0,
  -- summary
  gross_income           NUMERIC(12,2) DEFAULT 0,
  total_deductions       NUMERIC(12,2) DEFAULT 0,
  net_income             NUMERIC(12,2) DEFAULT 0,
  created_at             TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at             TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

### 6.2 Form (match PDF page 5 exactly)
Header: `SE-RI'S CHOICE PAYROLL` (serif display, centered).

**Left column:**
- **EMPLOYEE BASIC INFO:** photo placeholder (large grey square with silhouette), Employee Number input, red **SEARCH** button, Department (readonly, filled from search)
- **BASIC INCOME:** Rate / Hour, No. of Hours / Cut Off, Income / Cut Off (readonly)
- **HONORARIUM INCOME:** Rate / Hour, No. of Hours / Cut Off, Income / Cut Off (readonly)
- **OTHER INCOME:** Rate / Hour, No. of Hours / Cut Off, Income / Cut Off (readonly)
- **SUMMARY INCOME:** GROSS INCOME, NET INCOME

**Right column:**
- Employee identity (readonly): Firstname, Middle Name, Surname, Civil Status, Qualified Dependents Status, Paydate, Employee Status, Designation
- **REGULAR DEDUCTIONS:** SSS Contribution, PhilHealth Contribution, Pagibig Contribution, Income Tax Contribution
- **OTHER DEDUCTIONS:** SSS Loan, Pagibig Loan, Faculty Savings Deposit, Faculty Savings Loan, Salary Loan, Other Loans
- **DEDUCTION SUMMARY:** Total Deductions (readonly)

**Buttons row** (bottom):
- **GROSS INCOME** (teal) — computes Gross = basic + hono + other income (PHP), writes readonly fields, re-renders
- **NET INCOME** (teal/blue) — computes Net = Gross − Total Deductions, writes readonly, re-renders
- **SAVE** (teal) — INSERT new `payroll_records` row, flash + popbox "Payroll saved"
- **UPDATE** (blue) — UPDATE existing row (loaded via Search) without duplicating
- **NEW** (amber) — clear form

### 6.3 Compute rules (PHP-only)
- `basic_income   = basic_rate * basic_hours`
- `hono_income    = hono_rate  * hono_hours`
- `other_income   = other_rate * other_hours`
- `gross_income   = basic_income + hono_income + other_income`
- `total_deductions = sss_contribution + philhealth_contribution + pagibig_contribution + tax_contribution + sss_loan + pagibig_loan + faculty_savings_dep + faculty_savings_loan + salary_loan + other_loans`
- `net_income     = gross_income - total_deductions`
- Never negative; never `NaN`; always format display with `peso()`.

### 6.4 Done when
- Search by Employee Number fills the readonly identity block.
- GROSS INCOME and NET INCOME buttons recompute visibly.
- SAVE inserts, UPDATE edits same id, NEW clears.
- All amounts display as `₱1,234.56`.

---

## PHASE 7 — PAYROLL REPORT (Nav item: **Payroll Report**)

**Goal:** search + table of payroll records (matches PDF page 12 "Employee's Payroll List").

### 7.1 Page
Heading: "**Employee's Payroll List**". Search by Employee Number (red SEARCH button). Table columns:
**Employee Number · Employee Name · Basic Income · Honorarium Income · Other Income · Gross Income · Total Deduction · Net Income · Paydate**

### 7.2 Submit = save to DB
Every search writes a `report_queries` row (type = `payroll`).

### 7.3 Done when
- All payroll records appear, newest first.
- Search filters correctly.
- Log row written on each search.

---

## PHASE 8 — USER ACCOUNT (Nav item: **User Account**)

**Goal:** User Account Information form from PDF page 6 — Save, Delete, Cancel + Update, **plus a New button that creates an account for an employee**.

### 8.1 Page
Heading: "**User Account Information**" (serif, left-aligned).

Fields:
- Photo placeholder (large grey circle, initials fallback)
- Row 1: First Name · Middle Name · Last Name · Suffix · Department
- Row 2: Designation · Username · Password (bcrypt-hashed; "••••••" mask placeholder)
- Row 3: Confirm Password · User Type (select: Admin / Cashier / HR) · User Status (select: Active / Inactive) · Employee Number

Buttons:
- **＋ New Account** (amber, top-right of page head) — clears the draft to blank, switches the form into **Create mode**
- **Save New Account** (orange, shown only in Create mode) — validates + INSERTs a brand-new user; popbox "User account '<username>' created successfully"
- **Update** (orange, shown only in Edit mode) — persists changes to the loaded user row (does not re-hash password if the Password field is blank)
- **Delete** (amber, Edit mode only) — opens confirm modal → DELETE the user
- **Cancel** (outline) — in Create/Idle mode: clears to idle. In Edit mode: reloads the record from DB to discard in-form edits. Silent (no toast).

### 8.2 List view (above the form)
Small table of all users with a "Load" button per row. Loading a user switches the form into **Edit mode**, highlights the active row, and prefills every field (except passwords, which stay masked).

### 8.3 Form modes
The form has three modes, driven by a single `$_SESSION['user_account_draft']['mode']` flag:
- `idle` — initial state. Form is blank. Only the New Account button is actionable; Update and Delete are disabled.
- `create` — user pressed ＋ New Account. Form is blank and editable. Primary button is "Save New Account". Password + Confirm are **required** (min 6 chars, must match). Delete button is disabled (nothing to delete yet). If Employee Number is filled, it is validated against the `employees` table and must match an existing employee, or the create is rejected with an inline error.
- `edit` — user pressed Load on a row. Form is prefilled. Primary button is "Update". Delete is enabled. Password + Confirm are optional (leave blank to keep the current hash).

### 8.4 Safeguards
- **Username is unique** — duplicate insert (Postgres 23505) surfaces as an inline field error, nothing persists.
- **Self-delete blocked** — the currently-logged-in user cannot be deleted; attempt returns a toast error.
- **Self-demote / self-deactivate blocked** — in Edit mode on your own account, you cannot change user_type away from `admin` or set user_status to `inactive` (keeps you logged in).
- **Soft-deactivate fallback on Delete** — if the user has saved transactions (FK violation 23503 from `transactions.cashier_id`), the row is not deleted; instead `user_status` is flipped to `inactive`. Transaction history stays intact.

### 8.5 Done when
- `＋ New Account` opens an empty form in Create mode with Save button visible and Update hidden.
- Save New Account creates a new user row (bcrypt-hashed password), fires the "created successfully" popbox, and switches the form into Edit mode on the new user's id so further changes stack.
- Load → edit → Update works and persists.
- Password re-hash only triggers when both Password and Confirm are non-empty and match.
- Delete confirms, then deletes (or soft-deactivates if referenced by transactions).
- Self-delete / self-demote attempts are blocked with clear errors.
- Cancel is silent and reverts to the last-loaded state (Edit mode) or clears to idle (Create / Idle mode).
- An Employee Number entered in Create mode must point to an existing employee or the create is rejected.

### 8.6 Employee-link picker (Phase 11.1)

**Guiding principle: Employee Registration first, User Account second.** A user account should normally reuse an already-registered employee's identity (name, department, designation) rather than retyping it. The picker enforces that flow without blocking exceptions.

**Autosuggest widget** replaces the plain "Employee Number" input on the User Account form:

- Field label: "Employee Link" (not "Employee Number") — reflects what it does.
- Placeholder: "Type a name or employee no. — or leave blank".
- As the admin types (≥ 2 characters), a dropdown appears below the input with up to 10 matches sorted by first name. Matches come from a JSON endpoint `?page=api_employees&q=<term>` that searches `employee_no`, `first_name`, `last_name`, and full-name — admin-only.
- Each suggestion row shows: full name (First M. Last Suffix) + `employee_no · Department · Designation`.
- **An employee who already has a user account** is dimmed to 55% opacity and tagged `⚠ already has a user account` — admins can still pick them (to replace/retie) but the visual warning prevents accidental duplicates.
- Clicking a suggestion auto-fills: `employee_no`, `first_name`, `middle_name`, `last_name`, `suffix`, `department`, `designation`. Admin only needs to set username + password + user_type after that.
- **A pinned "Skip — create without employee link" row** sits at the top of the dropdown. Picking it clears `employee_no` and the employee-sourced fields (department, designation, middle_name, suffix) but leaves admin-entered values (username, password) alone. Use case: bootstrap admin on first install; shared / system / IT accounts that don't correspond to an HR record.

**No-employee-link badge** in the user list:

- Every row in the User Account list table has a `badge badge-warning` tag reading "no employee link" next to the name when `users.employee_no IS NULL`. Hovering shows the tooltip "This account is not linked to an employee record".
- The seed admin (bootstrap) will naturally show this badge until its account is relinked to a registered employee.

**Employee-link is optional, not required:**

- Leaving the field blank is valid and creates an unlinked account.
- Typing a `employee_no` that doesn't exist in `employees` is rejected with an inline error.
- Picking from the autosuggest dropdown is always a valid employee (safe path).

**Files touched**:
- Add `pages/api_employees.php` — JSON endpoint, admin-only, returns up to 10 matches with `has_account` flag.
- Add the route to `index.php`.
- Update `pages/user_account.php`: swap the Employee Number `<input>` for the picker markup; add the `no employee link` badge to list rows.
- Extend `assets/js/app.js` with an `initAutosuggest()` function that attaches to any `[data-autosuggest="employees"]` input, debounces at 180 ms, handles `blur`/`focus`/`input`/`mousedown` carefully (mousedown fires before blur so clicks register), fills target inputs by their `name` attribute from `data-fill-targets`.
- Extend `assets/css/style.css` with `.autosuggest-menu`, `.autosuggest-item`, `.autosuggest-skip`, `.autosuggest-empty`, `.autosuggest-taken` styles — the dropdown anchors to the input and clips to a max-height with overflow-y: auto.

**Done when:**
- Typing "ta" in the Employee Link field opens a dropdown with "Taka Admin · 10001000 · …" (or similar matches) within ~200 ms.
- Clicking a suggestion fills six target fields (`employee_no`, `first_name`, `middle_name`, `last_name`, `suffix`, `department`, `designation`) without additional user typing.
- The first row of the dropdown is always "Skip — create without employee link"; clicking it clears only the employee-sourced fields and leaves username/password alone.
- Employees who already have a user account are visibly dimmed and tagged.
- The user list table shows a `no employee link` badge for every user with NULL `employee_no`.
- Non-admin users get a 403 if they hit `?page=api_employees` directly.
- Typing an employee_no that doesn't exist and pressing Save still produces the inline error "No employee found with number 'X'".

### 8.7 Role-based access control + impersonation (Phase 11.2)

**Three roles, three access sets.** Every authenticated page checks `can_access($page_key)` before rendering. The sidebar also filters itself so users only see nav items they can actually use.

| Role | Default landing | Allowed sidebar sections |
|---|---|---|
| **admin** | Dashboard | **all** — Main · Point of Sale · Human Resources · Payroll · Administration · Session |
| **cashier** | POS Terminal | Main (Dashboard) · Point of Sale (POS Terminal, Products, POS Sales Report) · Session (Logout) |
| **hr** | Employee Report | Main (Dashboard) · Human Resources (Employee Registration, Employee Report) · Payroll (Payroll, Payroll Report) · Session (Logout) |

**Every role can reach Logout and the Dashboard.** A cashier who types `?page=payroll` into the URL gets a toast "You do not have access to that page" and is redirected to their first allowed page (POS Terminal).

**Role map lives in one place:**
```php
// bootstrap.php
function role_pages(): array {
  return [
    'admin'   => ['dashboard','pos','products','sales_report','employee_register','employee_report','payroll','payroll_report','user_account','settings','audit_log','api_employees','logout','stop_impersonate'],
    'cashier' => ['dashboard','pos','products','sales_report','logout','stop_impersonate'],
    'hr'      => ['dashboard','employee_register','employee_report','payroll','payroll_report','logout','stop_impersonate'],
  ];
}
```
Adding a new page to a role is one line here — everything else (sidebar, router guard, login landing) picks it up automatically.

**Login landing honors role access.** The `default_landing` setting from Phase 11 is respected only if that page is in the role's allowed list. A cashier with `default_landing = user_account` lands on POS Terminal instead (the first page their role can reach).

---

**Impersonation** — the admin tool for support, debugging, and verifying what cashiers/HR actually see.

**Trigger**: on every row in the User Account list (except the admin's own row and inactive users), a teal **`👁 Impersonate`** button appears alongside the existing Load button.

**Flow on impersonate:**
1. Admin clicks `👁 Impersonate` on, say, cashier Maria Santos.
2. Server verifies the clicker is an admin and not already impersonating (no nested impersonation).
3. Server saves the admin's own `user_id` to `$_SESSION['impersonator_id']` and sets `$_SESSION['user_id']` to the target user's id.
4. An audit log row is written: `IMPERSONATE users <id> "Admin began impersonating 'maria.santos' (cashier)"`.
5. Admin is redirected to the target role's first allowed page (e.g. POS Terminal for a cashier).

**While impersonating:**
- A sticky **orange banner** at the top of every page reads: `👁 Impersonating Maria Santos (Cashier) — original admin: Taka Admin`, with a `Stop impersonating` button on the right.
- The sidebar and route guards behave exactly as they would for the impersonated role — if cashier Maria can't see Payroll, neither can the admin while impersonating.
- Any mutations (save, update, delete) are attributed to the impersonated user but every audit summary gets the suffix `(impersonated by admin #<id>)` so the trail is preserved.
- The nav sidebar and nav header border shift subtly to orange so there is no risk of forgetting you are impersonating.

**Stopping impersonation:**
- Click `Stop impersonating` in the banner → POST to `?page=stop_impersonate` (CSRF-guarded).
- Server restores `$_SESSION['user_id']` to the original `impersonator_id`, unsets the impersonator flag.
- Audit row: `IMPERSONATE_STOP users <id> "Admin stopped impersonating '<username>'"`.
- Admin is returned to the User Account page.

**Safeguards:**
- Only `user_type = admin` can start impersonation.
- Cannot impersonate yourself.
- Cannot impersonate an `inactive` user.
- Cannot nest impersonations (impersonating while already impersonating is blocked).
- The impersonator stays recorded in session throughout; if the admin manually logs out while impersonating, both session slots are cleared and they are returned to the login card.

**Files touched (Phase 11.2):**
- `bootstrap.php` — new `role_pages()`, `allowed_pages()`, `can_access()`, `first_allowed_page()`, `role_label()`, `is_impersonating()`, `impersonator_user()` helpers; `audit()` extended to append `(impersonated by admin #N)` when active.
- `index.php` — handles `stop_impersonate` route; after `require_login()` runs `can_access()` and redirects with a flash if denied.
- `partials/sidebar.php` — filters each section's items through `can_access()`; hides a section header entirely when all its items are filtered.
- `pages/user_account.php` — adds `impersonate` action handler + `👁 Impersonate` button on each list row (hidden on self and inactive users).
- `auth/login.php` — login landing clamped to the user's role via `can_access()` / `first_allowed_page()`.
- `layout.php` — renders the sticky `.impersonation-banner` when `is_impersonating()`.
- `assets/css/style.css` — `.impersonation-banner` styles + the orange edge accents on sidebar/nav when `body.is-impersonating`.

**Done when:**
- Logging in as a cashier only shows Point of Sale items + Dashboard + Logout in the sidebar.
- Logging in as HR only shows Human Resources + Payroll items + Dashboard + Logout.
- Typing a URL for a forbidden page redirects to the first allowed page with the "no access" toast.
- Clicking `👁 Impersonate` on any user row (except self / inactive) switches the admin's session into that user's view, redirected to the role's first allowed page, orange banner visible.
- The banner's `Stop impersonating` button returns the admin to their own session and to the User Account page, with a confirmation toast.
- Audit log rows for impersonated actions carry the `(impersonated by admin #N)` suffix.
- Non-admins cannot trigger impersonation even by forging the POST (admin check in the handler).

---

## PHASE 9 — DASHBOARD (Nav item: **Dashboard**)

**Goal:** landing overview page — read-only widgets summarizing the other modules.

### 9.1 Widgets
- **Welcome, {first_name}** header + today's date
- **Stat tiles** (4 across): Total Sales Today · Transactions Today · Employees · Products
- **Recent Transactions** (last 5 rows from `transactions`)
- **Low Stock** / inventory alerts (optional v2)
- **Top Products** (by count in `transaction_items`)

Each stat tile is a card bound to the Figma design tokens (white bg, orange number, muted label). Numbers come from COUNT/SUM queries.

### 9.2 Done when
- Dashboard renders without errors even when every table is empty (show "—" or 0).
- Numbers update after POS SAVE or new Product.

---

## PHASE 10 — LOGOUT (Nav item: **Logout**)

**Goal:** destroy session, redirect to login.

Already stubbed in Phase 0 (`auth/logout.php`). This phase adds a confirmation modal before logout: "End your session?" → Confirm → destroy → `?page=login`.

---

## PHASE 11 — SETTINGS + DUMMY DATA + AUDIT LOG (Nav items: **Settings**, **Audit Log**)

**Goal:** per-user preferences, dummy-data helpers for forms, demo-data seeding, and an admin audit trail. Everything configurable from a single Settings page.

### 11.1 Schema

**`migrations/007_user_settings.sql`:**
```sql
CREATE TABLE IF NOT EXISTS user_settings (
  user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  key     VARCHAR(60) NOT NULL,
  value   TEXT,
  PRIMARY KEY (user_id, key)
);
```

**`migrations/008_audit_log.sql`:**
```sql
CREATE TABLE IF NOT EXISTS audit_log (
  id         SERIAL PRIMARY KEY,
  user_id    INT REFERENCES users(id),
  action     VARCHAR(20) NOT NULL,     -- INSERT | UPDATE | DELETE
  table_name VARCHAR(60) NOT NULL,     -- employees | payroll_records | users | products | transactions
  row_id     TEXT,                     -- id/sale_id/username of the touched row (string to cover all PK types)
  summary    TEXT,                     -- short human-readable description, e.g. "Updated payroll #7 net=₱43,200.00"
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_audit_time ON audit_log(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_audit_user ON audit_log(user_id, created_at DESC);
```

### 11.2 Settings helpers (add to `bootstrap.php`)
```php
function get_setting(string $key, $default = null) { /* SELECT value FROM user_settings WHERE user_id=? AND key=? */ }
function set_setting(string $key, $value): void   { /* UPSERT */ }
function audit(string $action, string $table, $row_id, string $summary): void { /* INSERT into audit_log */ }
```

Every mutating handler across Phases 1–8 should call `audit(...)` right after a successful SAVE/UPDATE/DELETE so the Audit Log page has data.

### 11.3 Settings page (`pages/settings.php`)
Nav location: **Administration** section, below User Account. Heading: "Settings".

Each section is a `.form-section` card with a labeled toggle (`<input type="checkbox">`) or `<select>`. Save-on-change via a tiny inline JS that submits the form, or an explicit "Save settings" button. Server writes to `user_settings` keyed by setting name.

| # | Setting key | UI | Default | Effect |
|---|---|---|---|---|
| 1 | `show_dummy_buttons` | toggle | ON  | When OFF, hides the "Fill with dummy data" button on Employee Registration / Payroll / User Account |
| 2 | `theme`              | radio Light / Dark / Auto | Light | Sets `<html data-theme="dark">`; CSS swaps Color-collection Dark-mode tokens (already defined in Phase 0's variables) |
| 3 | `brand_name`         | text input | "SE-RI'S Choice Enterprise" | Replaces the sidebar brand, login card heading, and all page titles |
| 4 | `default_landing`    | select: dashboard / pos / sales_report / employee_report / payroll_report | dashboard | After login, redirect to this page key |
| 5 | `auto_logout_min`    | select: 15 / 30 / 60 / Never | Never | JS idle timer + session `last_touch` stamp; when exceeded, redirect to logout |
| 6 | `density`            | toggle | Comfortable | Compact mode: tighter padding on `.data-table td` and `.form-grid` gaps (CSS class `density-compact` on `<body>`) |
| 7 | `confirm_unsaved`    | toggle | ON  | JS `beforeunload` guard on Employee Reg / Payroll / User Account when the form is dirty |
| 8 | `peso_format`        | select: `₱1,299.00` / `PHP 1,299.00` / `1,299.00 ₱` | ₱1,299.00 | Rewrites `peso()` output per setting |
| 9 | `currency_symbol`    | select: ₱ / $ / € / ¥ / £ / ₫ | ₱ | Replaces the glyph in `peso()` output |
| 10 | `date_format`       | select: YYYY-MM-DD / DD/MM/YYYY / MM/DD/YYYY | YYYY-MM-DD | Applied by a new `fmt_date($d)` helper used wherever dates are rendered |

Plus a **Reset / Seed Demo Data** button (red, danger) in a dedicated card at the bottom:
- Opens a confirm modal: "Wipe all transactional data and reseed a fresh demo dataset? Users, products, and employees you created will be deleted. This cannot be undone."
- On confirm, truncates `transactions`, `transaction_items`, `payroll_records`, `report_queries`, `audit_log`, `employees` (except the logged-in admin's own linked record), `users` (except the logged-in admin), then seeds:
  - 10 fake employees (randomized Filipino names + Cavite addresses)
  - 1 payroll record per employee (realistic values)
  - 20 POS transactions spread across 5 aisles with varied discount types
- Flash: "Demo data reseeded (10 employees, 10 payroll records, 20 POS transactions)."
- Only visible to `user_type = admin`.

### 11.4 Dummy-Fill button (teal, 🎲 icon)

Appears in the actions row of three pages when `show_dummy_buttons = ON`:

- **Employee Registration** — `action=dummy` → fills every field with random realistic values from these pools:
  - First names: `Juan Maria Jose Ana Pedro Carla Antonio Rose Luis Ella Rafael Sofia Marco Isabella Francisco` (randomized)
  - Middle/Last names: Filipino surname pool (`Santos Cruz Reyes Garcia Mendoza Fernandez Ramos Dela Cruz Aquino Torres Castillo Villanueva`)
  - DOB: random date between 1970-01-01 and 2003-12-31
  - Gender, Civil Status: random from valid options
  - Department: `Computer Engineering / Accounting / Human Resources / Marketing / Operations / Internal Medicine`
  - Designation: `Chairperson / Faculty / Admin / Chief Operating Office / Resident`
  - Employee Number: unused random `1\d{7}` (verified against DB)
  - Contact: `+63 9XX XXX XXXX` with random digits
  - Email: `firstinitiallastname@seri.ph`
  - Address: random street number + Cavite city pool (`Imus / Dasmariñas / Bacoor / Tagaytay / Silang`)
- **Payroll** — `action=dummy` → **requires** an employee loaded first. Fills:
  - `basic_rate`: 300–800 (integer), `basic_hours`: 120–160
  - `hono_rate`: 0 or 100–300, `hono_hours`: 0 or 10–30
  - `other_rate`/`hours`: usually 0, 20% chance 100–200 × 5–15
  - `sss_contribution` ≈ 1500, `philhealth_contribution` ≈ 500, `pagibig_contribution` ≈ 300, `tax_contribution` 2000–3000
  - Loans: 50% chance zero, 50% chance small amounts (500–2000)
  - Immediately toggles `show_gross` + `show_net` to true so both summary tiles render on the next GET.
- **User Account** — `action=dummy` → **only works in Create mode**. Generates:
  - username = `firstname.lastname` (lowercase, unique-checked against DB with a `_2`, `_3` suffix if taken)
  - First/Middle/Last/Suffix from the same pools as Employee Registration
  - Password: `Password` + 4 random digits, e.g. `Password3417` — flashed to a toast ("Dummy password: Password3417 — copy it before saving") so the admin can note it before SAVE hashes it.
  - User type: 60% cashier / 30% hr / 10% admin
  - User status: active

### 11.5 Audit Log page (`pages/audit_log.php`)
Nav location: **Administration** section, below Settings. Heading: "Audit Log".

Table columns: **When · Who · Action · Table · Row · Summary**, newest first. Search box (same `.search-form` component) filters by `summary ILIKE %q%` or `action = q.upper()` or `table_name ILIKE %q%`. Pagination: 50 per page. POST search logs to `report_queries` (type = `audit`). Only visible to `user_type = admin`.

### 11.6 Done when
- `/?page=settings` renders all 10 settings with their current values and persists changes to `user_settings`.
- Toggling `show_dummy_buttons` OFF removes the Fill-with-dummy-data button from the three pages on next render.
- Dark mode swaps the whole UI including sidebar, nav header, tables, forms — nothing is visibly broken in Dark.
- Changing `brand_name` updates sidebar, login card, and `<title>` immediately.
- `default_landing` is honored on the next login redirect.
- `auto_logout_min` fires correctly (tested at 1 minute by temporarily changing the setting).
- `confirm_unsaved` prompts when navigating away from a dirty Employee Reg / Payroll / User Account form.
- `peso_format`, `currency_symbol`, `date_format` propagate through every peso() and fmt_date() call.
- Dummy-fill button on Employee Registration produces a valid record with a unique employee_no; on Payroll computes Gross/Net correctly; on User Account generates a usable username/password pair (password flashed to admin).
- Reset / Seed Demo Data wipes + reseeds exactly as described, and the Settings page shows an updated summary row after the action.
- Every SAVE/UPDATE/DELETE across Phases 1–8 appends an `audit_log` row and shows up on `/?page=audit_log`.
- Non-admin users cannot see Settings, Audit Log, or the Reset button (nav items hidden + guards on each page).

---

## PHASE 12 — STORE OPERATIONS + POLISH + MOBILE

Everything added after Phase 11 landed, grouped by feature area so each slice can be implemented independently of the others.

### 12.1 Brand rename → "Yubee"

- `brand_name()` default is `"Yubee"` (not SE-RI'S Choice Enterprise).
- `brand_short()` and `brand_initial()` are driven by it (`Yubee` / `Y`).
- Existing `user_settings.brand_name` rows are migrated to `Yubee` on apply.
- `config.php` `app_name` also set to `Yubee`.
- Any user can still override via Settings → System brand name; this is just the default.

### 12.2 New role: `accountant`; HR loses Payroll access

| Role | Sidebar scope |
|---|---|
| **admin** | everything (unchanged) |
| **cashier** | Dashboard, POS Terminal, POS Sales Report, Logout *(Products removed — inventory is admin-only now)* |
| **hr** | Dashboard, Employee Registration, Employee Report, Logout *(Payroll + Payroll Report removed)* |
| **accountant** | Dashboard, Payroll, Payroll Report, **Employee Report** *(read-only reference for looking up employee numbers before computing payroll)*, Logout |

- `role_pages()` central map holds all four roles; add a role or a page in one place.
- `first_allowed_page()` has role-specific landings: cashier → `pos`, hr → `employee_report`, accountant → `payroll`, admin → `dashboard`.
- User Account form's User Type select includes `Accountant`.

### 12.3 Mobile responsive layout (iOS / Android / small desktop)

- Sidebar slides in as an overlay on screens ≤ 900px with a dimmed backdrop; tap backdrop or a nav link to dismiss.
- Mobile JS toggles `.sidebar-open` on `<body>`; desktop keeps the existing `.sidebar-collapsed` behavior.
- Nav header collapses progressively: at ≤ 900px the keyboard hint, store picker, and avatar hide; at ≤ 640px the search box hides entirely.
- `.app-content` padding tightens, page-head rows stack, buttons wrap, tables scroll horizontally.
- Form grids (`.form-grid-2`, `.form-grid-4`) collapse to single column at ≤ 640px.
- POS product grid goes 2-col at ≤ 640px, 1-col at ≤ 420px; aisle tabs scroll horizontally.
- Payroll grid, Employee/User forms, autosuggest menus all collapse cleanly.
- All `.btn` / `.btn-outline` have `min-height: 44px` on mobile (Apple HIG + Material tap-target rule).
- Impersonation banner wraps on small screens.

### 12.4 Global search (nav header → results page)

- `pages/search.php` renders grouped results across **products, employees, POS transactions, payroll records, users**.
- Every group is **role-filtered via `allowed_pages()`** — cashiers don't see employees/users/payroll; HR doesn't see products/transactions; accountant sees payroll + employees.
- Each row has an "Open" action that links to the correct destination for the user's role (edit page if they have it, filtered report otherwise).
- Nav header input is wrapped in `<form method="GET" action="index.php">` with a hidden `page=search` field; pressing Enter opens the results page with `?q=<term>`.
- Keyboard hint badge is `⏎` (Enter).

### 12.5 Nav search autosuggest dropdown (type-ahead)

- JSON endpoint `pages/api_search.php` returns up to 5 matches per category — role-filtered the same way as the full results page.
- `app.js` `initGlobalSearch()` debounces at 160ms, hits the endpoint, renders a dropdown anchored to the input.
- Each suggestion row: icon · bold label (with `<mark>` highlighting of the matched letters) · sub-line · uppercase type pill.
- **Keyboard navigation**: ↓ / ↑ move cursor, Enter opens the highlighted row, Esc closes, ↑ from first item returns focus to the input.
- Empty-state row: "No matches — press Enter to open the full search."
- Sticky "↵ See all results for …" row at the bottom falls through to the full `pages/search.php` page.

### 12.6 Photo preview on Employee Registration

- Replace the "Choose File / No file chosen" filename line with a 180×180 preview box.
- When a file is selected, FileReader loads it into `<img>` inside the preview box; button label flips from "Choose Photo" → "Change Photo".
- "Remove photo" link clears the input and reverts to the "No photo selected" placeholder.
- In Edit mode, an existing `photo_upload` path renders into the preview on page load so the admin sees the current photo immediately.

### 12.7 Logout page UX — Dashboard is the primary action

- Direct GET of `/?page=logout` when already signed in no longer defaults to logging out.
- Primary button is the orange **"← Go to Dashboard"** linking to `first_allowed_page()` for the user's role.
- Secondary outlined button **"Log out instead"** POSTs the real logout.
- The sidebar's Logout item still opens the confirm modal straight away — this page only matters for direct URL / bookmark hits.

### 12.8 Employee Report — Edit + Delete per row

- New `Actions` column with a pencil (`✎`) linking to `?page=employee_register&edit=<id>` and a trash (`🗑`) button wired to the global confirm modal.
- `action=delete` handler verifies no `payroll_records` reference the employee (FK-safe); if any exist, the delete is refused with a friendly toast telling admin to clear the payroll records first.
- Hard-delete only runs when no FK references remain; audit entry written either way.

### 12.9 Employee Registration — edit mode

- `?page=employee_register&edit=<id>` loads the employee row into the form.
- Page title swaps to "Edit Employee"; form title to "EDIT EMPLOYEE INFORMATION"; primary button to "Update".
- Dummy-fill button is hidden in edit mode.
- A "Back to list" link next to Cancel returns to Employee Report without saving.
- Cancel in edit mode redirects to Employee Report (not to an empty new form).
- Update preserves the existing photo if no new file is uploaded; writes `audit_log` with `UPDATE employees`.

### 12.10 Payroll Report — Delete per row

- Trash (`🗑`) button on every row alongside the existing Edit pencil.
- Confirm modal copy: `Delete payroll record #<id> for <First Last> (<employee_no>)? Net income <peso>. This cannot be undone.`
- On confirm, deletes the `payroll_records` row and writes an audit entry including net income and paydate.

### 12.11 POS Terminal — smooth AJAX for +/− / add / remove / discount change

- Vanilla JS inside pos.php (no jQuery dependency) binds a document-level `click` listener for `add`, `increase`, `decrease`, `remove` buttons.
- Clicked button's name=value is injected into `FormData(form)` and POSTed via `fetch()`.
- Response HTML is parsed with `DOMParser`; only `.pos-grid` and `.order` are swapped in via `replaceWith()`.
- Scroll position is captured before the request and restored after the swap so the user's viewport never shifts.
- **Discount radio** uses the same AJAX helper (`smoothUpdate()`) — changing a discount no longer reloads the page.
- Graceful fallback: if `fetch` / `FormData` / `DOMParser` are missing, falls through to native form submit with scroll saved to sessionStorage and restored on next GET.
- For actions that **intentionally** reload (CALCULATE, SAVE, UPDATE, NEW, LOAD): a `submit` listener saves `window.scrollY` to sessionStorage keyed per aisle, and a `DOMContentLoaded` restore pins it back after the reload, with a second apply on `load` to counter late-image layout shift.
- `history.scrollRestoration = 'manual'` disables the browser's built-in heuristic which doesn't work after POST-redirect-GET.
- Visual polish: `body.pos-updating` dims the two swapped sections to 0.6 opacity + disables pointer events during the request; `.card.prod.is-busy` scales the clicked card slightly; new in-cart badge pops with a 180ms scale animation.

### 12.12 Product inventory (stock tracking) — admin only

**Schema** (`migrations/009_product_stock.sql`):
```sql
ALTER TABLE products ADD COLUMN IF NOT EXISTS stock INTEGER NOT NULL DEFAULT 0;
UPDATE products SET stock = 100 WHERE stock = 0;   -- seed existing products
```

**Products page (admin-only)**:
- Products list has a Stock column with colored badges (green ≥10, amber 1-9, red 0).
- Products form has a "Stock on Hand" integer input with non-negative validation.
- Audit summary includes stock: `"Created product 'X' (₱Y.ZZ, stock N)"`.
- **`require_admin()` guard** at the top of the page; `products` removed from the cashier role's `role_pages()` list.

**POS Terminal**:
- Each product card renders an `X in stock` badge (green/amber/red) and the title attribute shows `(N left)`.
- Out-of-stock products render dimmed (55% opacity), HTML-disabled, un-clickable, and labeled "Out of stock".
- **On SAVE** (`insert_tx`): inside a single DB transaction, locks `products` rows with `SELECT … FOR UPDATE`, verifies `stock >= qty` for each item, inserts the transaction + items, and decrements stock. All-or-nothing commit.
- **On UPDATE** (`update_tx`): computes per-SKU delta (`new_qty − old_qty`), re-validates positive deltas against current stock, applies deltas (adds stock back if quantity was reduced).
- **Oversell blocked**: attempting to save more units than stock available throws `RuntimeException("Not enough stock of 'X': need N, only M available.")` → caught, flashed as toast, nothing persists.

### 12.13 Payroll compute buttons — independent, dummy-fill no auto-reveal

- **GROSS INCOME button** → sets `show_gross = true`, reveals only the Gross tile, toast "Gross Income computed."
- **NET INCOME button** → sets `show_net = true`, reveals only the Net tile, toast "Net Income computed."
- Each button is independent — user can click one or both; each tile displays `—` until its button is pressed.
- **Dummy-fill** no longer auto-reveals either tile; it only prefills the rates/hours/deductions and the user must still click the compute buttons.
- Server-side math still runs on every submit (PHP-only per the project rules) — buttons are explicit reveal triggers, not recalculators.

### 12.14 Done-when for Phase 12

- Brand everywhere reads "Yubee" by default; override still works via Settings.
- Cashier login lands on POS; HR login lands on Employee Report; accountant login lands on Payroll; admin lands on Dashboard. Each role's sidebar shows only their allowed sections.
- A cashier logging into the system cannot access `/?page=products` or `/?page=payroll` by typing the URL — redirected to first allowed page.
- Accountant can reach Employee Report (read-only — no Edit/Delete buttons visible because that logic also respects role access; accountant can't delete employees).
- POS +, −, add, remove, and discount change all update instantly without reload or scroll jump; refreshing after a SAVE does not duplicate the sale.
- Trying to save a POS order with 200 units of a product that only has 98 in stock produces the "Not enough stock" toast and nothing persists.
- Changing stock on a Product's edit form and re-rendering the POS immediately shows the new "X in stock" badge.
- Employee Report's trash button refuses to delete an employee who has payroll records.
- Payroll Report's trash button removes a payroll record with the right confirm copy and audit entry.
- Employee Registration's photo field shows the picture as you choose it, no filename text visible.
- Logout URL defaults to "Go to Dashboard", not immediate logout.
- Dashboard / POS / forms all render cleanly at 360px width; the sidebar slides out over content on mobile.
- Nav search dropdown opens with real suggestions after typing ≥ 2 chars; arrow keys navigate; Esc closes.

---

## PHASE 13 — BRAND IDENTITY + REPORTING + POLISH

Everything that landed after Phase 12. Each sub-section is independent and can be
re-run in isolation. Items marked ★ were in-session changes without a dedicated
phase number before this prompt was updated.

### 13.1 ★ Yubee brand identity — hexagonal bee logo

- New asset: `site/assets/img/yubee-logo.svg` — a pointy-top hexagon with an
  amber→orange gradient fill, navy outline, and a stylized bee (yellow body, three
  black stripes, two translucent wings, antennae with dot tips, two eyes).
- Sidebar brand mark (`partials/sidebar.php`) renders the SVG via `<img>` when
  `brand_name()` contains "yubee" (case-insensitive); falls back to the first
  letter in `.sidebar-brand-mark` otherwise.
- Login card brand mark (`auth/login.php`) does the same, and the login card
  title reads from `brand_short()` instead of the hardcoded "SE-RI'S Choice" text.
- Nav-header store picker (`partials/nav_header.php`) shows `brand_short()`
  instead of "SE-RI'S Store".
- CSS: `.sidebar-brand-mark:has(img)` and `.auth-brand-mark:has(img)` strip the
  orange background when an `<img>` is present; the auth version gets a soft
  orange drop-shadow for depth.

### 13.2 ★ Payroll search prefills existing payroll record

- In `pages/payroll.php`, when `action=search` finds an employee, the handler now
  looks up the most recent `payroll_records` row for that employee (`ORDER BY
  paydate DESC NULLS LAST, id DESC LIMIT 1`). If found: prefills every
  income/deduction field, flips both Gross/Net summary tiles on, and sets
  `editing_id` so the UPDATE button edits that row instead of creating a
  duplicate. Toast reads "existing payroll record #N prefilled."
- If no prior payroll exists the behavior is unchanged (blank fields, SAVE
  creates a new record).
- `$d = $fresh_draft()` is also called when the employee number is not found, so
  stale income values from a prior load don't persist.

### 13.3 Low-stock widget on Dashboard

- `pages/dashboard.php` queries `products` where `stock <= low_stock_threshold`
  (admin setting, default 9) limited to 6 rows, ordered by stock ASC.
- New card `Low Stock` in the dash grid: badge per row (`stock-badge ok|low|out`
  — reuses the Phase 12.12 POS palette). Header sub-line also shows a red
  `N out of stock` chip when any product is at zero.
- Empty-state copy: "All products above the low-stock threshold."

### 13.4 Payroll autosuggest on Employee Number

- The Employee Number input on `pages/payroll.php` gains `data-autosuggest=
  "employees"` + `data-fill-targets="employee_no"` and an `.autosuggest-menu`
  sibling. Reuses the existing `pages/api_employees.php` endpoint and
  `initAutosuggest()` in `assets/js/app.js` — no new JS or endpoint needed.
- The menu dims and tags archived employees are **excluded** from suggestions
  (see 13.8). Picking a suggestion fills the search input; the admin then
  presses SEARCH to actually load the employee.

### 13.5 Photo preview on User Account

- When the current draft on `pages/user_account.php` is linked to an employee
  (`$d['employee_no']` non-empty), the page queries `employees.photo_upload` for
  that number and renders it inside the circular photo placeholder.
- CSS: `.user-account-photo` gets `overflow: hidden` and `flex: 0 0 140px`;
  `.user-account-photo.has-image` strips the muted background and
  `.user-account-photo img` fills the circle with `object-fit: cover`.
- No new upload plumbing on User Account — this page just mirrors what HR
  already uploaded on Employee Registration.

### 13.6 Settings: Paydate default + Low-stock threshold

- Two new keys added to `pages/settings.php`'s `$SETTING_KEYS` /
  `$DEFAULTS` arrays and rendered in a new `HR & Inventory Defaults` section:
  - `paydate_default`: `blank | today | next_15 | next_eom` (default `next_15`).
    Prefills the Paydate field on Employee Registration for **new records
    only** (edit mode keeps the stored value). Resolved in the GET branch of
    `pages/employee_register.php` via `date('Y-m-15', strtotime(...))` /
    `date('Y-m-t')`.
  - `low_stock_threshold`: integer 0–999 (default `9`). Drives the Dashboard
    widget query and the "X units or fewer" sub-line.
- `brand_name` default in the `$DEFAULTS` map is now `"Yubee"` to match
  `bootstrap.php`.

### 13.7 CSV export on all four report pages

- New helper `csv_download(string $filename, iterable $rows, ?array $headers =
  null): void` in `bootstrap.php`. Streams `text/csv` with a UTF-8 BOM so Excel
  renders accented names correctly, uses `fputcsv`, and `exit`s. Ignores active
  output buffers so flash/layout partials don't pollute the download.
- Each report page (`sales_report`, `employee_report`, `payroll_report`,
  `audit_log`) handles `?export=csv` in its GET branch, re-running the current
  filter query (ILIKE pattern honored) and handing rows to `csv_download()`.
  Filenames: `yubee-sales-YYYYmmdd-HHMM.csv`, etc.
- Each page's header strip is wrapped in a new `.report-actions` flex row that
  holds the existing search form + an `⤓ Export CSV` outline button pointed at
  the same page with `export=csv` and the current `q` query string.
- CSV export is **not** logged to `report_queries` — only the search POST is.
  Downloading never redirects.

### 13.8 Soft-archive employees (replaces hard-delete when FK-blocked)

- New migration `migrations/010_employee_archive.sql`:
  ```sql
  ALTER TABLE employees ADD COLUMN IF NOT EXISTS archived    BOOLEAN NOT NULL DEFAULT FALSE;
  ALTER TABLE employees ADD COLUMN IF NOT EXISTS archived_at TIMESTAMPTZ;
  CREATE INDEX IF NOT EXISTS idx_employees_archived ON employees(archived);
  ```
- `pages/employee_report.php` handler extended:
  - `action=delete` now auto-archives when `payroll_records` reference the row
    (no more hard-refuse). If no FK references exist, it hard-deletes as before.
  - `action=archive` is explicit soft-archive; `action=unarchive` restores.
- List query gains a `show=active|archived|all` filter via `?show=`. The sub-head
  shows a link to toggle between active/archived views when any archived rows
  exist.
- Actions column replaces the single trash button with:
  - Active row: `✎ Edit · 📦 Archive · 🗑 Delete` (delete falls through to
    archive when blocked by FKs).
  - Archived row: `archived` badge + `↩ Restore` button only.
- `pages/api_employees.php` filters out archived rows (`WHERE archived = FALSE`)
  so the User Account picker and Payroll autosuggest never suggest archived
  staff.
- `pages/payroll.php` search explicitly rejects archived employees with a toast:
  "Employee 'X' is archived. Restore them from Employee Report first to run new
  payroll." Payroll history for archived employees remains visible on Payroll
  Report and in each payslip.

### 13.9 Printable payslip

- New route `payslip` → `pages/payslip.php`, in both `admin` and `accountant`
  role lists (`bootstrap.php::role_pages`).
- URL: `?page=payslip&id=<payroll_id>` (Payroll Report's rows link to it from a
  new 🧾 icon action; opens in a new tab).
- Standalone HTML document (no sidebar / nav header / layout.php). Inline
  print-friendly CSS with `@page { size: A4; margin: 14mm; }` and a `@media
  print` block that hides the action bar.
- Content: brand mark, payroll meta (id + paydate + generated timestamp),
  employee block (name, employee_no, dept, designation, status, civil, deps,
  address), income table (rate · hours · amount per component + Gross), two-up
  deductions table + Total Deductions, three summary tiles (Gross / Deductions /
  Net — Net in orange), signature lines (employee + authorized signatory), and a
  footer with record id.
- Loads with a 300ms-delayed `window.print()` so the admin can either print
  immediately or cancel to just view.

### 13.10 Nav-header avatar dropdown

- `partials/nav_header.php` replaces the plain `<div class="nav-avatar">` with a
  `<button>` toggling a `<div class="nav-avatar-menu" role="menu">`.
- Menu content: header line (full name + "username · role"), `◉ My Account`
  (visible to anyone with user_account access), `⚙ Settings` (admin only),
  `⌨ Keyboard shortcuts` (opens the 13.11 legend), separator, `⇥ Log out` (red,
  reuses the sidebar's `#form-logout` + confirm modal flow).
- `initAvatarMenu()` added to `assets/js/app.js`: click toggles, outside click
  closes, Esc closes, `aria-expanded` kept in sync.
- CSS: `.nav-avatar-wrap`, `button.nav-avatar`, `.nav-avatar-menu`,
  `.nav-avatar-head`, `.nav-avatar-item`, `.nav-avatar-sep`, `.nav-avatar-danger`
  — all using design tokens.

### 13.11 Keyboard shortcuts legend

- `initKbdShortcuts()` in `assets/js/app.js` listens for `?` anywhere (outside
  form fields / contentEditable) and opens a modal overlay listing:
  - `?` open shortcuts
  - `/` focus global search (`#globalSearch`)
  - `Esc` close dialogs / menus / autosuggest
  - `Enter` in nav search → full results page
  - `↑ / ↓` navigate suggestions
  - `Ctrl / ⌘ + P` print payslip
- `[data-kbd-shortcuts]` elements (used by the avatar menu item) also open the
  legend.
- Dialog markup is created in JS; dismisses on backdrop click, close button, or
  Esc.
- CSS: `.kbd-overlay`, `.kbd-dialog`, `.kbd-dialog dl` (110px label column +
  content column), `.kbd-foot`.

### 13.12 Dark-mode sweep

A focused pass against `[data-theme="dark"]` for the new Phase 13 UI:
- `.nav-avatar-danger` uses lighter red text + translucent hover background.
- `.low-stock-item` uses the muted background token.
- `.kbd-dialog dt` key chip picks up the dark muted background.
- `.report-actions .btn-outline` stays transparent on dark.
- `.sidebar-brand-mark img` / `.auth-brand-mark img` get a mild `brightness
  (1.05)` so the yellow bee stays legible against the dark card.
- `.user-account-photo.has-image` and `.autosuggest-menu` background/border
  pinned to dark surface tokens.

### 13.13 Dummy-data pool expansion

Pools in `bootstrap.php` roughly doubled:
- First names: 20 → 40+ (adds `Beatrice`, `Christian`, `Dominic`, …, `Zyra`).
- Last names: 20 → 40+ (adds `Alonzo`, `Bernardo`, …, `Zamora`).
- Departments: 8 → 20 (adds IT, Finance, Sales, Logistics, Pediatrics, Nursing,
  Civil Eng., Architecture, R&D, Procurement, …).
- Designations: 8 → 20 (adds Assistant Professor, Instructor, Senior Officer,
  Officer, Analyst, Specialist, Coordinator, Associate, Manager, Director,
  Consultant, Intern).
- Cavite cities: 8 → 20 (adds General Trias, Tanza, Rosario, Noveleta, Carmona,
  Amadeo, Indang, Mendez, Naic, Ternate, Maragondon, Alfonso).
- New helpers: `dummy_zip()` (4-digit string with leading zeros) and
  `dummy_street()` (street number + Filipino surname/hero street name +
  realistic type).
- `pages/employee_register.php` dummy fill uses `dummy_street()` and
  `dummy_zip()` instead of inline arrays; existing calls in `settings.php` and
  `user_account.php` just pick from the expanded pools automatically.

### 13.14 Done-when for Phase 13

- Login card, sidebar, and nav-header store picker all show the Yubee
  hexagonal-bee logo / brand name; changing `brand_name` in Settings to
  something else flips every spot back to the letter fallback + the new name.
- Searching an existing-payroll employee on `?page=payroll` fills income and
  deduction fields and enables UPDATE; searching a new employee leaves them
  blank; searching an archived employee shows the restore-required toast.
- Dashboard shows a Low Stock card with at most 6 items at or below the
  threshold, correctly colored, and the chip reads "N out of stock" when any
  product is zero.
- Typing ≥ 2 characters into the Payroll Employee Number input opens the shared
  autosuggest dropdown with employee matches; picking one fills the input.
- Loading a user_account row for an employee with an uploaded photo shows the
  photo in the big circle.
- Setting `paydate_default = next_15` and opening a fresh Employee Registration
  prefills the Paydate field with the next 15th of the month; edit mode is
  unaffected.
- Each of the four report pages has an `⤓ Export CSV` button that downloads a
  UTF-8 CSV of the current (filtered) view and does not navigate away.
- Clicking 🧾 on a Payroll Report row opens `/?page=payslip&id=<id>` in a new
  tab with the payslip rendered and the print dialog raised; `@media print`
  hides the action bar.
- Archiving an employee with payroll history keeps the employee in the archived
  tab, out of the active list, out of the autosuggest, and blocks new payroll;
  restoring reverses all of that. Deleting an employee with no payroll history
  still hard-deletes.
- Clicking the nav avatar opens a dropdown with My Account / Settings (admin
  only) / Keyboard shortcuts / Logout.
- Pressing `?` outside a form field opens the shortcuts dialog; `/` focuses the
  nav search.
- Toggling Settings → Theme to Dark leaves no obviously-broken region
  (dropdown, low-stock card, kbd dialog, autosuggest, avatar menu, payslip).
- Dummy-fill on Employee Registration and User Account pulls from the enlarged
  pools; multiple fills produce visibly varied names, departments, cities, and
  street addresses.

---

## PHASE 14 — OPERATIONS + SELF-SERVICE + GOVERNANCE

Expands the daily workflow (POS receipts, bulk payroll), gives admins tools for
user support and data governance (password reset, JSON backup/restore, role
matrix), and makes the Dashboard more informative (7-day sales chart + birthday
reminders). Everything stays within the locked stack: pure PHP, PDO, no
JavaScript frameworks, no external HTTP calls.

### 14.1 POS receipt (printable, admin + cashier)

- New route `receipt` → `pages/receipt.php`. Opens in a new tab via the 🧾
  icon on each Sales Report row; URL is `?page=receipt&sale_id=0001`.
- Standalone HTML document (no sidebar / nav / layout). Mirrors the payslip
  pattern from 13.9: inline monospace-forward CSS sized to a 72mm thermal
  receipt (`@page { size: 72mm auto; margin: 0 }`), auto-raises
  `window.print()` 300ms after load.
- Content: brand short-name + aisle + timestamp · meta (Sale ID, Cashier,
  Discount) · item rows (qty × name / unit price / line total) · totals
  (Subtotal, Discount %, TOTAL in orange, Cash Given, Change) · thank-you
  footer with timestamp.
- Role access in `bootstrap.php::role_pages`: added to `admin` and `cashier`
  rows. HR / Accountant cannot open receipts.

### 14.2 Bulk Payroll Run (admin + accountant)

- New sidebar item under Payroll → "Bulk Payroll Run" with icon `⇶`. Route
  `payroll_bulk` → `pages/payroll_bulk.php`; added to the admin and accountant
  rows of `role_pages()`.
- Two-step flow stored in `$_SESSION['payroll_bulk']`:
  1. **Setup**: Paydate (defaults to today) + baseline Rate / Hours / SSS /
     PhilHealth / Pag-IBIG / Tax. Hit `Preview run →`.
  2. **Preview**: One row per active (non-archived) employee, every field
     pre-filled with the baseline numbers but editable per row. Checkbox per
     row (default on) + a `Check all` master checkbox.
- `✓ Commit run` opens the shared confirm modal; on confirm a single DB
  transaction inserts one `payroll_records` row per checked employee. All-or-
  nothing — any insert error rolls the whole batch back and nothing changes.
- Writes one `audit_log` row at the batch level (`INSERT payroll_records bulk`)
  with the paydate, saved count, and skipped count.
- Flash on completion: "Bulk payroll complete · N record(s) saved · M skipped."
  Redirects to Payroll Report.

### 14.3 Admin-initiated password reset + forced change

- Migration `migrations/011_users_must_change.sql`:
  ```sql
  ALTER TABLE users ADD COLUMN IF NOT EXISTS must_change_password BOOLEAN NOT NULL DEFAULT FALSE;
  ```
- User Account list row gains a `🔑 Reset` outline button (admin only,
  hidden on the admin's own row). Opens the shared confirm modal; on confirm
  posts `action=reset_password&id=<n>`.
- Handler in `pages/user_account.php`:
  - Generates a temp password: `"Yubee" . random_int(1000,9999)` (e.g. `Yubee3417`).
  - `bcrypt`s it, updates `users.password_hash`, sets
    `must_change_password = TRUE`.
  - Flashes the temp password **once** to the admin (so they can copy-paste it
    to the user over Slack / email). Writes an audit row.
- Forced change intercept in `index.php` (runs after `require_login()`, before
  the role guard):
  ```php
  if ($page !== 'logout' && !empty(current_user()['must_change_password'])) {
    if (!($page === 'user_account' && ($_POST['action'] ?? '') === 'change_password')) {
      require __DIR__ . '/auth/force_password.php'; exit;
    }
  }
  ```
- New blocker page `auth/force_password.php`: Yubee-branded auth card ("Set a
  new password · Required before continuing") with new / confirm inputs
  (`minlength=6`, must match). Posts `action=change_password` back to
  user_account.php which clears the flag and redirects to Dashboard.
- Logout is always reachable from the blocker.

### 14.4 Dashboard · Sales chart (last 7 days)

- Pure inline SVG. No chart library, no JS. `pages/dashboard.php` runs one
  query (`generate_series(0, 6)` joined against `transactions`) and draws:
  - A soft orange gradient area under the line.
  - A 2.5px orange polyline connecting 7 daypoints.
  - Dotted horizontal gridlines (3 of them).
  - A `<circle>` per day with a native SVG `<title>` tooltip ("Dec 2 — ₱4,320.00 (7 tx)").
  - X-axis day labels ("Dec 1", "Dec 2", …).
  - Y-axis label at the top showing the week's max day total.
- Sub-header reads totals across the window: "₱N across X transaction(s)."
- Empty state: "No sales in the last 7 days." when every day is zero.
- CSS: one rule — `.sales-chart { width: 100%; height: auto; display: block; }`.
  Colors reference design tokens (`var(--color-brand)`,
  `var(--color-border)`, `var(--color-text-muted)`), so dark mode inherits.

### 14.5 Dashboard · Birthday widget

- Query: pulls up to 6 non-archived employees whose `date_of_birth` MMDD falls
  anywhere in the next 7 days inclusive, using `generate_series(0, 6)` to
  dodge year-boundary and Feb 29 edge-cases.
- Renders as a card alongside Low Stock, reusing the `.low-stock-list` /
  `.low-stock-item` markup so no new CSS is needed. Each row shows
  "First Last · employee_no · Department" and a green badge with "Mon DD"
  (localized short month).
- Sub-header: "N employee(s) celebrating in the next 7 days."
- Empty state: "No birthdays this week. Enjoy the quiet. 🎉"

### 14.6 JSON backup & restore (admin only)

- New sidebar item under Administration → "Backup & Restore" (icon `⇅`).
  Route `backup` → `pages/backup.php`; added to admin's `role_pages()` row.
- Covers nine tables in dependency order: `users`, `employees`, `products`,
  `transactions`, `transaction_items`, `payroll_records`, `user_settings`,
  `report_queries`, `audit_log`.
- **Export**: `?page=backup&action=export` streams a single
  `yubee-backup-YYYYmmdd-HHMM.json` file. Clears output buffers, sets
  `application/json` + `Content-Disposition: attachment`, writes
  `{meta: {generated_at, version, brand}, tables: {<name>: [rows]}}` with
  `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`.
- **Restore**: HTML form with `enctype="multipart/form-data"` + the shared
  confirm modal. Handler validates the JSON shape, opens one DB transaction,
  `TRUNCATE … RESTART IDENTITY CASCADE`s every table in reverse order, then
  replays each row with a prepared `INSERT`. After each table it resets the
  SERIAL id sequence via `setval(pg_get_serial_sequence(table, 'id'), MAX(id))`.
- All-or-nothing: on any PDO exception the transaction rolls back and nothing
  on disk or in the DB changes. Writes an audit entry either way.
- Uploaded photos / product images on disk are not touched (only DB rows).

### 14.7 Role access matrix (admin diagnostic)

- New sidebar item under Administration → "Role Access" (icon `⎒`). Route
  `role_access` → `pages/role_access.php`; added to admin's `role_pages()` row.
- Read-only table: rows are every page key reached from any role (union of
  `role_pages()`), columns are the four roles. Shows ✓ in green when the role
  can access the page, — in muted gray otherwise.
- Pulls its data **live** from `role_pages()`, so edits to that one function
  are reflected on next page load with no further wiring. Includes a one-line
  footer explaining that `bootstrap.php::role_pages` is the single source of
  truth.

### 14.8 Housekeeping

- `index.php` route table extended with `receipt`, `payroll_bulk`, `backup`,
  `role_access`.
- `bootstrap.php::role_pages()` updated:
  - `admin` gains `payroll_bulk`, `receipt`, `backup`, `role_access`.
  - `cashier` gains `receipt`.
  - `accountant` gains `payroll_bulk`.
  - `hr` unchanged.
- CLI migration runner: `php migrate.php` from the `site/` directory.

### 14.9 Done-when for Phase 14

- Each row of POS Sales Report has a 🧾 icon that opens
  `?page=receipt&sale_id=X` in a new tab, auto-raises the print dialog, and
  prints onto 72mm paper cleanly (no sidebar, no action bar, items + totals).
- Bulk Payroll Run shows every active employee with baseline rates editable
  per row; unchecking Juan and committing writes payroll records for everyone
  else and skips him. Audit log shows the batch entry.
- Admin clicks 🔑 Reset on another user's row; a toast reveals a temp
  password like `Yubee3417`. Logging in as that user immediately hits the Set
  New Password blocker — no sidebar, no nav, every other URL redirects back to
  it until the password is changed; then Dashboard loads normally.
- Dashboard shows a 7-day sales line chart with values, dots, and tooltips —
  renders even when every day is zero (shows the empty state).
- Dashboard birthdays card lists 0–6 employees with upcoming birthdays this
  week, newest date first.
- Admin exports `yubee-backup.json`, wipes everything via Settings → Danger
  Zone reseed, then Restore uploads the file and all tables refill with the
  exact pre-reseed row counts; sequences work (next INSERT doesn't collide on
  id).
- Role Access matrix shows ✓ / — for every page-role pair, driven only by
  edits to `role_pages()`.
- No non-admin user can reach Backup, Role Access, or the reset-password
  button on another user's row (URL forgery is caught by `can_access()` and
  the per-action admin check).

---

## HOW TO PROMPT

When you want to build a phase, say:

> **"do phase N"**

I will then:
1. Read the matching phase section above.
2. Write/modify only the files listed in that phase.
3. Run the migration SQL if not already applied.
4. Confirm the "Done when" checklist is satisfied.
5. Ask if you want to continue to phase N+1.

Phases must be built in order: **0 → 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9 → 10 → 11 → 12 → 13 → 14**. Later phases depend on earlier ones (every page needs Phase 0; Payroll Report needs Payroll; Sales Report needs POS Terminal; the Audit Log + dummy-fill in Phase 11 instrument the handlers from Phases 1–8, so those must exist first; Phase 12 polish layers on top of every previous phase; Phase 13 extends the reports, HR, and nav from Phases 3/5/6/7/8/11/12; Phase 14 extends POS, Payroll, Users, Dashboard, and adds admin governance tools).

If a design question comes up that this prompt doesn't settle, I will pause and ask one focused question rather than invent the answer.
