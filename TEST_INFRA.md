# E2E Test Infra: GENIE ERP v2.0 (`PATS_CEISA`)

## Test Philosophy
- Opaque-box, requirement-driven. Zero dependency on internal implementation design or private service methods.
- Derived strictly from `ORIGINAL_REQUEST.md`, `PROJECT.md § Feature Inventory`, `docs/PRD_GENIE_ERP_v2.0.md`, and `docs/BRD_GENIE_ERP_v2.0.md`.
- Methodology: Category-Partition + Boundary Value Analysis (BVA) + Pairwise Combinatorial Testing + Real-World PPJK & Freight Forwarding Workload Testing.

## Feature Inventory
| # | Feature | Source (requirement) | Tier 1 | Tier 2 | Tier 3 |
|---|---------|---------------------|:------:|:------:|:------:|
| 1 | `R1.1` MCP API Auth & Scope | `ORIGINAL_REQUEST §R1`, `PROJECT §1` | 5 | 5 | ✓ |
| 2 | `R1.2` CEISA API Auth & Webhook Secret | `ORIGINAL_REQUEST §R1`, `PROJECT §2` | 5 | 5 | ✓ |
| 3 | `R1.3` Meta WABA HMAC & Schema Align | `ORIGINAL_REQUEST §R1`, `FSD §3.7` | 5 | 5 | ✓ |
| 4 | `R1.4` Client Portal Lockdown | `PRD FR-UI-05`, `BRD BR-17` | 5 | 5 | ✓ |
| 5 | `R1.5` Web RBAC `HasMiddleware` & Quotation Auth | `ORIGINAL_REQUEST §R1`, `BRD BR-18` | 5 | 5 | ✓ |
| 6 | `R1.6` HRM IDOR, Biometrics, Leave & Kasbon | `PRD FR-HRM-01..06`, `BRD BR-10..11` | 5 | 5 | ✓ |
| 7 | `R1.7` Secret Scrubbing & AI HTTP Client | `ORIGINAL_REQUEST §R1`, `PROJECT §7` | 5 | 5 | ✓ |
| 8 | `R1.8` Private Disk Storage & MIME Allowlist | `PRD FR-HRM-01`, `FR-MST-02` | 5 | 5 | ✓ |
| 9 | `R1.9` Salary Encryption, Auditable & Pivot Guard | `BRD BR-19`, `FSD §2.3` | 5 | 5 | ✓ |
| 10 | `R2.1` Vendor Detail Route & Client HS RBAC | `PRD FR-MST-03`, `PROJECT §10` | 5 | 5 | ✓ |
| 11 | `R2.2` F15 Extraction & No-Dummy Contract | `ORIGINAL_REQUEST §R2`, `PROJECT §11` | 5 | 5 | ✓ |
| 12 | `R2.3` CEISA HS/Manifest & Fail-Closed Config | `PRD FR-DOC-02`, `FR-DOC-05` | 5 | 5 | ✓ |
| 13 | `R2.4` F15 Async Queue Jobs & F16 Jump Approval | `PRD FR-IMP-01..03`, `FR-JMP-01..03` | 5 | 5 | ✓ |
| 14 | `R2.5` Cross-Document Validation `V01–V10` + ISO 6346 | `PRD FR-IMP-04`, `PROJECT §14` | 5 | 5 | ✓ |
| 15 | `R2.6` Surat Kuasa `< 30 hari` Enforcement (`BR-03`) | `BRD BR-03`, `PROJECT §15` | 5 | 5 | ✓ |
| 16 | `R3.1` Pre-Funding Escrow Gate (`BR-05`) | `PRD FR-FIN-02`, `BRD BR-05` | 5 | 5 | ✓ |
| 17 | `R3.2` AP SoD > Rp 10 Juta (`BR-01`) & MCP Statuses | `PRD FR-FIN-03`, `BRD BR-01` | 5 | 5 | ✓ |
| 18 | `R3.3` P19 Actual-Cost Invoicing & Settlement | `PRD FR-FIN-01`, `BRD BR-07` | 5 | 5 | ✓ |
| 19 | `R3.4` P&L Query Fix (`amount` & `jenis_layanan`) | `ORIGINAL_REQUEST §R3`, `PROJECT §19` | 5 | 5 | ✓ |
| 20 | `R3.5` PPN 1.1% Consistency (PMK 71/2022 `BR-07`) | `PRD FR-FIN-01`, `BRD BR-07` | 5 | 5 | ✓ |
| 21 | `R3.6` Double-Entry GL Synchronization | `BRD BR-13`, `PROJECT §21` | 5 | 5 | ✓ |
| 22 | `R3.7` Period Reopen & Equity Fallback Fix | `PRD FR-ACC-02..03`, `BRD BR-12` | 5 | 5 | ✓ |
| 23 | `R3.8` Annual PPh 21 & Form 1721-A1 Fix (`BR-08`) | `PRD FR-PAY-01..04`, `BRD BR-08..09` | 5 | 5 | ✓ |
| 24 | `R2.7` Gate-Out Persistence & Offline Behandle (`FR-TRF-02`) | `PRD FR-TRF-01..03`, `PROJECT §24` | 5 | 5 | ✓ |
| 25 | `R2.8` Live Radar, `ShipmentEvent` & Demurrage Alerts | `PRD FR-DO-02`, `BRD BR-14` | 5 | 5 | ✓ |
| 26 | `R2.9` Division Reports, Sales Visit JS, 10 Views & Modular `document_*` | `PRD FR-UI-01..04`, `PROJECT §26` | 5 | 5 | ✓ |
| 27 | `R4.1` Non-Destructive Schema Consolidation & FKs | `ORIGINAL_REQUEST §R4`, `PROJECT §27` | 5 | 5 | ✓ |
| 28 | `R4.2` Backup, Timezone & Repo Cleanup | `ORIGINAL_REQUEST §R4`, `PROJECT §28` | 5 | 5 | ✓ |
| 29 | `R4.3` Full 35+ PHPUnit Suite & Honest Docs | `ORIGINAL_REQUEST §R4`, `PROJECT §29` | 5 | 5 | ✓ |

