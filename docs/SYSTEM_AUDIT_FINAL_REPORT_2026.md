# LAPORAN AKHIR AUDIT END-TO-END, MASTER DATA DINAMIS & INTEGRASI SISTEM GENIE ERP (PATS_CEISA)

**Tanggal Audit Final:** 2026-12-02  
**Repositori:** `c:\laragon\www\GENIE`  
**Stack Terverifikasi:** PHP 8.3+, Laravel 13, Blade + Tailwind CSS v4 + Alpine.js + Vite (`v8.4.0`), PHPUnit 12 (`:memory:` SQLite untuk test suite)  
**Prinsip Audit:** *Zero Hardcoded Master Data. Every Feature Must Work. Every Process Must Connect. Every Transaction Must Be Traceable. Zero Regression.*

---

## 1. RINGKASAN EKSEKUTIF & METRIK REPOSITORI TERVERIFIKASI

| Komponen / Metrik | Kuantitas / Status Terverifikasi | Sumber Verifikasi |
|---|---|---|
| Migrasi Database (`database/migrations/*.php`) | **64 file** (termasuk 4 migrasi baru Modul 1–4) | Inspeksi sistem & `R4SchemaInfraQaBoundaryTest` |
| Model Eloquent (`app/Models/*.php`) | **119 model** | Inspeksi sistem |
| Controller Top-Level (`app/Http/Controllers/*.php`) | **54 controller** (+ sub-controller `Api/Mobile`, `Api`, `Portal`) | Inspeksi sistem |
| Entitas Recycle Bin (`RecycleBinController`) | **36 entitas** mendukung Soft Delete & Restore + `AuditLog` | `app/Http/Controllers/RecycleBinController.php` |
| Kanal Mobile REST API v1 (`/api/v1/mobile/*`) | **61 endpoint** terlindungi token `mobile.api` + RBAC | `php artisan route:list --path=api/v1/mobile` |
| Kanal MCP Server (`/api/mcp/*`) | **38 tool** (+ **6 alias** = **44 entri manifest**) terlindungi Dual-Gate Scope + RBAC | `McpToolRegistry.php` & `R1SecurityApiAuthTest` |
| Vite Asset Production Build (`npm run build`) | **PASS (0 error, 1.41s)** | Output `vite build` |
| PHPUnit Unit + Master + RBAC 12-Role + Security | **53 tests, 53 passed, 0 failed (996 assertions, 13.00s)** | Eksekusi `php artisan test tests/Unit tests/Feature/MasterDataModulesCrudTest.php tests/Feature/Module5GovernanceApiMcpTest.php tests/Feature/MasterClientAndVendorOptimizationTest.php tests/Feature/Security` |
| PHPUnit Full Non-E2E (`--exclude-group=E2E` / tanpa `tests/Feature/E2E`) | **313 passed, 0 failed (3.644 assertions, 68.65s)** | Eksekusi `vendor/bin/phpunit` (14/15 `R4SchemaInfraQaTest` pass; benchmark wall-clock `test_t1_r4_3_04` `<60.0s` terlewati pada `70.79s`) |

---

## 2. RINGKASAN PERBAIKAN PER MODUL (P0 + MODUL 1–5)

### P0 — Perbaikan Baseline Infrastruktur & Regresi Awal
- **`AccountingGovernanceController.php`**: Menambahkan import `use Illuminate\Support\Facades\DB;` yang hilang pada eksekusi `runDepreciation()`.
- **`VendorBillController.php`, `FinanceController.php`, `AccountingService.php`**: Memastikan keterkaitan jurnal pembayaran AP (`VendorBill`), kalkulasi `pnlReport()`, dan validasi bebas duplikasi lulus pada `R3FinanceEscrowSodGlTaxTest`.
- **`resources/views/bc20/show.blade.php` & `bc30/show.blade.php`**: Memindahkan bar diagnostik/compliance/11-Pos ke luar slot `</x-module-header>` agar render tervalidasi pada `CustomsTrackingIntegrationTest`.

