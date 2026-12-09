# GENIE ERP - Architecture, Authorization Policies & API/MCP Overview

> Generated from verified codebase inspection (`PHP 8.3`, `Laravel 13.8`, `PHPUnit 12.5`).

---

## 1. Modular Service & Controller Architecture

To keep domain controllers and extraction engines cohesive and testable, large modules are organized into dedicated sub-namespaces and controller traits while preserving full backwards compatibility:

### A. Shipment Document Extraction & OCR Engine (`app/Services/Shipment/`)
- `DocumentExtractionService.php` - Orchestrator (`extractFromDocumentsAuto`, `extractFromDocuments`, `extractSingleDocumentSummary`) supporting 100% offline Rule Engine (`RULE_ENGINE_NO_AI`) and optional `auto` AI fallback.
- `Extraction/ExtractsPdfTextAndOcrTrait.php` - Multi-backend text/PDF parser (`smalot/pdfparser`, `pdftotext`, pure-PHP raw/encrypted stream extractor, GD image preprocessing + WinRT/Tesseract local OCR, and AI PDF page rendering).
- `Extraction/DetectsPartiesAndTransportTrait.php` - Importer/Exporter party detection, shipping line/vendor resolver, B/L & Invoice header detection, vessel/voyage/flag resolution, port & customs office (`kode_kantor`) mapping, and container extraction.
- `Extraction/ParsesCargoAndCommercialTrait.php` - Localized numbers, weights & packaging, commercial values/incoterms, structured Invoice/Packing List tables (`parseGenericStructuredRows`, unnumbered fallback, client HS dictionary), ISO 6346 container checksum validation, and unit normalization.
- `Extraction/ExtractsBundleAndCooTrait.php` - Bundle sectioning & classification (`classifyBundleFile`), ZIP/image bundle expansion, COO metadata extraction & enrichment, cross-validation, and duplicate B/L lookup.

### B. CEISA 4.0 Data Registries (`app/Services/Ceisa/Data/`)
- `BtkiMasterTariffRegistry.php` - Static BTKI 2022 tariff registry (`PMK No. 26/PMK.010/2022`), consumed via `CeisaBtkiTariffSyncService::getBtkiMasterTariffRegistry()`.
- `HsCodeKnowledgeBase.php` - Built-in HS Code & Lartas document requirement knowledge base, consumed via `CeisaHsCodeService`.

### C. Controller Concerns (`app/Http/Controllers/Concerns/`)
- `HandlesCustomsWizardSharedTrait.php` - Shared Import/Export customs file classifier (`classifyFileForCustoms`), AI readiness options, storage disk resolution, extraction file path discovery, and payload replacement guards for `BC20Controller` and `BC30Controller`.
- `HandlesBc20WizardTrait.php` - BC 2.0 (PIB) wizard sync payload builder, editability guard, preview/doc linking, persistent extraction sync, reference options, and wizard state merge.
- `HandlesBc30WizardTrait.php` - BC 3.0 (PEB) wizard sync payload builder, preview/doc linking, persistent extraction sync, reference options, and wizard state merge.
- `HandlesHrmPayrollTrait.php` - Payroll batch generation (TER PMK 168/2023 + December Article 17 reconciliation + BPJS caps + Kasbon/Overtime/Saturday/Late rules), approval, GL disbursement, and payslip printing.
- `HandlesHrmImportExportTrait.php` - Employee CSV export/template/import, Attendance CSV export/monthly recap/template/import, and Payroll Excel/Bank transfer CSV exports.

### D. Core Business Services (`app/Services/`)
- **Finance & Accounting**: `Accounting\AccountingService`, `Accounting\EnterpriseFinanceService`, `Finance\BankReconciliationService`, `Finance\ProjectExpenseCollectorService`.
- **CEISA & Customs**: `Ceisa\CeisaAuthService`, `Ceisa\CeisaClientService`, `Ceisa\CeisaDocumentService`, `Ceisa\CeisaDocumentSyncService`, `Ceisa\CeisaExportImportService`, `Ceisa\CeisaHsCodeService`, `Ceisa\CeisaKursService`, `Ceisa\CeisaManifestService`, `Ceisa\CeisaPayloadSerializer`, `Ceisa\DocumentBC20Service`, `Ceisa\DocumentBC30Service`.
- **Shipment & Workflow**: `Shipment\BatchImportService`, `Shipment\CrossDocumentValidationService` (Rules `V01`–`V10`), `Shipment\EnterpriseCoreService`, `Shipment\ShipmentDiscrepancyService`, `Shipment\ShipmentWorkflowService`, `Shipment\StageJumpService`.
- **HRM (UU PDP & PMK 168/2023)**: `Hrm\AnnualTaxReconciliationService`, `Hrm\BiometricVerificationService`, `Hrm\EnterpriseHrmService`, `Hrm\FaceVerificationService`, `Hrm\HrmPolicyCalculator`, `Hrm\TaxTerCalculatorService`.
- **Omnichannel, Security & Productivity**: `Crm\EnterpriseCrmService`, `Crm\MetaWabaService`, `Email\*`, `Calendar\GoogleCalendarService`, `Security\DocumentUploadGuard`, `Todo\DailyRoleTodoService`, `Tracking\*`.

---

## 2. Authorization Policies (`app/Policies/`)

All 12 registered policies extend Laravel `HandlesAuthorization` with `before()` SuperAdmin bypass and enforce role/permission + ownership boundaries (`AppServiceProvider` `Gate::before` + Controller `HasMiddleware` + Policy `Gate::authorize`):

