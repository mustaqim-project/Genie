# GENIE ERP v2.0 — ENTERPRISE AUDIT REMEDIATION TRACKER

**Project:** PATS_CEISA / GENIE ERP v2.0  
**Audit References:** Historical Baseline Audit (15 November 2026, 16 items) & Comprehensive 35-Gap Enterprise Audit (Milestones M1–M5, 27–30 November 2026)  
**Last Updated:** 30 November 2026  
**Status:** Baseline 16 items reconciled + Milestones M1–M5 VERIFIED (`R4.1`–`R4.3` — 49/49 Non-E2E Files, 244/244 Tests, 1,977 Assertions, 0 `DatabaseTransactions`, PHPUnit 12.5.31 / Laravel 13.20.0 / PHP 8.3.28); Pre-Existing E2E `R4*` & Full E2E Deferred to M6

---

## 1. REMEDIATION TRACKING MATRIX

| Audit ID | Severity | Root Cause Fixed | Test Created / Updated | Test Result | Status |
|---|---|---|---|---|---|
| **AUDIT-CRIT-01** | CRITICAL | Isolasi koneksi database test dari database operasional live `PATS_CEISA`. Konfigurasi `phpunit.xml` diarahkan ke SQLite `:memory:`. | `phpunit.xml`, `tests/TestCase.php` | PASS (Zero data loss on operational MySQL) | **VERIFIED** |
| **AUDIT-CRIT-02** | CRITICAL | Mitigasi catastrophic regex backtracking dan DoS pada ekstraksi PDF. Ditambahkan validasi magic header `%PDF-`, pembatasan buffer 10MB, bounded backtracking limit, dan proteksi stream parser. | `app/Services/Shipment/DocumentExtractionService.php` | PASS (Malicious/damaged/oversized PDF handled safely) | **VERIFIED** |
| **AUDIT-CRIT-03** | CRITICAL | Memperbaiki `CheckDemurrageAlertsCommand`: mengganti kolom tidak valid `user_id` menjadi `assigned_to_user_id` & `created_by_user_id`, serta enum status dari `PENDING` menjadi `TODO`. | `php artisan shipment:check-demurrage` | PASS (Exit code 0, Todo record created with valid constraints) | **VERIFIED** |
| **AUDIT-CRIT-04** | CRITICAL | Menambahkan registrasi rute `core.import.doc.apply` di `routes/web.php` dan menyinkronkan dengan pemanggilan form pada `split_review.blade.php`. | `php artisan route:list --name=core.import.doc.apply` | PASS (HTTP POST mapped to `BatchImportController@applyToShipment`) | **VERIFIED** |
| **AUDIT-HIGH-01** | HIGH | Menyelaraskan field skema `accounting_periods` (`name`, `start_date`, `end_date`, `is_closed`) dan memperbaiki logika pengujian ortogonalitas vektor biometrik pada `AccountingAndTaxFeatureTest.php`. | `vendor/bin/phpunit tests/Feature/AccountingAndTaxFeatureTest.php` | PASS (5/5 tests, 14 assertions, Exit code 0) | **VERIFIED** |
| **AUDIT-HIGH-02** | HIGH | Memperbaiki pergeseran parameter pemanggilan pada `ShipmentWorkflowService::sendVendorEmailForDo` agar mendukung multi-signature (email eksplisit & catatan kustom) serta null-safety consignee & vendor. | `app/Services/Shipment/ShipmentWorkflowService.php` | PASS (Mailable dispatches to valid shipping line email) | **VERIFIED** |
| **AUDIT-HIGH-03** | HIGH | Memperbaiki handling request media privat tanpa otentikasi pada `PrivateMediaController`: mengembalikan `HTTP 302 Redirect` ke `/login` (atau `401 Unauthorized` pada API) dan bukan 403 Forbidden. | `vendor/bin/phpunit tests/Feature/Security/BiometricPrivacyE2ETest.php` | PASS (5/5 tests, 32 assertions, Exit code 0) | **VERIFIED** |
| **AUDIT-HIGH-04** | HIGH | Memperbaiki script `scripts/verify_remediation_success.ps1` agar mengeksekusi PHPUnit (`vendor/bin/phpunit`) pada Check 12 & Check 14 dan memeriksa exit code aktual (`12/14` check lainnya adalah pemeriksaan statis kode/struktur). | `powershell -File scripts/verify_remediation_success.ps1` | PASS (14/14 checks: 12 static + 2 PHPUnit) | **VERIFIED** |
| **AUDIT-MED-01** | MEDIUM | Menghapus dead controllers warisan monolitik: `app/Http/Controllers/DoController.php` dan `app/Http/Controllers/TrafficController.php` yang digantikan oleh `DoWorkflowController`, `TrafficWorkflowController`, `ProjectTrackingController`, dan `ShipmentProjectController`. Dead imports di `routes/web.php` dibersihkan pada M5 (`R4.2`). | Verifikasi `php artisan route:list --json` & pembersihan `routes/web.php` | PASS (Zero broken references across routes & views) | **VERIFIED** |
| **AUDIT-MED-02** | MEDIUM | Menghapus view shim 1-baris `@include('core.do_index')` dan `@include('core.traffic_index')` pada `resources/views/core/do/` dan `resources/views/core/traffic/`. | Pembersihan direktori tidak terpakai | PASS (View hierarchy consolidated directly under `core/`) | **VERIFIED** |
| **AUDIT-MED-03** | MEDIUM | Menghapus 9 metode monolitik redundant di `app/Http/Controllers/CrmController.php` yang fungsinya telah ditangani secara modular oleh `WhatsAppController` dan `SocialMediaController`. | `vendor/bin/phpunit tests/Feature/CrmTest.php` | PASS (3/3 tests passed, zero route collisions) | **VERIFIED** |
| **AUDIT-MED-04** | MEDIUM | Menghilangkan duplikasi inisialisasi record fallback `WhatsappSetting` pada 3 controller dengan memusatkan via metode tunggal `WhatsappSetting::current()`. | `app/Models/WhatsappSetting.php`, Controllers | PASS (DRY enforced, single source of configuration) | **VERIFIED** |
| **AUDIT-MED-05** | MEDIUM | Mengamankan `config/ai.php` pada 16 Nov, lalu menuntaskan pembersihan menyeluruh `OpenAiCustomsService.php`, `.env`, dan `resources/views/ai/index.blade.php` pada Milestone M1 (`R1.7`) sehingga bebas `abc-tunnel.us`, hardcoded `sk-`, dan `CURLOPT_SSLVERIFYPEER => false`. | `vendor/bin/phpunit tests/Unit/OpenAiCustomsServiceTest.php` & `M1ApiMetaAiSecurityTest` | PASS (Zero hardcoded tunnel/keys; fails closed) | **VERIFIED** |
| **AUDIT-LOW-01** | LOW | Menyatukan konvensi penamaan direktori view pengaturan dari singular `setting/` ke plural standar `settings/` dengan menyediakan backward-compatible shim. | `app/Http/Controllers/SettingController.php`, Views | PASS (Both `settings.index` and `setting.index` resolve cleanly) | **VERIFIED** |
| **AUDIT-LOW-02** | LOW | Memperbarui assertion pada `ProjectTrackingTest.php` agar mencocokkan markup dan copy semantik terkini (`Pembagian Tugas 11 Pos`, `Delegasi SLA`) bukan teks lama. | `vendor/bin/phpunit tests/Feature/ProjectTrackingTest.php` | PASS (5/5 tests, 15 assertions, Exit code 0) | **VERIFIED** |
| **AUDIT-LOW-03** | LOW | Membuat 9 model factories transaksi inti di `database/factories/` (`Client`, `ShippingVendor`, `Shipment`, `ClientInvoice`, `VendorBill`, `AccountingPeriod`, `Employee`, `Quotation`, `Todo`). | `php artisan tinker` model factory verification | PASS (All 9 factories generate 100% valid schema records) | **VERIFIED** |