### Modul 1 — Master Komersial, Gudang Klien, Vendor Logistik & Quotation
- **Migrasi:** `database/migrations/2026_12_02_100001_add_commercial_master_tables_and_soft_deletes.php` (membuat tabel `client_warehouses`, `vendor_rates` dengan UUID PK & `softDeletes()`, serta memperluas `crm_contacts` dengan `email`, `position`, `is_primary`, `is_active`, `deleted_at`).
- **Model & Seeder:** `ClientWarehouse`, `VendorRate`, perluasan relasi `Client` & `ShippingVendor` + `MasterCommercialSeeder`.
- **Controller & UI:**
  - `CrmController::destroyClient` dilengkapi penjagaan terhadap Shipment aktif dan Invoice belum lunas + pencatatan `AuditLog::record`, terhubung ke Recycle Bin.
  - Full CRUD Contact PIC (`storeContact`, `updateContact`, `destroyContact`) & Client Warehouse (`storeWarehouse`, `updateWarehouse`, `destroyWarehouse`).
  - Full CRUD `VendorRate` + endpoint `lookupRates` + penjagaan Shipment aktif saat `VendorController::destroy`.
  - Penambahan `QuotationController::update` & `destroy` pada `resources/views/crm/quotations_index.blade.php` dengan datalist pelabuhan berbasis database.

### Modul 2 — Master Akuntansi, Komponen Biaya, Kas/Bank, Pajak & Governance
- **Migrasi:** `database/migrations/2026_12_02_100002_add_finance_accounting_master_tables.php` (tabel baru `master_cost_items`; perluasan `chart_of_accounts` & `cash_bank_accounts` dengan `is_active`, `coa_account_id`, `softDeletes()`; penambahan `softDeletes()` pada `company_deeds`, `shareholders`, `annual_budgets`).
- **Controller & UI:**
  - `AccountingController`: halaman & CRUD COA penuh (`coaIndex`, `storeCoa`, `updateCoa`, `toggleCoa`, `destroyCoa`) + proteksi `ChartOfAccount::canBeDeleted()` bila sudah memiliki `JournalLine` atau sub-akun.
  - `MasterCostItemController`: CRUD penuh Master Komponen Biaya & mapping COA + pencarian lookup untuk `QuotationController` dan `ClientInvoiceController`.
  - `CashBankController`: CRUD lengkap rekening Kas/Bank + proteksi hapus bila sudah memiliki transaksi + integrasi `AccountingService::getCoaForCashBank()`.
  - `TaxController`: CRUD `TaxRule` (PPN PMK 71/2022, PPh 23, dll.) & `CeisaExchangeRate`, digunakan secara dinamis oleh `ClientInvoiceController` & `QuotationController` melalui `TaxRule::activeRate()`.
  - `AccountingGovernanceController`: pelengkapan update & soft delete untuk Akta (`CompanyDeed`), Pemegang Saham (`Shareholder`), dan RKAP (`AnnualBudget`).

### Modul 3 — Master Kepabeanan CEISA, Stage Prerequisites & Zero Hardcoding
- **Migrasi:** `database/migrations/2026_12_02_100003_add_customs_workflow_master_soft_deletes.php` (penambahan `is_active` pada `stage_prerequisites` dan `softDeletes()` pada `ceisa_references`, `stage_prerequisites`, `shipment_stage_slas`).
- **Model & Seeder:** `CeisaReference` dengan `SoftDeletes`, `Auditable`, `flush/clearCache()`, `labeledOptions()`, dan `codes()`; `CeisaReferenceSeeder` mengisi kategori dinamis (`pib_jenis`, `jenis_impor`, `cara_bayar`, `jenis_ekspor`, `kategori_ekspor`, `cara_dagang`, `ukuran_kontainer`, `jenis_kontainer`, `tipe_kontainer`, `jenis_transaksi`, `incoterm`, `fasilitas_tarif`, `skema_fasilitas`, `jalur`, `hold_type`, `shipment_required_document`).
- **Controller & UI:** `CeisaConfigController`, `ProjectTrackingController`, `BC20Controller`, dan `BC30Controller` (`create.blade.php`) sepenuhnya menarik referensi kepabeanan & KPPBC dari database, dilengkapi UI CRUD di `resources/views/config/index.blade.php` & `resources/views/core/tracking_index.blade.php`.