| Policy Class | Bound Model | Key Abilities |
|---|---|---|
| `CeisaDocumentPolicy` | `App\Models\CeisaDocument` | `viewAny`, `view`, `create`, `update`, `submit`, `delete` |
| `ClientInvoicePolicy` | `App\Models\ClientInvoice` | `viewAny`, `view`, `create`, `update`, `pay`, `delete` |
| `QuotationPolicy` | `App\Models\Quotation` | `viewAny`, `view`, `create`, `update`, `delete` |
| `ShipmentPolicy` | `App\Models\Shipment` | `viewAny`, `view`, `create`, `update`, `delete`, `uploadDocument`, `verifyDocument`, `submitCeisa`, `requestDo`, `releaseDo`, `updateTraffic`, `gateOut`, `deliverPod` |
| `VendorBillPolicy` | `App\Models\VendorBill` | `viewAny`, `view`, `create`, `update`, `approve` (`finance.ap_approve`), `pay`, `delete` |
| `ClientPolicy` | `App\Models\Client` | `viewAny`, `view`, `create`, `update`, `downloadLegal`, `delete` |
| `EmployeePolicy` | `App\Models\Employee` | `viewAny`, `view` (HRM or self `$employee->user_id`), `create`, `update`, `delete` |
| `JournalEntryPolicy` | `App\Models\JournalEntry` | `viewAny`, `view`, `create`, `update`, `reverse`, `delete` |
| `CashBankAccountPolicy` | `App\Models\CashBankAccount` | `viewAny`, `view`, `create`, `update`, `mutate`, `reconcile`, `delete` |
| `AssetPolicy` | `App\Models\Asset` | `viewAny`, `view`, `create`, `update`, `assign`, `returnAsset`, `delete` |
| `PayrollRunPolicy` | `App\Models\PayrollRun` | `viewAny`, `view`, `export`, `generate`, `approve`, `disburse`, `delete` |
| `ClientDepositPolicy` | `App\Models\ClientDeposit` | `viewAny`, `view`, `create`, `confirm`, `deduct`, `delete` |

---

## 3. API & MCP Transport Surface (`routes/api.php` & Artisan STDIO)

### A. CEISA 4.0 Integration API (`/api/v1/ceisa`)
Protected by `throttle:webhook-api` and `ceisa.api:<permission>` middleware:
- `POST /webhook` (inbound CEISA callback)
- `POST /bc-20/submit`, `POST /bc-30/submit`
- `POST /kurs/sync`, `POST /tarif-hs/sync`
- `GET /dokumen/{nomorAju}/status`, `GET /kurs/{valuta}`, `GET /tarif-hs/{hsCode}`

### B. Mobile REST API v1 (`/api/v1/mobile`)
Protected by `mobile.api` Bearer auth, granular permission middleware, and `mobile-login` / `mobile-api` rate limiters:
- **Auth & Profile**: `/auth/login`, `/auth/verify-otp`, `/auth/logout`, `/me`, `/dashboard`, `/settings`
- **Core Operations**: `/shipments`, `/shipments/system-sources`, `/shipments/{id}`, `/shipments/pull-from-source`, `/shipments/{id}/advance-stage`, `/shipments/{id}/upload-document`, `/bc-20*`, `/bc-30*`, `/do*`, `/traffic*`
- **Field Sales & CRM**: `/sales/live`, `/sales/route`, `/sales/targets`, `/sales/activity-report`, `/sales/visits*`, `/sales/ping`, `/crm/clients`, `/crm/quotations`, `/inbox`
- **HRM ESS**: `/hrm/attendance`, `/hrm/clock`, `/hrm/leaves`, `/hrm/payslips`
- **Finance, Assets, Projects, Master & Approvals**: `/finance/summary`, `/finance/invoices`, `/finance/bills*`, `/accounting/trial-balance`, `/assets*`, `/projects*`, `/todos*`, `/calendar*`, `/master/{type}*`, `/approvals*`

### C. WhatsApp Meta Cloud API Webhook (`/api/webhook/whatsapp`)
- `GET /` (webhook verification) & `POST /` (inbound messages, rate-limited)

### D. MCP Server - Dual Transport (HTTP/SSE `/api/mcp/*` & STDIO `php artisan mcp:serve`)
Enforces Dual-Gate Authorization (Token Scopes + User RBAC) via `McpAuthorizationAndRpcService`, exposing **41 registered tools** (`McpToolRegistry`):
1. **Customs & CEISA (11)**: `customs_parse_packing_list`, `customs_check_hs_code`, `customs_detect_shipment`, `customs_generate_declaration`, `customs_get_kurs_pajak`, `customs_check_ceisa_status`, `customs_audit_bc20`, `customs_audit_bc30`, `customs_manage_bc20`, `customs_manage_bc30`, `customs_match_product_hs` (+ aliases such as `manage_pib`, `manage_peb`, `match_product_hs`)
2. **Operations, DO & Traffic (7)**: `shipment_list_projects`, `shipment_get_detail`, `shipment_create_project`, `shipment_update_status`, `do_manage_workflow`, `traffic_track_containers`, `traffic_assign_fleet`
3. **Finance, Accounting & Tax (8)**: `finance_get_summary`, `finance_manage_invoice`, `finance_manage_vendor_bill`, `finance_get_cash_bank_balances`, `finance_record_cash_mutation`, `accounting_get_profit_loss`, `accounting_reports`, `tax_get_summary`
4. **CRM, HRM, Governance & Enterprise (15)**: `crm_search_clients`, `crm_send_whatsapp`, `hrm_get_attendance_summary`, `hrm_get_payroll_summary`, `mcp_approve_action`, `mcp_list_pending_approvals`, `mcp_delete_record`, `sales_tracking_manage`, `core_risk_and_pull`, `hrm_enterprise_manage`, `asset_manage`, `project_and_todo_manage`, `calendar_manage`, `system_settings_manage`, `master_data_manage`