---

## 2. DETAIL PERUBAHAN PER TEMUAN

### 2.1 Critical (4/4 Resolved)
- **AUDIT-CRIT-01 (Database Testing Isolation):**
  - File: `phpunit.xml`
  - Aksi: Mengubah `DB_CONNECTION` menjadi `sqlite` dan `DB_DATABASE` menjadi `:memory:`. Mencegah `RefreshDatabase` menghapus database operasional `PATS_CEISA`.
- **AUDIT-CRIT-02 (PDF Catastrophic Regex Backtracking):**
  - File: `app/Services/Shipment/DocumentExtractionService.php`
  - Aksi: Menambahkan pengecekan magic header `%PDF-`, pembatasan buffer 10MB, bounded backtracking limit `1000000`, batas ukuran stream `2000000`, dan validasi file size maksimal 25MB.
- **AUDIT-CRIT-03 (Demurrage Scheduled Command Crash):**
  - File: `app/Console/Commands/CheckDemurrageAlertsCommand.php`
  - Aksi: Memperbaiki mapping field `assigned_to_user_id`, `created_by_user_id`, `shipment_id`, dan nilai status `TODO`.
- **AUDIT-CRIT-04 (Missing Route core.import.doc.apply):**
  - File: `routes/web.php`
  - Aksi: Mendaftarkan route `POST core/import/doc/{docId}/apply` dengan name `doc.apply` di bawah prefix `core/import`, dialiaskan ke `BatchImportController@applyToShipment`.

