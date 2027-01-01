# School Ops — Architecture (Phase 1)

Multi-tenant school operations & fee management for budget private schools in Lahore.
Laravel 13 · PHP 8.3 · MySQL 8 (utf8mb4) · Sanctum · Inertia + React + Tailwind (Phase 3) · Dexie.js offline (Phase 4).

## Directory structure

`✅` = exists after Phase 1 · `P2/P3/P4` = phase that adds it.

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
│   ├── Jobs/
│   │   ├── Middleware/SetTenant.php   ✅ explicit tenant for platform-dispatched jobs
│   │   ├── GenerateFamilyChallan.php  P2  one job per family inside a Bus::batch
│   │   ├── RenderChallanBatchPdf.php  P3
│   │   └── ImportSpreadsheet.php / ExportSchoolData.php   P3
│   ├── Models/
│   │   ├── Concerns/BelongsToSchool.php   ✅ global scope + create/update/delete guards
│   │   ├── Scopes/SchoolScope.php         ✅ fail-closed tenant filter
│   │   ├── School.php  User.php           ✅
│   │   └── Family, Student, FeeChallan, FeePayment, … (one per table)   P2
│   ├── Policies/                      P3
│   ├── Providers/
│   │   ├── AppServiceProvider.php
│   │   └── TenancyServiceProvider.php ✅ scoped TenantContext + queue Context hydration
│   ├── Services/                      P2+
│   │   ├── Fees/FeeChallanService.php       batch generation, arrears carry-forward
│   │   ├── Fees/PaymentService.php          partial payments, allocation, voids
│   │   ├── Fees/FeeCalculator.php           structure + overrides + sibling/concession discounts
│   │   ├── NumberSequence.php               gap-free challan/receipt numbers (row lock)
│   │   ├── WhatsApp/DeepLinkBuilder.php     wa.me/92… links, EN/UR templates   P3
│   │   ├── Attendance/RollCallService.php   offline sync upsert (client_uuid)  P4
│   │   ├── Exams/ResultCalculator.php       totals, grades, positions          P4
│   │   └── Cash/CashRegisterService.php     daily closing                      P4
│   └── Support/
│       ├── Money.php                  P2  PKR formatting ("PKR 3,500")
│       └── Tenancy/                   ✅ TenantContext, exceptions, tenant() helper
├── bootstrap/app.php                  ✅ middleware aliases; ResolveTenant runs before SubstituteBindings
├── config/filesystems.php             ✅ `r2` disk (Cloudflare R2, S3 driver)
├── database/
│   ├── factories/                     ✅ SchoolFactory, UserFactory (P2: all models)
│   ├── migrations/                    ✅ 17 files, 57 tables (below)
│   └── seeders/                       P2  Lahore demo school: Playgroup–Matric, sibling families, arrears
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
    └── Feature/Tenancy/               ✅ isolation + routing + queue tests (15 tests)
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

## Local setup

```bash
cp .env.example .env && php artisan key:generate
# MySQL 8: CREATE DATABASE school_saas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
php artisan migrate
php artisan test   # SQLite in-memory by default; set DB_* env vars to run against MySQL
```