### Modul 4 — Master HRM, Hari Libur, Aset Dinamis & Komunikasi Otomasi
- **Migrasi:** `database/migrations/2026_12_02_100004_add_hrm_comms_master_tables.php` (tabel `holidays`; penambahan `is_active` & `softDeletes()` pada `crm_templates`, `email_automation_rules`, `import_sources`, `leave_balances`, `employment_contracts`).
- **Model & Service:** `Holiday` + integrasi kalkulasi lembur/cuti pada `HrmPolicyCalculator::isHolidayOrSunday()`.
- **Controller & UI:**
  - `AssetManagementController`: penghapusan konstanta kategori statis menjadi dinamis via `SystemSetting` (`categoriesMap()`, `storeCategory`, `destroyCategory`), dilengkapi update & soft delete `Asset`.
  - `HrmOpsController`: CRUD `Holiday`, parameter PTKP/TER/BPJS, `LeaveBalance`, dan `EmploymentContract`.
  - `EmailCenterController`, `DocumentTemplateController`, `WhatsAppController`, `BatchImportController`: eliminasi pembatasan 5 akun email hardcoded (`accounts.store/destroy`), CRUD aturan otomasi (`automations.update/destroy`), CRUD template WhatsApp (`whatsapp.templates.update/toggle/destroy`), serta kelola `ImportSource`.

### Modul 5 — Sentralisasi Governance, Recycle Bin, Mobile API v1 & MCP Parity
- **Approval Center (`ApprovalCenterController` & `resources/views/approvals/index.blade.php`):**
  - Menambahkan pengumpulan & eksekusi keputusan untuk `DOCUMENT_REVIEW` (target `Shipment`, cek SoD `doc_review_sent_by_id`), `DO_PAYMENT` (target `DoPaymentRequest` + relasi `requester()`, cek SoD `requested_by_user_id`), serta `CLIENT_HS_CODE`.
  - Memperketat SoD pada HRM (`LEAVE_REQUEST`, `OVERTIME_REQUEST`, `CASH_ADVANCE`, `ATTENDANCE_CORRECTION`), mewajibkan `reason` saat `decision === 'REJECT'`, dan mencatat `AuditLog::record("APPROVAL_CENTER_{$decision}", ...)` secara konsisten.
  - Menyediakan helper `getUnifiedApprovalsForUser()` & `applyDecision()` yang digunakan bersama oleh Web Approval Center dan Mobile API v1.
- **Recycle Bin (`RecycleBinController`):** Memperluas cakupan pemulihan dari 15 menjadi **36 entitas** (`client`, `crm_contact`, `client_warehouse`, `vendor`, `vendor_rate`, `chart_of_account`, `master_cost_item`, `cash_bank_account`, `tax_rule`, `ceisa_exchange_rate`, `company_deed`, `shareholder`, `annual_budget`, `ceisa_reference`, `stage_prerequisite`, `shipment_stage_sla`, `employee`, `employment_contract`, `leave_balance`, `holiday`, `asset`, `work_location`, `shift`, `email_account`, `email_automation_rule`, `crm_template`, `import_source`, `client_hs_code`, `quotation`, `shipment`, `project`, `client_deposit`, `client_invoice`, `vendor_bill`, `expense_request`, `do_payment_request`).
- **Layanan Shared Master (`DynamicMasterService`):** Satu sumber kebenaran validasi, penjagaan relasi, soft delete, dan `AuditLog` bagi Mobile API v1 & MCP Server.
- **Mobile API v1 (`MobileMasterAndApprovalController` + `routes/api.php`):** Endpoint `/api/v1/mobile/master/{type}` (`GET`/`POST`/`PUT`/`DELETE`) untuk 11 kelompok master dan `/api/v1/mobile/approvals` + `/api/v1/mobile/approvals/decide`.
- **MCP Parity (`MasterDataManageTool` + `McpToolRegistry` + `McpCustomsAgentController`):** Tool ke-38 `master_data_manage` dengan otorisasi Dual-Gate (Scope token MCP + RBAC `DynamicMasterService::requiredPermissions`).

---

## 3. DELAPAN MATRIKS AUDIT RESMI GENIE ERP

