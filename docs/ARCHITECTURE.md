# School Ops — Architecture (Phases 1–4)

Multi-tenant school operations & fee management for budget private schools in Lahore.
Laravel 13 · PHP 8.3 · MySQL 8 (utf8mb4) · Sanctum · Inertia + React + Tailwind (Phase 3) · Dexie.js offline (Phase 4).

## Directory structure

`✅` = built (Phase 1–2) · `P3/P4` = phase that adds it.

```
school-saas/
├── app/
│   ├── Enums/                         ✅ String-backed enums (DB columns are VARCHAR, not MySQL ENUM)
│   │   ├── UserRole.php               super_admin | owner | clerk | teacher
│   │   ├── SchoolStatus.php  ChallanStatus.php  ChallanType.php  ChallanLineType.php
│   │   ├── FeeFrequency.php  PaymentMethod.php  CashDirection.php
│   │   ├── AttendanceStatus.php  LeaveType.php  StudentStatus.php
│   │   └── ExamType.php  MessageType.php  MessageStatus.php
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Platform/              P3  Super-admin: schools, subscriptions
│   │   │   └── Tenant/                P3+ Students, Families, Fees, Attendance, Exams, Cash, Payroll
│   │   ├── Middleware/
│   │   │   ├── ResolveTenant.php      ✅ /s/{school} → TenantContext, membership + status checks
│   │   │   ├── EnsureRole.php         ✅ role:owner,clerk
│   │   │   └── HandleInertiaRequests  P3
│   │   ├── Requests/                  P3  FormRequests (tenant-scoped exists rules)
│   │   └── Resources/                 P3  API resources for the offline sync endpoints
│   ├── Console/Commands/MarkOverdueChallans.php  ✅ fees:mark-overdue (scheduled 00:15 PKT)
│   ├── Jobs/
│   │   ├── Middleware/SetTenant.php   ✅ explicit tenant for platform-dispatched jobs
│   │   ├── GenerateChallansForFamilies.php ✅ 25 families per job inside a Bus::batch
│   │   ├── RenderChallanBatchPdf.php  P3
│   │   └── ImportSpreadsheet.php / ExportSchoolData.php   P3
│   ├── Models/
│   │   ├── Concerns/BelongsToSchool.php   ✅ global scope + create/update/delete guards
│   │   ├── Scopes/SchoolScope.php         ✅ fail-closed tenant filter
│   │   ├── TenantModel.php                ✅ base class (BelongsToSchool + HasFactory)
│   │   ├── School.php  User.php  MessageTemplate.php   ✅ not tenant-scoped
│   │   └── Family, Student, FeeChallan, FeePayment, … ✅ one model per table (51 total)
│   ├── Policies/                      P3
│   ├── Providers/
│   │   ├── AppServiceProvider.php
│   │   └── TenancyServiceProvider.php ✅ scoped TenantContext + queue Context hydration
│   ├── Services/
│   │   ├── Fees/FeeChallanService.php       ✅ batch generation, arrears carry-forward, cancel, overdue
│   │   ├── Fees/PaymentService.php          ✅ partial payments, allocation, advances, voids
│   │   ├── Fees/FeeCalculator.php           ✅ structure + overrides + sibling/concession discounts
│   │   ├── Fees/ChallanStatusResolver.php   ✅ status from amounts + due date
│   │   ├── NumberSequence.php               ✅ gap-free challan/receipt numbers (row lock)
│   │   ├── ActivityLogger.php               ✅ audit trail
│   │   ├── WhatsApp/DeepLinkBuilder.php     wa.me/92… links, EN/UR templates   P3
│   │   ├── Attendance/RollCallService.php   offline sync upsert (client_uuid)  P4
│   │   ├── Exams/ResultCalculator.php       totals, grades, positions          P4
│   │   └── Cash/CashRegisterService.php     daily closing                      P4
│   └── Support/
│       ├── Money.php                  ✅ PKR formatting ("PKR 3,500")
│       └── Tenancy/                   ✅ TenantContext, exceptions, tenant() helper
├── bootstrap/app.php                  ✅ middleware aliases; ResolveTenant runs before SubstituteBindings
├── config/filesystems.php             ✅ `r2` disk (Cloudflare R2, S3 driver)
├── database/
│   ├── factories/                     ✅ School, User, Family, Student, SchoolClass, Section, FeeHead, …
│   ├── migrations/                    ✅ 17 files, 57 tables (below)
│   └── seeders/                       ✅ PlatformSeeder + Demo/ (Lahore school, Oct–Dec 2026 fee history)
├── docs/ARCHITECTURE.md               ✅ this file
├── resources/
│   ├── js/                            P3  Inertia React pages, layouts, components
│   │   ├── Pages/{Fees,Families,Students,Attendance,Exams,Cash,Payroll}/
│   │   ├── offline/db.ts              P4  Dexie schema (rosters, classes, pending writes)
│   │   └── offline/sync.ts            P4  background sync queue
│   ├── views/print/                   P3  Blade print templates
│   │   ├── challan-a4.blade.php       3-copy landscape (Bank / School / Parent)
│   │   ├── receipt-thermal.blade.php  58mm / 80mm
│   │   └── report-card.blade.php      P4  EN + Urdu (Noto Nastaliq Urdu)
│   └── lang/{en,ur}/                  P3
├── routes/
│   ├── web.php                        ✅ /s/{school}/… tenant group
│   └── tenant/*.php                   P3+ per-module route files
└── tests/
    ├── Fixtures/                      ✅
    ├── Concerns/BuildsFeeSetup.php    ✅
    └── Feature/{Tenancy,Fees}/, DemoSeederTest ✅ 39 tests (SQLite + MySQL)
```