## Test Architecture
- **Test runner**: PHPUnit via Laravel Artisan (`php artisan test tests/Feature/E2E`) or `vendor/bin/phpunit --do-not-cache-result tests/Feature/E2E` under `phpunit.xml` (`APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, `MAIL_MAILER=array`, `SESSION_DRIVER=array`).
- **Base harness**: `tests/Feature/E2E/E2ETestCase.php` (`RefreshDatabase`, lightweight 5-row BTKI stub, `seedRolesAndPermissions($strictBr01Sod = true)`, `seedAccountingDefaults()`, `actingAsRole()`, `createMcpToken()`, composable `Http::fake()` stubs for CEISA/OpenAI/Meta/Radar, ISO 6346 helpers, signed webhook helpers, PDF/PNG/ZIP upload generators, and entity setup helpers).
- **Test case format**: Standard Laravel PHPUnit `Feature` test classes extending `Tests\Feature\E2E\E2ETestCase`, exercising HTTP routes (`web.php`, `api.php`), Artisan commands (`console.php`), Blade DOM/JSON outputs, and observable DB/storage/audit/mail/queue state.
- **Directory layout**:
  - `tests/Feature/E2E/E2ETestCase.php` (shared base harness)
  - `tests/Feature/E2E/Tier1/` (`R1SecurityApiAuthTest.php`, `R1PortalRbacStorageAuditTest.php`, `R1HrmSecurityTest.php`, `R2CorePpjkIntakeValidationTest.php`, `R3FinanceEscrowSodGlTaxTest.php`, `R2PortRadarUiTest.php`, `R4SchemaInfraQaTest.php`)
  - `tests/Feature/E2E/Tier2/` (`R1SecurityApiAuthBoundaryTest.php`, `R1PortalRbacStorageAuditBoundaryTest.php`, `R1HrmSecurityBoundaryTest.php`, `R2CorePpjkIntakeValidationBoundaryTest.php`, `R3FinanceEscrowSodGlTaxBoundaryTest.php`, `R2PortRadarUiBoundaryTest.php`, `R4SchemaInfraQaBoundaryTest.php`)
  - `tests/Feature/E2E/Tier3/` (`CrossFeaturePairwiseTest.php`)
  - `tests/Feature/E2E/Tier4/` (`RealWorldPpjkLifecycleTest.php`, `RealWorldOpsGovernanceTest.php`)

## Real-World Application Scenarios (Tier 4)
| # | Scenario | Features Exercised | Complexity |
|---|----------|--------------------|------------|
| 1 | `T4-01` Complete Import BC 2.0 (PIB) Lifecycle (CRM -> CEISA -> Escrow -> DO -> Gate-Out -> P19 -> GL -> P&L) | R1.8, R2.3, R2.6, R3.1..R3.6 | High |
| 2 | `T4-02` Complete Export BC 3.0 (PEB) Lifecycle (Booking -> PEB -> NPE -> Stuffing -> Final B/L -> P19) | R1.8, R2.3, R2.9, R3.3, R3.5, R3.6 | High |
| 3 | `T4-03` F15 Batch ZIP -> V01–V10 Validation -> Split Review -> F16 Stage Jump -> CEISA -> Settlement | R2.2, R2.4, R2.5, R3.3, R3.6 | High |
| 4 | `T4-04` Jalur Merah Physical Behandle (Offline PWA -> 4-Stage Photos -> SPPB -> Gate-Out) | R1.8, R2.7, R3.3 | Medium |
| 5 | `T4-05` HRM UU PDP Biometric -> Leave Transfer -> Kasbon -> Payroll TER -> Dec Reconciliation -> 1721-A1 | R1.6, R1.8, R1.9, R3.8 | High |
| 6 | `T4-06` Omnichannel WhatsApp WABA -> Client Portal Self-Service -> Demurrage H-3/H-2/H-1 Escalation | R1.3, R1.4, R1.8, R2.8 | High |
| 7 | `T4-07` Accounting Period Lock -> Blocked Mutation -> Period Reopen -> Reversal -> 10-Yr Backup | R3.6, R3.7, R4.2 | Medium |
| 8 | `T4-08` MCP AI Agent Autonomous Customs & Finance Orchestration (With Security & SoD Guardrails) | R1.1, R2.3, R3.2, R3.5 | High |
| 9 | `T4-09` Commercial Failure-Recovery (Surat Kuasa Expiry -> Renewal -> Sales Visit -> Discount Approval -> Project) | R1.8, R2.6, R2.9 | Medium |
| 10 | `T4-10` Pre-Funding Escrow Bypass & Multi-Deposit Partial Settlement Workflow | R1.9, R3.1, R3.3, R3.6 | Medium |
| 11 | `T4-11` Live Radar Telemetry, Vessel Delay & Multi-Channel Division Notification Workflow | R1.5, R2.8, R2.9 | Medium |
| 12 | `T4-12` Task Delegation (`To-Do` F23) & Division Reporting Operational Loop | R2.9, R3.4 | Medium |
| 13 | `T4-13` Rollback Draft & Post-CEISA Edit Governance (`workflow.rollback_stage` & `edit_after_ceisa`) | R1.5, R2.3 | Medium |
| 14 | `T4-14` Security Incident Containment & Multi-Vector Attack Resistance Journey | R1.1..R1.6, R1.8, R3.2 | High |
| 15 | `T4-15` Vendor Bill AP Lifecycle Across All 4 Categories + Cash/Bank Reconciliation | R2.1, R3.2, R3.6 | Medium |
| 16 | `T4-16` Disaster Recovery, Clean Migration, Timezone Scheduling & Test Gate Verification | R4.1, R4.2, R4.3 | Medium |

## Coverage Thresholds
- Tier 1: >= 5 per feature (`>= 145`; target: `145`)
- Tier 2: >= 5 per feature (`>= 145`; target: `145`)
- Tier 3: >= N pairwise combinations (`>= 29`; target: `30`)
- Tier 4: >= max(5, N/2) realistic application scenarios (`>= 15`; target: `16`)
- **Total Target**: **336 test cases**