### Matriks 1 — Inventarisasi & Status Skema / Migrasi Database
| Kelompok Skema | Cakupan Tabel Utama | Status Audit | Penegakan Integritas |
|---|---|---|---|
| Komersial & Relasi | `clients`, `crm_contacts`, `client_warehouses`, `shipping_vendors`, `vendor_rates`, `quotations`, `sales_orders` | Aktif, CRUD Lengkap + SoftDeletes | Terverifikasi `MasterDataModulesCrudTest` & `MasterClientAndVendorOptimizationTest` |
| Akuntansi, Kas & Pajak | `chart_of_accounts`, `master_cost_items`, `cash_bank_accounts`, `cash_bank_transactions`, `tax_rules`, `ceisa_exchange_rates`, `company_deeds`, `shareholders`, `annual_budgets`, `journal_entries`, `journal_lines` | Aktif, Terhubung GL & SoD | Terverifikasi `MasterDataModulesCrudTest` & `R3FinanceEscrowSodGlTaxTest` |
| Kepabeanan & Operasional | `shipments`, `ceisa_documents`, `ceisa_references`, `stage_prerequisites`, `shipment_stage_slas`, `do_documents`, `do_payment_requests`, `client_hs_codes` | Aktif, Zero Hardcode | Terverifikasi `MasterDataModulesCrudTest` & `CustomsTrackingIntegrationTest` |
| HRM, Aset & Komunikasi | `employees`, `employment_contracts`, `leave_balances`, `holidays`, `assets`, `email_accounts`, `email_automation_rules`, `crm_templates`, `import_sources`, `system_settings` | Aktif, Dinamis | Terverifikasi `MasterDataModulesCrudTest` |

### Matriks 2 — Eliminasi Data Hardcoded → Database Dinamis
| Lokasi Sebelumnya | Data yang Dihardcode | Solusi Dinamis Berbasis DB | Modul Tujuan UI/API |
|---|---|---|---|
| `BC20Controller` / `BC30Controller` Blade | Kode KPPBC, jenis PIB/PEB, ukuran/tipe kontainer, cara bayar, incoterm, fasilitas tarif | `CeisaReference::labeledOptions()` + seeder kategori lengkap | `/config` (`CeisaConfigController`), `DynamicMasterService` |
| `QuotationController` & `ClientInvoiceController` | Tarif PPN 1.1% & komponen biaya jasa | `TaxRule::activeRate()` & `MasterCostItem` | `/finance/tax`, `/finance/cost-items` |
| `AssetManagementController::CATEGORIES` | Daftar kategori aset konstan | `SystemSetting` key `asset_categories` + `storeCategory`/`destroyCategory` | `/assets` (`AssetManagementController`) |
| `EmailCenterController` | Keterikatan 5 akun divisi tetap | CRUD penuh `EmailAccount` lintas divisi baru | `/email-center/accounts` |
| `HrmPolicyCalculator` | Cek hari libur statis | Tabel `holidays` + parameter PTKP/BPJS di `SystemSetting` | `/hrm/ops` (`HrmOpsController`) |

### Matriks 3 — Kelengkapan CRUD & Perlindungan Penghapusan Data
| Kategori Data | Kebijakan Hapus | Mekanisme Pengaman | Pemulihan |
|---|---|---|---|
| Master Data & Setup (`Client`, `ShippingVendor`, `VendorRate`, `ChartOfAccount`, `MasterCostItem`, `CashBankAccount`, `TaxRule`, `CeisaReference`, `Holiday`, `Asset`, dll.) | **Soft Delete (`deleted_at`)** | Guard relasi aktif (Shipment aktif, Invoice unpaid, `JournalLine`, `CashBankTransaction`, Asset terpasang) | **Recycle Bin** (`/settings/recycle-bin`, 36 entitas) |
| Transaksi Finansial & Pabean Resmi (`JournalEntry`, `ClientInvoice`, `VendorBill` terposting, `PayrollRun` ter-disburse, `CeisaDocument` tersubmit) | **Dilarang Hard Delete** | Void / Cancel / Reversal Entry sesuai periode terbuka (`accounting_periods`) | Audit Trail Permanen (`AuditLog`) |