### 2.2 High (4/4 Resolved)
- **AUDIT-HIGH-01 (Accounting Period Schema & Test Mismatch):**
  - File: `tests/Feature/AccountingAndTaxFeatureTest.php`
  - Aksi: Mengoreksi atribut pembuatan `AccountingPeriod` sesuai skema migrasi (`name`, `start_date`, `end_date`, `is_closed`) dan memperbaiki assertion ortogonalitas vektor biometrik.
- **AUDIT-HIGH-02 (Parameter Shift sendVendorEmailForDo):**
  - File: `app/Services/Shipment/ShipmentWorkflowService.php`
  - Aksi: Menambahkan dukungan multi-signature fleksibel (argumen email eksplisit maupun catatan kustom) serta null safety pada `$shipment->client?->name` dan relasi vendor.
- **AUDIT-HIGH-03 (Private Media Unauthenticated Handling):**
  - File: `app/Http/Controllers/PrivateMediaController.php`
  - Aksi: Membedakan penolakan unauthenticated (`redirect()->guest(route('login'))` / 401 JSON) dari penolakan unauthorized (403 Forbidden).
- **AUDIT-HIGH-04 (Verification Script False Greens):**
  - File: `scripts/verify_remediation_success.ps1`
  - Aksi: Mengganti pemeriksaan statis `Test-Path` menjadi eksekusi dinamis PHPUnit dan verifikasi `$LASTEXITCODE -eq 0`.

### 2.3 Medium (5/5 Resolved)
- **AUDIT-MED-01 & AUDIT-MED-02 (Dead Controllers & View Shims):**
  - File dihapus: `app/Http/Controllers/DoController.php`, `app/Http/Controllers/TrafficController.php`, direktori `resources/views/core/do/`, `resources/views/core/traffic/`.
- **AUDIT-MED-03 (CRM Controller Consolidation):**
  - File: `app/Http/Controllers/CrmController.php`
  - Aksi: Menghapus 270 baris kode unrouted yang duplikasi dengan `WhatsAppController` dan `SocialMediaController`.
- **AUDIT-MED-04 (Centralized WhatsappSetting Initialization):**
  - File: `app/Models/WhatsappSetting.php`, `CrmController.php`, `SettingController.php`, `WhatsAppController.php`.
  - Aksi: Menerapkan `WhatsappSetting::current()` untuk sentralisasi fallback parameter WABA.
- **AUDIT-MED-05 (AI Configuration Security Hardening):**
  - File: `config/ai.php`
  - Aksi: Menghapus URL tunnel dan mock secret key, menggunakan environment variables dengan fallback aman.

### 2.4 Low (3/3 Resolved)
- **AUDIT-LOW-01 (Settings View Directory Consolidation):**
  - File: `resources/views/settings/index.blade.php`, `SettingController.php`.
  - Aksi: Standarisasi ke direktori plural `settings/` dengan backward-compatible wrapper.
- **AUDIT-LOW-02 (Tracking Test Stepper Assertion Update):**
  - File: `tests/Feature/ProjectTrackingTest.php`
  - Aksi: Menyinkronkan teks assertion dengan komponen stepper & penugasan PIC 11 Pos terbaru.
- **AUDIT-LOW-03 (9 Core Entity Model Factories):**
  - File dibuat: `database/factories/ClientFactory.php`, `ShippingVendorFactory.php`, `ShipmentFactory.php`, `ClientInvoiceFactory.php`, `VendorBillFactory.php`, `AccountingPeriodFactory.php`, `EmployeeFactory.php`, `QuotationFactory.php`, `TodoFactory.php`.

---

## 3. STATUS REMEDIASI ENTERPRISE 35-GAP (MILESTONE M1–M5)

