# GENIE ERP (PATS_CEISA) — Master Enterprise Audit, Process Map & Remediation Plan v3.0

**Audit Date:** 2 December 2026  
**Codebase Baseline:** PHP 8.3.28 / Laravel 13.20.0 / PHPUnit 12.5.31 / Tailwind CSS v4 + Vite 8  
**Baseline Test Run (`php artisan test --compact`):** 645 tests, 642 passed, 3 failed (479.4s)

---

## 1. System Architecture & Inventory

| Layer | Count | Key Components |
|---|---|---|
| **Routes** | 527 total | `core` (92), `api` (73: CEISA v1, MCP, WABA webhook, Mobile v1), `hrm` (66), `finance` (42), `crm` (26), `bc-20` (21), `email-center` (20), `bc-30` (20), `setting`/`settings` (38), `accounting` (14), `print` (10), `portal` (10) |
| **Controllers** | 58 | Web Domain Controllers, `Api\CeisaApiController`, `Api\McpCustomsAgentController`, `Api\Mobile\*` (4 controllers), `ClientPortalController`, `TruckingPortalController`, `PrivateMediaController` |
| **Services** | 41 | `Ceisa\*` (12), `Shipment\*` (6), `Hrm\*` (6), `Email\*` (5), `Tracking\*` (3), `Accounting\*` (2), `Crm\*` (2), `Ai\*` (1), `Finance\*` (1), `Calendar\*` (1), `Todo\*` (1), `DivisionMailService` (1) |
| **Models** | 113 | 23 with `SoftDeletes`, 90 without; 4 `Policies`; 2 `Observers` (`JournalEntryObserver`, `JournalLineObserver`) |
| **Jobs & Commands** | 3 Jobs, 13 Commands | `ExtractBatchZipJob`, `ProcessDocumentOcrJob`, `RunCrossValidationJob`; 7 scheduled commands in `routes/console.php` |
| **Migrations & Views** | 59 migrations, 162 Blade views | Dual-DB compatible (MySQL production, SQLite `:memory:` test suite) |
| **Official Roles (12)** | `R-ADM`, `R-OWN`, `R-DOC-SPV`, `R-DOC`, `R-DO`, `R-TRF`, `R-FLD`, `R-MGR`, `R-FIN`, `R-HR`, `R-CS`, `R-AM` | Seeded in `DatabaseSeeder.php` with `HasRolesAndPermissions` & `Gate::before` |

---

## 2. End-to-End PPJK Business Process & Entity Map

```
Client (Surat Kuasa >= 30d [BR-03])
  └─▶ Quotation (Discount > 10% -> R-OWN Approval [BR-02])
        └─▶ Sales Order
              └─▶ Shipment Project (Central Hub + 11 Pos Tracking + SLA)
                    ├─▶ Shipment Documents (BL, Invoice, PL, COO, Permits)
                    │     ├─▶ F15 Batch Import (Extract -> Classify -> OCR -> Cross-Doc V01-V10)
                    │     └─▶ F16 Stage Jump (ProjectJumpRequest + R-DOC-SPV Approval)
                    ├─▶ HS Code Classification (Client HS Dictionary + BTKI + AI Suggestion -> Human Review)
                    ├─▶ Customs Declaration (BC 2.0 PIB / BC 3.0 PEB)
                    │     ├─▶ Dual-Panel Client / SPV Review Approval Gate
                    │     └─▶ CEISA 4.0 Gateway (Schema Check -> Submit/Retry Idempotent -> Status/Response -> Billing MPN G3 / SPPB / NPE)
                    ├─▶ Pre-Funding Escrow Gate [BR-05] (Client Deposit Lock + Exposure Check -> MPN G3 Payment -> GL)
                    ├─▶ Delivery Order (Shipping Line Email -> NOA/Invoice -> DO Payment Request -> DO Release -> Free Time/Demurrage)
                    ├─▶ Traffic & Trucking (Surat Tugas -> Field Behandle 4-Stage -> Trucking Portal SJ/LOLO/Gate-In/Gate-Out/POD -> Verified Op Cost)
                    ├─▶ Vendor Bills AP (Duplicate Check -> Approval > Rp 10jt + SoD [BR-01] -> Payment -> GL)
                    ├─▶ Client Invoice AR (Split JASA PPN 1.1% [BR-07] vs REMBES Non-Tax -> Approval -> Issued -> Partial/Full Payment / Deposit Offset -> GL)
                    └─▶ Accounting & Governance (Double-Entry Balanced GL -> Bank Recon -> Depreciation -> Period Lock -> Trial Balance / P&L / BS)

Supporting Cross-Cutting Ecosystems:
- HRM & Payroll: Recruitment/Contract -> Attendance (Geofence + UU PDP Biometric Consent/Private Storage/AES-256) -> Leave (BR-06 Auto-Handover) / Overtime / Kasbon -> Payroll (TER PMK 168 + Dec 1721-A1 + BPJS JP Cap) -> Exit Clearance + Asset Return
- Communications: 5 Isolated Email Accounts (Finance, Document, Traffic, HRM, DO) + Automation Approval + Meta WABA + Unified Inbox
- Channels & Governance: Web + Client Portal + Trucking Portal + Mobile REST API v1 + MCP Tools + Centralized Approval Center + AuditLog + SoftDelete/Restore
```