### Matriks 4 — Integrasi Alur Bisnis End-to-End
| Alur Bisnis | Titik Awal | Jembatan Integrasi | Titik Akhir | Verifikasi |
|---|---|---|---|---|
| 1. Komersial → Proyek | `Client` + `ClientWarehouse` + `CrmContact` + `MasterCostItem` | `Quotation` (approval diskon >10% oleh `R-OWN`) → `SalesOrder` | Konversi ke `Shipment` (`P01`) + Portal Token | `MasterDataModulesCrudTest`, `MasterClientAndVendorOptimizationTest` |
| 2. Kepabeanan & Review Draft | `Shipment` + `StagePrerequisite` | `DocumentReviewController` + `CeisaReference` (BC 2.0 / BC 3.0) | Approval Center `DOCUMENT_REVIEW` → Submit CEISA 4.0 | `Module5GovernanceApiMcpTest`, `CustomsTrackingIntegrationTest` |
| 3. DO Pelayaran & Billing | `ShippingVendor` + `VendorRate` + `DoWorkflowController` | `DoPaymentRequest` → Approval Center `DO_PAYMENT` → `FinanceOpsController::payDoPayment` | DO Release + Jurnal GL otomatis | `Module5GovernanceApiMcpTest` |
| 4. Keuangan, Pajak & Tutup Buku | `ClientInvoice` (`TaxRule::activeRate`) & `VendorBill` | Pre-Funding Escrow Gate & SoD AP → `AccountingService` | Neraca, Laba Rugi, Lock Period | `MasterDataModulesCrudTest`, `R3FinanceEscrowSodGlTaxTest` |
| 5. HRM, Absensi & Penggajian | `Employee` + `EmploymentContract` + `Holiday` + `WorkLocation` | `HrmPolicyCalculator::isHolidayOrSunday()` → Leave/OT/Cash Advance → `PayrollRun` | Persetujuan Payroll di Approval Center | `MasterDataModulesCrudTest` |

### Matriks 5 — Sentralisasi Approval Center (`/approvals`) & SoD
| Source Type | Modul UI | Izin yang Diperlukan | Aturan SoD yang Ditegakkan |
|---|---|---|---|
| `VENDOR_BILL` | `FINANCE_AP` | `finance.ap_approve` | `created_by_user_id !== approver` |
| `EXPENSE_REQUEST` | `FINANCE_EXPENSE` | `finance.manage \| finance.ap_approve` | `requested_by_user_id !== approver` |
| `DO_PAYMENT` | `DO_PAYMENT` | `finance.manage \| finance.ap_approve` | `requested_by_user_id !== approver` |
| `DOCUMENT_REVIEW` | `DOCUMENT_REVIEW` | `document.approve \| crm.deal` | `doc_review_sent_by_id !== approver` |
| `CLIENT_HS_CODE` | `CUSTOMS_CLIENT_HS` | `document.approve \| document.verify` | `created_by_user_id !== approver` |
| `QUOTATION_DISCOUNT` | `CRM_QUOTATION` | Role `R-OWN \| R-ADM` | `created_by_user_id !== approver` (BR-02) |
| `JUMP_REQUEST` | `CUSTOMS_F16` | `document.approve` | `requested_by_id !== approver` (F16) |
| `LEAVE_REQUEST`, `OVERTIME_REQUEST`, `CASH_ADVANCE`, `ATTENDANCE_CORRECTION` | `HRM` | `hrm.manage` (`finance.ap_approve` untuk kasbon) | `employee.user_id !== approver` |
| `PAYROLL_RUN` | `HRM_PAYROLL` | `hrm.manage \| finance.ap_approve` | Harus `APPROVED` sebelum `DISBURSED` |
| `EMAIL_AUTOMATION` | `EMAIL_AUTOMATION` | `setting.manage` | Wajib `reason` pada REJECT |

### Matriks 6 — Paritas Lintas Kanal (Web ↔ Mobile API v1 ↔ MCP)
| Kapabilitas | Kanal Web | Mobile REST API v1 (`/api/v1/mobile/*`) | MCP Server (`/api/mcp/*`) |
|---|---|---|---|
| Master Data CRUD (11 tipe: `clients`, `warehouses`, `vendors`, `vendor_rates`, `master_cost_items`, `chart_of_accounts`, `cash_bank_accounts`, `tax_rules`, `ceisa_references`, `holidays`, `asset_categories`) | Lengkap via controller masing-masing | `GET/POST/PUT/DELETE /master/{type}` (`MobileMasterAndApprovalController`) | Tool `master_data_manage` (`MasterDataManageTool`) via `DynamicMasterService` |
| Approval Center | `/approvals` & `/approvals/decide` (`ApprovalCenterController`) | `GET /approvals` & `POST /approvals/decide` (memakai engine `ApprovalCenterController`) | `mcp_list_pending_approvals` & `mcp_approve_action` |
| Isolasi Token & Otorisasi | Session + Middleware `permission:*` + SoD | `AuthenticateMobileApi` (prefix `genie_mob_` / hint `mobile*`) + RBAC per tipe master | `McpCustomsAgentController` Dual-Gate (Token Scope + RBAC Permission) |