| Milestone | Cakupan | Status | Keterangan |
|---|---|---|---|
| **M1 (`R1.1–R1.9`)** | Auth `/api/mcp/*` & `/api/v1/ceisa/*`, Meta WABA HMAC, Client Portal strict token, Web RBAC `HasMiddleware`, HRM IDOR/biometric/leave/kasbon, AI secret scrubbing, Private disk storage, `base_salary` encryption & `Auditable` (9 model) | **VERIFIED** | 82/82 tests (12 security suites) + Challenger/Auditor CLEAN |
| **M2 (`R2.1–R2.6`)** | `vendors/show` route, `ClientHsCodeController` RBAC, F15 `DocumentExtractionService` flat contract (no dummy/auto-client), `CeisaHsCodeService`/`CeisaManifestService` fail-closed, F15 async jobs + F16 `R-DOC-SPV` jump approval, V01–V10 + ISO 6346, Surat Kuasa >= 30 hari (`BR-03`) | **VERIFIED** | Reviewer APPROVE + Challenger CONFIRMED + Auditor CLEAN |
| **M3 (`R3.1–R3.8`)** | Pre-funding escrow (`BR-05`), AP SoD > Rp 10jt (`BR-01`) & MCP statuses, P19 actual-cost invoicing, P&L `amount`/`jenis_layanan`, PPN 1.1% (`BR-07`), GL sync, `reopenPeriod()`, Form 1721-A1 (`BR-08`) | **VERIFIED** | Reviewer APPROVE + Challenger CONFIRMED + Auditor CLEAN |
| **M4 (`R2.7–R2.9`)** | Gate-Out 4 kolom + `traffic.behandle` `R-FLD`, offline behandle SW/IndexedDB (`FR-TRF-02`), Live Radar `ShipmentEvent`, Demurrage alerts, `DivisionReportController`, `openCheckOutModal()`, 10 back-office Blade UIs, modular `document_{index,show}` (`FR-UI-01`) | **VERIFIED** | Reviewer APPROVE (71/71) + Challenger CONFIRMED + Auditor CLEAN |
| **M5 (`R4.1–R4.2`)** | 5 model `$table`, migrasi non-destruktif `2026_11_30_000002` (57 tabel kosong + FK `todos`/`sales_orders`/`sales_visits`/`employees.user_id`), `BackupSystemArchiveCommand` Laravel 13 (`Schema::getTables()`/`Schema::getColumns()`), timezone `Asia/Jakarta`, `.env.example`, cleanup `rand()` & 27 root dump files, sinkronisasi `docs/remediation/*` | **VERIFIED** | Implemented & verified on isolated SQLite (`29/29` `php -l`, `route:list --json`, `schedule:list --json`) |
| **M5 (`R4.3`)** | Konversi sisa suite `DatabaseTransactions` -> `RefreshDatabase` (`0` tersisa di non-E2E), mock HTTP `TimDocumentWorkflowTest` & `M1ApiMetaAiSecurityTest`, 100% pass seluruh suite non-E2E | **VERIFIED** | 49/49 non-E2E files (48 M5 files / 242 tests / 1,929 assertions + concurrent external `MobileApiAndMcpEnterpriseTest.php` 2 tests / 48 assertions) = **244/244 passed, 1,977 assertions, 0 failures, exit 0** (`307.57s`, PHPUnit 12.5.31); `T1-R4.3-05` PASS (`1/1`) |

### Catatan & Caveats M5 (Honest Reporting)
1. **Cakupan Suite Non-E2E (`49/49` files, `244/244` tests):** Seluruh `48` file non-E2E M5 (`242` tests, `1,929` assertions) dan `1` file ke-49 yang ditambahkan oleh sesi eksternal konkuren (`fb92573e-...`, `tests/Feature/MobileApiAndMcpEnterpriseTest.php`, `2` tests, `48` assertions) lulus 100% tanpa `DatabaseTransactions` (`0` kemunculan).
2. **`Btki2022DatabaseSeeder` Runtime vs `T1-R4.3-04` (`120s` Timeout / `< 60s` Target):** Eksekusi penuh non-E2E membutuhkan `307.57s` (`305,471 ms`) karena `DatabaseSeeder.php:757` menjalankan `Btki2022DatabaseSeeder` pada setiap pemanggilan `$this->seed()` di bawah `RefreshDatabase`. Optimasi seeding test ditangani pada Milestone M6.
3. **Defek Assertion E2E Pra-Eksis (`tests/Feature/E2E/`, Ditangguhkan ke M6):** `T1-R4.1-02` (`vendor_bills.vendor_name` vs skema aktual `vendor_type`/`ref_no`), `T1-R4.2-03` & `T4-16` (pemeriksaan string `'Asia/Jakarta'` pada output teks non-JSON `schedule:list` padahal Laravel `13.20.0` mencetak timezone pada `schedule:list --json`), dan `T4-06` (kebocoran global scope `Shipment` pada `CheckDemurrageAlertsCommand` ketika user `R-CS` terautentikasi).