## Multi-tenancy

| Concern | Mechanism |
|---|---|
| Tenant resolution | `ResolveTenant` middleware reads `{school}` slug from `/s/{school}/…` |
| Read isolation | `SchoolScope` global scope via `BelongsToSchool`; **fails closed** (no tenant ⇒ `WHERE 1=0`) |
| Write isolation | `creating` stamps `school_id` from context and ignores user-supplied values; `updating`/`deleting` reject rows from another school; `school_id` can never change |
| Route-model binding | `ResolveTenant` is prepended before `SubstituteBindings`, so `{student}` from another school 404s |
| Access | user must belong to the URL's school (super admin excepted); suspended schools return 423 |
| URLs | `URL::defaults(['school' => …])`, so `route('fees.index')` needs no slug |
| Queues | school id rides in hidden `Context` and is restored in the worker (`Context::hydrated`) |
| Console / platform | `tenant()->runAs($school, fn …)` and `tenant()->withoutTenancy(fn …)` |
| Users | not globally scoped (login must find them before tenant is known); unique `(school_id, email)` / `(school_id, phone)` |

Every tenant table has a `school_id` FK (`ON DELETE RESTRICT`: a school with data cannot be hard-deleted by accident;
schools soft-delete) and every composite index starts with `school_id`.

## Schema conventions

- **Money** = whole PKR as `INT UNSIGNED` (line items are signed `INT`: discounts negative). No floats/decimals for currency.
- **Status/type columns** = `VARCHAR` + PHP enums (no `ALTER TABLE` to add a status).
- **Phones** stored as `923001234567` (wa.me format). **CNIC / B-Form** as 13 digits, no dashes.
- **Offline writes** carry a device `client_uuid` (`UNIQUE(school_id, client_uuid)`) → syncing twice is idempotent.
- **Financial rows are never deleted**: payments/cash entries are voided (`voided_at`, `voided_by`, `void_reason`), challans cancelled; FKs from allocations are `RESTRICT`.
- **Document numbers** (challan, receipt, admission, family code) come from `school_sequences` under a row lock: gap-free per school.
- `activity_logs` records discounts, voids, cancellations for fee-leakage audits.