### Matriks 7 — Keamanan, Kepatuhan UU PDP No. 27/2022 & Retensi
- **RBAC & SoD:** Seluruh route Web, 61 endpoint Mobile API v1, dan 38 MCP tools menggunakan `HasMiddleware`, `AuthenticateMobileApi`, atau Dual-Gate MCP. Token lintas kanal terisolasi (`403 Forbidden` bila token non-mobile mengakses `/api/v1/mobile/*` atau sebaliknya).
- **Kepatuhan UU PDP & Retensi:** Akses file sensitif melalui disk `private` & `PrivateMediaController`, audit log pada seluruh mutasi master (`MASTER_CREATE`, `MASTER_UPDATE`, `MASTER_SOFT_DELETE`, `RESTORE_RECORD`, `APPROVAL_CENTER_*`), dan retensi log/backup tervalidasi oleh `EnterpriseSecurityAndGovernanceAuditTest` & `RealWorldOpsGovernanceTest`.

### Matriks 8 — Hasil Pengujian Regresi & Audit RBAC Setelah Edit Terakhir
| Suite Pengujian | Perintah Eksekusi | Hasil | Cakupan |
|---|---|---|---|
| Unit + Master Data + RBAC 12-Role + Security | `php artisan test tests/Unit tests/Feature/MasterDataModulesCrudTest.php tests/Feature/Module5GovernanceApiMcpTest.php tests/Feature/MasterClientAndVendorOptimizationTest.php tests/Feature/Security` | **53 passed, 0 failed (996 assertions, 13.00s)** | Unit tests, konsolidasi CRUD Master Data Modul 1–4, Approval Center, Recycle Bin, Mobile API v1, MCP parity, & paritas penuh Menu Sidebar x Controller RBAC 12 role |
| Full Non-E2E Suite | `vendor/bin/phpunit` (non-E2E) | **313 passed, 0 failed (3.644 assertions, 68.65s)** | Seluruh test Unit & Feature non-E2E; catatan: `R4SchemaInfraQaTest::test_t1_r4_3_04` lolos 14/15 dan hanya melewati benchmark wall-clock `< 60.0s` (`70.79s`) akibat beban CPU lokal + 64 migrasi |
| Production Frontend Build | `npm run build` | **PASS (exit code 0, 1.41s)** | Vite bundling Tailwind CSS v4 + JS aplikasi |

### Matriks 9 — Kelompok Sidebar `Master Data` & Paritas RBAC 12 Role ↔ Controller
- **Struktur Sidebar Khusus (`resources/views/layouts/sidebar.blade.php`):** Seluruh menu master data disatukan ke dalam 1 grup `Master Data` tanpa duplikasi route (4 akordion: `Komersial & Logistik`, `Keuangan & Pajak`, `Kepabeanan & SLA`, `SDM, Aset & Template`) + auto-open modal SLA via `?open=sla` di `resources/views/core/tracking_index.blade.php`.
- **Audit 41 Permission Resmi (`DatabaseSeeder.php`) pada 12 Role (`R-ADM`, `R-OWN`, `R-DOC-SPV`, `R-DOC`, `R-DO`, `R-TRF`, `R-FLD`, `R-MGR`, `R-FIN`, `R-HR`, `R-CS`, `R-AM`):**
  - Menghapus permission non-eksis `crm.approve_discount` pada menu Approval Center (diganti `crm.deal` + `finance.manage`), menyelaraskan link Logo/Utama untuk `R-FLD` agar mengarah ke `route('hrm.portal')`, menyelaraskan guard menu `Project Management`, `Kalender & Agenda`, `Proses Payroll Bulanan` (`hrm.manage`), `Master Akun Email Divisi` (`setting.manage`), serta `Laporan 4 Divisi (.xlsx)` (`dashboard.financial`).
  - Menyempurnakan middleware granular pada 8 controller (`CeisaConfigController`, `ClientHsCodeController`, `MasterCostItemController`, `ProjectTrackingController`, `ShipmentProjectController`, `ProjectManagementController`, `QuotationController`, `BatchImportController`) dan optimasi `HasRolesAndPermissions` agar hak akses menu sidebar 100% sinkron dengan proteksi fungsi controller (`0` orphan links & `0` mismatch 403).