---

## 3. Prioritized Gap Register (Verified from Code Inspection)

### P0 — Critical (Security, Financial/GL Integrity, Approval Bypass, Customs Compliance)

| ID | Module | Finding & Root Cause | Target Fix |
|---|---|---|---|
| **P0-FIN-01** | Finance Ops | `FinanceOpsController::payExpense()` imports & calls non-existent `App\Models\ShipmentCostItem::create()` (fatal crash); lacks status guard (`APPROVED`/`PAID`), SoD, bank balance check, and GL posting. | Replace with `CostItem` / `ShipmentOperationCost` (or link cleanly), enforce `APPROVED` state + `lockForUpdate()` + bank balance + GL journal. |
| **P0-FIN-02** | Accounting GL | `AccountingService::recordClientInvoicePayment()` & `recordVendorBillPayment()` key idempotency on parent `$invoice->id`/`$bill->id`, silently dropping 2nd+ partial payments from GL. | Use unique per-payment idempotency key (`INVOICE_PAYMENT`, `$paymentTrxId` / `BILL_PAYMENT`, `$vendorPayment->id`) and post each payment amount. |
| **P0-FIN-03** | Client Invoice | `ClientInvoiceController::revise()` voids parent without reversing GL, skips GL on revised invoice, skips `AccountingPeriod::isDateLocked()`, and copies old taxes instead of recalculating on `adjustment_amount_idr`. `addItem`/`updateItem`/`deleteItem` mutate totals without updating GL and zero out `biaya_pelayaran_idr`/`biaya_trucking_idr`. | Reverse/re-post GL safely (or restrict line edits to `DRAFT` before GL posting, with explicit `issue()`/`void()`/`creditNote()`/`debitNote()`), enforce period lock, recalculate PPN/PPh on revise. |
| **P0-FIN-04** | Accounting | `GET /accounting` runs `syncHistoricalTransactions()` causing double-posting on deposit-paid invoices; Balance Sheet mixes all-time A/L/E with period-filtered `$currentEarnings` (out of balance); `reopenPeriod()` bypasses `JournalLineObserver`. | Move historical sync to explicit command/action and account for `deposit_deducted_idr`; compute cumulative `$currentEarnings` as of `$dateTo` + include all EQUITY accounts; delete closing lines individually or reverse cleanly. |
| **P0-FIN-05** | Accounting GL | `payDoPayment()`, `CashBankController::storeAccount()`/`storeTransaction()`, `FinanceRecordCashMutationTool`, and `AccountingGovernanceController::runDepreciation()` never post GL journals; `createBalancedEntry()` checks idempotency outside `DB::transaction()`. | Post balanced GL entries for DO payment, cash/bank opening/manual mutations, and asset depreciation (with period lock); lock inside `DB::transaction()`. |
| **P0-FIN-06** | Escrow Gate | `AccountingService::recordCustomsBillingPayment()` queries `ClientDeposit` without `lockForUpdate()`, never reserves/earmarks deposits or checks total exposure, and silently bypasses escrow for `R-OWN`/`R-ADM`/`setting.manage` even with `bypassEscrowCheck=false`. Bank balance not locked/checked on MPN G3 payout. | Add `lockForUpdate()` on client deposits & bank account, compute net unencumbered deposit minus active MPN/AR exposure, require explicit `bypass_escrow=true` + `bypass_reason` + `R-OWN` permission, and deduct/earmark deposit or record exposure. |
| **P0-FIN-07** | Client Deposit | `ClientDepositController::deduct()` lacks `$inv->client_id === $deposit->client_id` check; no `confirm`/`clearFunds`, `refund`, `adjust`, or client ledger endpoints. | Enforce client ownership match, add `confirm()`, `refund()`, `adjust()`, and client ledger endpoints with `lockForUpdate()`. |
| **P0-APP-01** | Approval Center | No enterprise-wide Centralized Approval Center; `Approval` model only tracks `VendorBill`; approvals scattered across 9 controllers. | Build unified `ApprovalCenterController` + `/approvals` UI aggregating all 14+ approval workflows (Pending, Submitted, Approved, Rejected, Revision, History, Rules) backed by existing domain services. |
| **P0-APP-02** | SoD & State Guards | Web approval endpoints (`VendorBill`, `ExpenseRequest`, `DoPaymentRequest`, `Quotation`, `JumpRequest`, `Leave`, `Overtime`, `AttendanceCorrection`, `CashAdvance`, `PayrollRun`) lack `created_by`/requester self-approval SoD checks and state-machine guards; `DocumentReviewController::approve()` allows `R-DOC` (`document.verify`) self-approval; `vendor_bills` lacks `created_by_user_id`. | Add `vendor_bills.created_by_user_id` migration, enforce SoD helper across all approval endpoints & MCP, enforce strict status transition guards (`PENDING`->`APPROVED`/`REJECTED`, `APPROVED`->`DISBURSED`). |
| **P0-CUS-01** | Customs / CEISA | `BC20Controller::submit()`/`retrySubmit()`, `BC30Controller::submit()`/`retrySubmit()`, and `CeisaDocumentService::submit()` do NOT enforce `requiresDocReviewApprovalBlocking()`. | Enforce `requiresDocReviewApprovalBlocking()` in `CeisaDocumentService::submit()` (covers Web, API, and MCP uniformly). |
| **P0-CUS-02** | CEISA Gateway | `CeisaClientService::send()` treats HTTP 200 JSON with `status: 'error'`/`'FAILED'` as success. | Inspect response payload business status (`status`/`kodeStatus`/`success`) alongside HTTP status before returning `success: true`. |
| **P0-CUS-03** | F16 Stage Jump | `ShipmentProjectController::advanceStage()` accepts arbitrary `target_stage` with only `document.create` and bypasses `ProjectJumpRequest` / `R-DOC-SPV` approval! | Restrict `advanceStage()` to sequential next-stage transitions only (`STAGE_ORDER[$currentStage]`); require `StageJumpService::requestJump()` (`ProjectJumpRequest`) whenever skipping stages. |
| **P0-HRM-01** | Payroll / Tax | `employees.tax_id_npwp` column does not exist -> `hasNpwp` is always `false` -> +20% PPh 21 over-withholding for every employee! `AnnualTaxReconciliationService` omits company BPJS taxable premiums; `PdfController` blocks employees from own 1721-A1. | Add `employees.tax_id_npwp` migration + model/UI support (fallback to `npwp` if set), include taxable company BPJS in 1721-A1 reconciliation, allow employee self-access to own 1721-A1 PDF. |
| **P0-SEC-01** | Auth / Security | `/quick-login/{roleCode}` open in staging/uat/testing and unconditionally rendered in `welcome.blade.php` and `settings/index.blade.php`. | Guard route, controller (`!app()->environment('local')`), and ALL 5 Blade views with `app()->environment('local')`. |
| **P0-CRM-01** | CRM BR-02/03 | `QuotationController::updateStatus()` & `convertToProject()` bypass `discount_approval_status === 'PENDING_APPROVAL'`; `convertToSalesOrder()` skips BR-03 Surat Kuasa check. | Block `SENT`/`ACCEPTED`/`convertToProject`/`convertToSalesOrder` when `discount_approval_status === 'PENDING_APPROVAL'`; enforce BR-03 & SystemSettings in `convertToSalesOrder()`. |
| **P0-COM-01** | WABA / Inbox | `InboxController::sendWhatsAppMessage()` only writes DB row and never calls `MetaWabaService`. | Route outbound reply through `MetaWabaService::sendTextMessage()` (and log delivery status). |
| **P0-MCP-01** | MCP Governance | REST MCP endpoints skip user RBAC & `McpCallLog`/`AuditLog`; no `Idempotency-Key`; MCP approval/delete/cash-mutation tools bypass SoD/period-lock/GL; `execute()` hardcodes `isError: false`. | Enforce RBAC + `McpCallLog` + `AuditLog` on all MCP REST routes; add `Idempotency-Key` support for write tools; enforce SoD/period-lock/GL/human-in-the-loop guards; return accurate `isError`. |
| **P0-UI-01** | UI / Design | 14 Blade views (incl. `layouts/app.blade.php`) load `https://cdn.tailwindcss.com`. | Replace Play CDN with `@vite(['resources/css/app.css', 'resources/js/app.js'])` across all 14 views and verify `npm run build`. |