## Tables (57)

| Domain | Tables |
|---|---|
| Platform | `schools`, `users`, `password_reset_tokens`, `sessions`, `personal_access_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` |
| Tenant infra | `school_sequences`, `activity_logs`, `holidays` |
| Academics | `academic_sessions`, `staff`, `school_classes`, `sections`, `subjects`, `class_subjects` |
| Families & students | `families`, `transport_routes`, `students`, `student_enrollments` |
| Fee setup | `fee_heads`, `fee_structures`, `student_fee_items`, `sibling_discount_rules`, `fee_concessions` |
| Challans | `challan_batches`, `fee_challans`, `fee_challan_items` |
| Payments | `fee_payments`, `payment_allocations` |
| Petty cash | `cash_categories`, `cash_entries`, `cash_register_days` |
| Attendance | `attendance_sessions`, `student_attendances`, `staff_attendances` |
| Timetable & proxy | `periods`, `timetable_entries`, `proxy_assignments` |
| Exams | `grading_scales`, `grade_bands`, `exams`, `exam_subjects`, `exam_marks`, `exam_results` |
| Payroll | `salary_advances`, `payroll_runs`, `payroll_items`, `salary_advance_recoveries` |
| Messaging & data | `message_templates`, `whatsapp_messages`, `data_imports`, `data_exports` |

### Fee engine data model

```mermaid
erDiagram
    families ||--o{ students : "siblings"
    families ||--o{ fee_challans : "billed to"
    families ||--o{ fee_payments : "pays"
    challan_batches ||--o{ fee_challans : generates
    fee_challans ||--o{ fee_challan_items : lines
    fee_challans |o--o| fee_challans : "carried_forward_to"
    fee_payments ||--o{ payment_allocations : "split across"
    fee_challans ||--o{ payment_allocations : "settled by"
    fee_payments |o--o| cash_entries : "cash posts to register"
    fee_heads ||--o{ fee_structures : "amount per class"
    students ||--o{ student_fee_items : "optional heads"
    students ||--o{ fee_concessions : "discounts"
```

**Arrears carry-forward.** Generating month N for a family closes every open challan (`unpaid/partial/overdue`)
as `carried_forward`, sets `carried_forward_to_id`, and adds one `arrears` line with the total to the new challan.
A family therefore has at most one open challan, and *family balance = Σ balance of open challans − unallocated advances*.
`dedupe_key` (`2026-12:F:42`) stops double generation for the same month; cancelling a challan clears it.

**Partial payments.** `fee_payments` (receipt) → `payment_allocations` (oldest open challan first) → challan
`paid_amount` / `balance` / `status` recomputed. Overpayment stays on the receipt as `unallocated_amount`
and is applied to the next challan.

**Billing granularity.** `schools.challan_grouping = family` (default: one combined challan, a line per child)
or `student` (`fee_challans.student_id` set). Same tables either way.

### Fee calculation rules (FeeCalculator)

Per student, for a billing month:
1. Class fee structure for the session. Tuition uses `students.tuition_fee_override` when set.
   Monthly heads bill every month, annual heads only in `billing_months`, one-time heads (admission)
   only for a student admitted this month or last month who was never billed that head.
2. Transport from the student's route; `student_fee_items` add heads or override amounts.
3. Discounts on discountable heads only: manual concessions (student or family, % or fixed), then the automatic
   sibling discount. Siblings are ranked eldest-first by class level; rank 1 pays full. A concession with
   `replaces_sibling_discount` stops the sibling discount on that head. A line's discount never exceeds its charge.
4. Late fee when an overdue challan is carried forward: `late_fee_fixed + late_fee_per_day × days late`,
   capped at `late_fee_cap`. Never charged on imported opening balances.

Voiding a receipt whose challan was already carried forward adds an `adjustment` line (counted in
`arrears_amount`) to the family's current challan, so balances stay correct without rewriting history.

## Web app (Phase 3)

