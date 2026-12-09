# E2E Test Suite Ready

## Test Runner
- **Command**: `php artisan test tests/Feature/E2E` (discovery check `php artisan test tests/Feature/E2E --list-tests` lists **336** tests across **17** test classes / **18** PHP files)
- **Alternative direct PHPUnit command**: `php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/E2E`
- **Test configuration (`phpunit.xml`)**: `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, `MAIL_MAILER=array`, `SESSION_DRIVER=array`
- **Expected**: All **336** tests pass with exit code `0` once Milestones M2–M5 remediations land (verified in M6 Phase 1). Currently (post-M1, pre-M2), the M1 `R1*` subset passes **87/90** (`0` errors) with only the 3 tracked M2-coupled production items (`T1-R1.1-02`, `T2-R1.7-02`, `T2-R1.7-05`) failing against un-remediated M2 code, and the isolated harness checks `T3-28|T3-30` pass **2/2**.

### Suite File & Class Inventory (18 PHP Files / 17 Test Classes / 336 Tests)
- **Shared Base Harness**: `tests/Feature/E2E/E2ETestCase.php` (`0` tests)
- **Tier 1 (`145` tests, 7 classes)**:
  - `tests/Feature/E2E/Tier1/R1SecurityApiAuthTest.php` (`15`)
  - `tests/Feature/E2E/Tier1/R1PortalRbacStorageAuditTest.php` (`25`)
  - `tests/Feature/E2E/Tier1/R1HrmSecurityTest.php` (`5`)
  - `tests/Feature/E2E/Tier1/R2CorePpjkIntakeValidationTest.php` (`30`)
  - `tests/Feature/E2E/Tier1/R2PortRadarUiTest.php` (`15`)
  - `tests/Feature/E2E/Tier1/R3FinanceEscrowSodGlTaxTest.php` (`40`)
  - `tests/Feature/E2E/Tier1/R4SchemaInfraQaTest.php` (`15`)
- **Tier 2 (`145` tests, 7 classes)**:
  - `tests/Feature/E2E/Tier2/R1SecurityApiAuthBoundaryTest.php` (`15`)
  - `tests/Feature/E2E/Tier2/R1PortalRbacStorageAuditBoundaryTest.php` (`25`)
  - `tests/Feature/E2E/Tier2/R1HrmSecurityBoundaryTest.php` (`5`)
  - `tests/Feature/E2E/Tier2/R2CorePpjkIntakeValidationBoundaryTest.php` (`30`)
  - `tests/Feature/E2E/Tier2/R2PortRadarUiBoundaryTest.php` (`15`)
  - `tests/Feature/E2E/Tier2/R3FinanceEscrowSodGlTaxBoundaryTest.php` (`40`)
  - `tests/Feature/E2E/Tier2/R4SchemaInfraQaBoundaryTest.php` (`15`)
- **Tier 3 (`30` tests, 1 class)**:
  - `tests/Feature/E2E/Tier3/CrossFeaturePairwiseTest.php` (`30`: `T3-01`–`T3-30`)
- **Tier 4 (`16` tests, 2 classes)**:
  - `tests/Feature/E2E/Tier4/RealWorldPpjkLifecycleTest.php` (`8`: `T4-01`–`T4-08`)
  - `tests/Feature/E2E/Tier4/RealWorldOpsGovernanceTest.php` (`8`: `T4-09`–`T4-16`)

## Coverage Summary
| Tier | Count | Notes |
|---|---:|---|
| 1. Feature Coverage | 145 | 5 per feature across 29 features (`R1.1`–`R4.3`) |
| 2. Boundary & Corner | 145 | 5 per feature across 29 features (`R1.1`–`R4.3`) |
| 3. Cross-Feature | 30 | `T3-01`–`T3-30` pairwise combinations |
| 4. Real-World Application | 16 | `T4-01`–`T4-16` PPJK & Ops scenarios |
| **Total** | **336** | Exact match to `TEST_INFRA.md` target (`336`) |

## Feature Checklist
| # | Feature | Tier 1 | Tier 2 | Tier 3 | Tier 4 |
|---|---------|:------:|:------:|:------:|:------:|
| 1 | `R1.1` MCP API Auth & Scope | 5 | 5 | ✓ (`T3-01`, `T3-02`) | ✓ (`T4-08`, `T4-14`) |
| 2 | `R1.2` CEISA API Auth & Webhook Secret | 5 | 5 | ✓ (`T3-03`) | ✓ (`T4-01`, `T4-02`, `T4-04`, `T4-14`) |
| 3 | `R1.3` Meta WABA HMAC & Schema Align | 5 | 5 | ✓ (`T3-04`, `T3-20`) | ✓ (`T4-06`, `T4-14`) |
| 4 | `R1.4` Client Portal Lockdown | 5 | 5 | ✓ (`T3-04`, `T3-05`, `T3-28`) | ✓ (`T4-06`, `T4-14`) |
| 5 | `R1.5` Web RBAC `HasMiddleware` & Quotation Auth | 5 | 5 | ✓ (`T3-06`, `T3-07`) | ✓ (`T4-11`, `T4-13`, `T4-14`) |
| 6 | `R1.6` HRM IDOR, Biometrics, Leave & Kasbon | 5 | 5 | ✓ (`T3-08`, `T3-09`, `T3-10`) | ✓ (`T4-05`, `T4-14`) |
| 7 | `R1.7` Secret Scrubbing & AI HTTP Client | 5 | 5 | ✓ (`T3-11`) | - (covered in Tiers 1–3) |
| 8 | `R1.8` Private Disk Storage & MIME Allowlist | 5 | 5 | ✓ (`T3-05`, `T3-09`, `T3-19`, `T3-30`) | ✓ (`T4-01`, `T4-02`, `T4-04`, `T4-05`, `T4-06`, `T4-09`, `T4-14`) |
| 9 | `R1.9` Salary Encryption, Auditable & Pivot Guard | 5 | 5 | ✓ (`T3-12`, `T3-27`) | ✓ (`T4-01`, `T4-05`, `T4-09`, `T4-10`, `T4-14`) |
| 10 | `R2.1` Vendor Detail Route & Client HS RBAC | 5 | 5 | ✓ (`T3-13`) | ✓ (`T4-01`, `T4-15`) |
| 11 | `R2.2` F15 Extraction & No-Dummy Contract | 5 | 5 | ✓ (`T3-11`, `T3-14`) | ✓ (`T4-03`) |
| 12 | `R2.3` CEISA HS/Manifest & Fail-Closed Config | 5 | 5 | ✓ (`T3-03`, `T3-13`, `T3-17`) | ✓ (`T4-01`, `T4-02`, `T4-08`, `T4-13`) |
| 13 | `R2.4` F15 Async Queue Jobs & F16 Jump Approval | 5 | 5 | ✓ (`T3-15`, `T3-16`) | ✓ (`T4-03`) |
| 14 | `R2.5` Cross-Document Validation `V01–V10` + ISO 6346 | 5 | 5 | ✓ (`T3-15`) | ✓ (`T4-03`) |
| 15 | `R2.6` Surat Kuasa `< 30 hari` Enforcement (`BR-03`) | 5 | 5 | ✓ (`T3-14`, `T3-22`) | ✓ (`T4-01`, `T4-08`, `T4-09`) |
| 16 | `R3.1` Pre-Funding Escrow Gate (`BR-05`) | 5 | 5 | ✓ (`T3-12`, `T3-23`) | ✓ (`T4-01`, `T4-10`) |
| 17 | `R3.2` AP SoD > Rp 10 Juta (`BR-01`) & MCP Statuses | 5 | 5 | ✓ (`T3-01`, `T3-24`) | ✓ (`T4-01`, `T4-08`, `T4-14`, `T4-15`) |
| 18 | `R3.3` P19 Actual-Cost Invoicing & Settlement | 5 | 5 | ✓ (`T3-18`, `T3-24`, `T3-25`) | ✓ (`T4-01`, `T4-02`, `T4-03`, `T4-04`, `T4-10`) |
| 19 | `R3.4` P&L Query Fix (`amount` & `jenis_layanan`) | 5 | 5 | ✓ (`T3-21`) | ✓ (`T4-01`, `T4-12`) |
| 20 | `R3.5` PPN 1.1% Consistency (PMK 71/2022 `BR-07`) | 5 | 5 | ✓ (`T3-02`) | ✓ (`T4-01`, `T4-02`, `T4-08`, `T4-09`) |
| 21 | `R3.6` Double-Entry GL Synchronization | 5 | 5 | ✓ (`T3-06`, `T3-23`, `T3-25`, `T3-26`) | ✓ (`T4-01`, `T4-02`, `T4-03`, `T4-07`, `T4-08`, `T4-10`, `T4-15`) |
| 22 | `R3.7` Period Reopen & Equity Fallback Fix | 5 | 5 | ✓ (`T3-26`) | ✓ (`T4-07`) |
| 23 | `R3.8` Annual PPh 21 & Form 1721-A1 Fix (`BR-08`) | 5 | 5 | ✓ (`T3-10`, `T3-27`) | ✓ (`T4-05`) |
| 24 | `R2.7` Gate-Out Persistence & Offline Behandle (`FR-TRF-02`) | 5 | 5 | ✓ (`T3-17`, `T3-18`, `T3-19`) | ✓ (`T4-01`, `T4-02`, `T4-03`, `T4-04`) |
| 25 | `R2.8` Live Radar, `ShipmentEvent` & Demurrage Alerts | 5 | 5 | ✓ (`T3-08`, `T3-20`, `T3-29`) | ✓ (`T4-05`, `T4-06`, `T4-11`) |
| 26 | `R2.9` Division Reports, Sales Visit JS, 10 Views & Modular `document_*` | 5 | 5 | ✓ (`T3-07`, `T3-16`, `T3-21`, `T3-22`) | ✓ (`T4-02`, `T4-03`, `T4-06`, `T4-09`, `T4-11`, `T4-12`) |
| 27 | `R4.1` Non-Destructive Schema Consolidation & FKs | 5 | 5 | ✓ (`T3-28`) | ✓ (`T4-16`) |
| 28 | `R4.2` Backup, Timezone & Repo Cleanup | 5 | 5 | ✓ (`T3-29`, `T3-30`) | ✓ (`T4-07`, `T4-14`, `T4-16`) |
| 29 | `R4.3` Full 35+ PHPUnit Suite & Honest Docs | 5 | 5 | - (covered via `T1-R4.3`/`T2-R4.3` & `T4-16`) | ✓ (`T4-16`) |

## Gate Verification & Baseline Notes

### Iteration 2 Gate Summary (`sub_orch_e2e_gen7`) - **PASS**
- **Primary Reviewer (`teamwork_reviewer_2`)**: **APPROVE** - `18/18` `php -l` clean, `336/336` tests discovered via `--list-tests`, `0` static regressions, `87/90` live `R1*` passing (`0` errors, only the 3 tracked M2-coupled production items), `T3-28|T3-30` passing `2/2` (`13` assertions, `0` leftover backup files), and `T1-R4.3-04` / `T4-16` temp XML (`../../../`) bootstrap & `tests/Feature/E2E` exclusion verified (`195` non-E2E tests, `E2E_HITS=0`).
- **Adversarial Challenger (`teamwork_challenger_2`)**: **CONFIRMED** - `0` remaining test-side defects across all 18 files / 336 tests; independent first-principles PPh 21 statutory verification matched `T1-R3.8-02` (`20,152,350`), `T2-R3.8-02` (`144,480,700`), and `T4-05` (`17,560,350`); zero `500` allowances in failure status arrays; unconditional `resolveCustomsBillingPayUrl()` on `T2-R3.1-01..05`.
- **Forensic Auditor (`teamwork_auditor_2`)**: **CLEAN** - `0` integrity violations (`EMPTY_TESTS=0`, `NO_ASSERT_TESTS=0`, `SKIP_HITS=0`, `TRIVIAL_HITS=0`, `STATUS500_ARRAY_HITS=0`); strict E2E track boundary isolation (`0` unauthorized edits outside `tests/Feature/E2E/`); `.env` SHA-256 unchanged; `0` stray XML or backup artifacts.

### Tracked M2-Coupled Production Items (Preserved Unweakened for M2 & M6)
1. **`T1-R1.1-02`** (`tests/Feature/E2E/Tier1/R1SecurityApiAuthTest.php:49`) - Fails against current pre-M2 code because `app/Domain/Mcp/Tools/CustomsCheckHsCodeTool.php:58` calls `$hsCodeService->getTariff($formatted)` instead of `CeisaHsCodeService::getTariffAndLartas()`.
2. **`T2-R1.7-02`** (`tests/Feature/E2E/Tier2/R1PortalRbacStorageAuditBoundaryTest.php:321`) - Fails against current pre-M2 code because `app/Services/Shipment/DocumentExtractionService.php:1136` (`parsePackingListText()` -> `getRuleBasedPackingListResult()`) falls back to `FALLBACK_RULES` / `RULE_BASED_ENGINE` returning `success: true` on AI HTTP 500.
3. **`T2-R1.7-05`** (`tests/Feature/E2E/Tier2/R1PortalRbacStorageAuditBoundaryTest.php:392`) - Fails against current pre-M2 code because `app/Services/Shipment/DocumentExtractionService.php:1136` falls back to `getRuleBasedPackingListResult()` returning `success: true` on malformed AI HTTP 502 HTML.

### M2 `T4-03` Production Schema Note
- In `tests/Feature/E2E/Tier4/RealWorldPpjkLifecycleTest.php:979`, `T4-03` correctly uses `import_items.hs_code` (`database/migrations/2026_11_12_000002_sprint_2_f15_f16_core_engine.php:98`, `app/Models/ImportItem.php:23`).
- In production code, `app/Services/Shipment/CrossDocumentValidationService.php:209` (`ruleV05HsCodeBtki()`) currently reads `$item->hs_code_proposed ?? ''` instead of `$item->hs_code`, which must be fixed during **M2 (`R2.5`)** so V05 validates `import_items.hs_code` accurately.