### P1 — High (Operational Completeness, Parity, Tax, SoftDeletes, Comms)

- **P1-FIN-08/09**: `TaxController` includes `VOID`/`CANCELLED` invoices; hardcoded `0.011` in `ShipmentWorkflowService`, `QuotationController`, `FinanceManageInvoiceTool`; `AccountingService` ignores `pph_amount_idr`; `pnlReport()` reads non-existent `biaya_tebus_do_idr` & counts `REMBES` as revenue; `BankReconciliationService` matches already-reconciled rows & allows 1-to-many match; Credit/Debit Note & Invoice Approval missing.
- **P1-CUS-04/05**: Shipment Cross-Document Discrepancy Center (BL vs Invoice vs PL vs PIB/PEB) UI & resolution tracking; `ClientHsCodeController` update/verification/approval status; `CeisaDocument` deletion guard.
- **P1-OPS-01/02**: `DoWorkflowController::sendVendorEmail` sends duplicate emails & `releaseDo()` skips payment guard; `updateEta()` doesn't recalc `free_time_expired_at`; `CheckDemurrageAlertsCommand` skips `DO_RELEASED` (`do_expired_at`) and notifies only 1 global user; `MobileOperationsController::releaseDo` & `trafficGateOut` bypass `ShipmentWorkflowService`; `TruckingPortalController` lacks Gate-In/Gate-Out/POD & token revocation; `TrafficWorkflowController::storeOperationCost` bypasses Finance approval.
- **P1-SEC-02**: Unseeded permissions `finance.approve` (`routes/api.php:124`) & `project.*` (`MobileOperationsController`); `CrmController::showClient` requires `crm.manage` instead of `crm.view`.
- **P1-HRM-02**: `HrmCheckPkwtRemindersCommand` unscheduled & stdout-only; `HrmOpsController::clearExitClearance` skips asset/advance/PIC/User deactivation checks; `MobileHrmAndFinanceController::clock` skips face verification & `HrmPolicyCalculator`; `Asset` lacks `SoftDeletes` & `AssetManagementController` lacks edit/destroy.
- **P1-COM-02**: `SyncEmailImapCommand` not scheduled; `QUEUED` emails have no dispatcher; `EmailCenterController::middleware()` references missing methods; `WhatsAppController::storeBroadcast` ignores `target_type`.
- **P1-DEL-01**: Soft Delete + Restore + Recycle Bin UI missing; `McpDeleteRecordTool` deletes invoices/bills without reversing GL.
- **P1-NOTIF-01**: `ErpNotification` only triggered by daily briefing; missing event-driven notifications & "Mark All Read" / Notification Center.