Inertia v3 + React 19 + TypeScript + Tailwind v4, no SSR. Pages live in `resources/js/pages`
(lowercase paths, e.g. `fees/challans/show`) and use the app shell in `layouts/app-layout.tsx`
unless they set their own `Page.layout`. Shared props (`HandleInertiaRequests`): `school`, `auth.user`,
`auth.can.*` (from the `manage-fees`, `manage-students`, `cancel-challans`, `void-payments` gates), `flash`.

| Screen | Route | Who |
|---|---|---|
| Login (email or mobile) | `GET /s/{school}/login` | guests |
| Dashboard | `/s/{school}` | all; fee figures for owner/clerk |
| Families, family page, add/edit | `/families…` | owner, clerk |
| Students list, admit/edit | `/students…` | owner, clerk |
| Challans list / detail / cancel | `/fees/challans…` | owner, clerk; cancel = owner |
| Generate challans, batch progress | `/fees/generate`, `/fees/batches/{id}` | owner, clerk |
| Collect fee modal (F2 anywhere) | `GET /fees/lookup` (JSON), `POST /fees/payments` | owner, clerk |
| Receipt page, void | `/fees/payments/{id}` | owner, clerk; void = owner |
| Daily collection | `/fees/payments?date=` | owner, clerk |
| WhatsApp queue | `/fees/whatsapp` | owner, clerk |
| Print: A4 3-copy challan / whole batch / thermal receipt | `/fees/print/challans/{id}`, `/fees/print/batches/{id}`, `/fees/print/receipts/{id}?width=58\|80` | owner, clerk |

Notes:
- **Printing** is plain Blade + browser print (`resources/views/print`), so no PDF library or headless
  browser is needed on the server. Add `?autoprint=1` to open the print dialog on load.
- **Dates** are typed as DD/MM/YYYY (`DateInput`), independent of the PC's regional settings.
  Date-only columns serialise as `Y-m-d` and the browser formats them as strings, so no timezone shift.
- **Collect fee**: each submission carries a `client_uuid`, so a double click saves one receipt.
- **WhatsApp**: `wa.me` deep links only. Pending fee reminders are skipped automatically once their
  challan is paid, carried forward or cancelled, so an old amount is never sent.
- **Tenancy**: `ResolveTenant` runs before authentication and route-model binding (middleware priority).
  A user of another school gets 403. Another school's record IDs give 404.
- **PWA**: `public/manifest.webmanifest` + icons, and `public/sw.js` (registered in production builds only).

## Operations modules (Phase 4)

More gates: `take-attendance` (owner, clerk, teacher), `enter-marks` (owner, clerk, teacher),
`manage-staff`, `manage-exams`, `manage-cash` (owner, clerk), `manage-payroll`, `manage-data` (owner).
Teachers only see the sections they are class teacher of or teach on the timetable (`AttendanceService::sectionsFor`).

| Screen | Route | Who |
|---|---|---|
| Roll call (works offline) | `/attendance`, `POST /attendance/sync` (JSON) | owner, clerk, teacher |
| Attendance report + absence alerts | `/attendance/report?date=` | owner, clerk |
| Staff directory | `/staff…` | owner, clerk (salary fields: owner) |
| Staff register | `/staff-attendance?date=` | owner, clerk |
| Proxy board | `/proxy?date=` | owner, clerk |
| Exams, papers, marks grid, results, report cards | `/exams…` | marks/results: owner, clerk, teacher; create/calculate/publish: owner, clerk |
| Daily cash book, close/reopen day | `/cash?date=` | owner, clerk; reopen = owner |
| Payroll, advances, salary slips | `/payroll?month=` | owner |
| CSV import, full backup | `/data` | owner |

**Offline roll call.** Rosters are mirrored to IndexedDB (Dexie, `resources/js/lib/offline.ts`). Saving
writes to an outbox first, then syncs. The outbox is retried when the browser comes back online and every
30 s. Each roll call carries a `client_uuid`, so a retried sync is saved once. The service worker caches
the app's files and the last-loaded attendance page, so the screen opens with no signal. Students not
marked are Present.