### P2 — Medium (UI/UX Polish, Role Dashboards, Performance)

- **P2-UI-01**: Replace 31 `#007AFF` hex occurrences with Tailwind `sky-600` tokens; remove structural emojis across Blade views in favor of Lucide SVG; replace placeholder `href="#"` links.
- **P2-UI-02**: Role-specific dashboards in `DashboardController` (`R-OWN`, `R-DOC`/`R-DOC-SPV`, `R-DO`, `R-TRF`/`R-FLD`, `R-FIN`, `R-HR`, `R-CS`/`R-AM`).
- **P2-QA-01**: Fix `R4SchemaInfraQaTest` schedule count assertion, `M1HrmStorageAuditSecurityTest` same-second timestamp tie, and optimize test seeder caching (`< 60s` target).

---

## 4. Phased Implementation Tracker

- [x] **Phase 1–3**: System Discovery, Process Map & Gap Register
- [x] **Phase 5A**: Baseline test stabilization (`M1HrmStorageAuditSecurityTest`, `R4SchemaInfraQaTest`, `DailyRoleTodoAutomationTest`)
- [x] **Phase 5B**: Schema & Security hardening (`quick-login` restricted to `local|testing`, RBAC permissions seeded, migrations for `tax_id_npwp`, `vendor_bills.created_by_user_id`, `doc_review_sent_by_id`, `SoftDeletes` on 13 tables, `approvals` extended, `shipment_discrepancies`, `mcp_idempotency_keys`, `tax_rules`)
- [x] **Phase 5C**: Customs, CEISA 4.0, Document Review SoD/Approval Gate, Cross-Document Discrepancy Center, Client HS Code Approval & F16 Stage Jump Guard
- [x] **Phase 5D**: Finance, Escrow Lock & Exposure Check, Client Deposit Cross-Client Guard/Confirm/Refund/Ledger, AP/AR Partial Payment GL, Tax Exclusion, Invoice Revise Period Lock & GL Reversal, Asset Depreciation GL
- [x] **Phase 5E**: DO Demurrage/ETA Recalc & Anti-Duplicate Email, Traffic/Trucking Lifecycle Events, CRM BR-02/03 Discount & Surat Kuasa Enforcement, HRM NPWP/Exit Clearance/PKWT Reminders, Email Center Scheduled Dispatch & Meta WABA Dispatch
- [x] **Phase 5F**: Centralized Unified Approval Center (`/approvals`), Recycle Bin & Restore (`/settings/recycle-bin`), Notification Mark-All-Read & MCP Governance (`Idempotency-Key`, REST RBAC, accurate `isError`)
- [x] **Phase 5G**: UI/UX Cleanup (Removed Tailwind Play CDN across 14 Blade views via Vite 8 CSS compilation, replaced `#007AFF` hex with `sky-600`, added 12-role focus dashboards) & `npm run build`
- [x] **Phase 7–8**: Full PHPUnit Regression, Targeted E2E Verification (`EnterpriseAuditP0P1RemediationTest`) & Final Readiness Report