**Proxy board.** A teacher marked Absent or on Leave in the staff register has their timetable periods for
that weekday listed. Only teachers who are present and have no class or other cover in that period are
offered, fewest proxies first. Marking the teacher present again removes their cover.

**Results** (`ResultService`):
- A student passes only if every paper is at or above its pass marks (absent = fail) and the overall
  percentage meets the grading scale's pass percentage.
- Grades and default principal remarks (EN/UR) come from the grade bands.
- Positions use competition ranking (1, 1, 3) among students who passed, per class and per section.
- Attendance on the card runs from the start of the session to the last exam day.
- Publishing locks marks; the owner or clerk can unlock for corrections.
- Marks accept halves and `A` for absent.

**Cash book** (`CashBookService`):
- Opening balance = the last closed day's closing balance plus the net of any unclosed days since.
- Closing records the counted cash, the variance and the amount handed to the owner; the rest is
  carried forward.
- A closed day never changes. A receipt backdated to a closed day, or a voided receipt from a closed
  day, is posted to today instead (the void as a "Voided Fee Receipt" cash-out).
- Days close in order. Only the owner can reopen, newest day first.
- Cash fee receipts, cash salaries and cash advances post automatically and can't be voided by hand.

**Payroll** (`PayrollService`):
- `net = basic − basic ÷ working days × unpaid days − advance instalment + allowances − other deductions`.
- Working days are the school's working weekdays minus holidays.
- Unpaid days count: absent days, unpaid leave, ½ for each half day, and working days before the
  joining date or after the leaving date. Casual, sick and paid leave are not deducted.
- Rebuilding a draft keeps manual allowances, deductions and notes.
- Finalizing records the advance recoveries (reopening undoes them while nothing is paid).
- Paying in cash posts each salary to the cash book.

**Import** (`ImportService`):
- CSV only. Excel's "CSV UTF-8" is accepted, as are `;`-separated files and Windows-1252.
- Headings are matched loosely (e.g. "Father Name", "WhatsApp", "DOB").
- The file is checked first and errors are listed by row. Nothing is written until a clean file is
  imported, and the import runs in one transaction.
- Siblings are grouped by family code, then father CNIC, then WhatsApp number. An existing family with
  the same CNIC or number is reused.
- `opening_balance` becomes an opening-balance challan (never charged a late fee).

**Export** (`ExportService`): a ZIP of UTF-8 CSVs (with BOM, so Excel shows Urdu), built in a temp
file and streamed; nothing is stored. Cells starting with `= + - @` are prefixed with `'`.

Frontend commands: `npm run dev`, `npm run build`, `npm run types` (TypeScript check).
A queue worker must run for challan generation: `php artisan queue:work`.

## Demo data

`php artisan db:seed` creates a fictional school at `/s/al-noor` (Johar Town, Lahore): 13 classes
(Playgroup to Class 10), 19 staff, 110 families / ~200 students, transport routes, concessions, and a replay of
Oct–Dec 2026 through the real services (opening arrears, monthly challans, full/partial/late payments,
defaulters, an advance, a voided duplicate receipt), plus December attendance, a timetable, mid-term marks,
petty cash with daily closings and salary advances. Password for every account is `password`:

| Role | Login |
|---|---|
| Super admin | admin@schoolops.test |
| Owner | owner@alnoor.test |
| Principal (owner role) | principal@alnoor.test |
| Clerk | clerk@alnoor.test |
| Teacher | saima@alnoor.test |

## Local setup

```bash
cp .env.example .env && php artisan key:generate
# MySQL 8: CREATE DATABASE school_saas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
php artisan migrate --seed
npm install && npm run build
php artisan serve & php artisan queue:work   # open http://localhost:8000/s/al-noor
php artisan test   # SQLite in-memory by default; set DB_* env vars to run against MySQL
```