---

## 5. Reconciliation & Key Remediation Summary (Verified Implementation vs BRD/PRD/FSD v2.0)

1. **`/quick-login/{roleCode}` Environment Boundary**: Documentation envisioned quick role switching for demos; implementation left it open outside `production`. Reconciled by restricting `/quick-login` to `app()->environment(['local', 'testing'])` (`AuthController::quickLogin`, Blade views) while keeping `LoginOptimizationAndOtpTest` green and blocking `staging`, `uat`, and `production` (`403`).
2. **Annual PPh 21 (`employees.tax_id_npwp` vs `AnnualTaxReconciliationService`)**: `HrmController` referenced non-existent `tax_id_npwp` causing +20% over-withholding; added column, `Employee::$fillable`, `HrmController` persistence, and HRM modal input, while preserving `total_gross` semantics expected by existing `FinanceM3RemediationTest`.
3. **Customs Pre-Submission Gate & F16 Stage Jump**: Reconciled `CeisaDocumentService::submit()` to enforce `requiresDocReviewApprovalBlocking()` uniformly across Web, API, and MCP; locked `EnterpriseCoreService::advanceToNextStage()` to sequential `STAGE_ORDER` transitions so skips require F16 `StageJumpService` approval.
4. **GL Double-Entry & Escrow Integrity**: Moved `AccountingService::createBalancedEntry()` idempotency check inside `DB::transaction()` with `lockForUpdate()`, keyed partial AR/AP payments on individual payment/cash transaction IDs, added GL reversal on invoice revision/void/MCP delete, and enforced MPN G3 open-exposure escrow checks + explicit bypass logging.
5. **Omnichannel & Exit Clearance**: Fixed `InboxController::sendWhatsAppMessage()` reading `CrmContact->phone` instead of non-existent `CrmConversation->contact_phone`, wired live `MetaWabaService` dispatch, and fixed `HrmOpsController::clearExitClearance()` asset/kasbon checks and `McpCredential` revocation (`revoked_at`).
6. **Governance & Auditability**: Added Unified Approval Center (`ApprovalCenterController`), Recycle Bin (`RecycleBinController`) over `SoftDeletes`, `ShipmentDiscrepancyService`, scheduled `email:sync-imap`, `email:dispatch-scheduled`, `hrm:check-pkwt-reminders`, and Vite 8 Tailwind v4 production bundle (`public/build/manifest.json`).
