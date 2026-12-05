<?php

use App\Http\Controllers\Api\CeisaApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/ceisa')->middleware(['throttle:webhook-api'])->group(function () {
    Route::post('/webhook', [CeisaApiController::class, 'handleWebhook'])->name('api.ceisa.webhook');

    Route::middleware(['ceisa.api:ceisa.submit|document.submit'])->group(function () {
        Route::post('/bc-20/submit', [CeisaApiController::class, 'submitBC20']);
        Route::post('/bc-30/submit', [CeisaApiController::class, 'submitBC30']);
    });

    Route::middleware(['ceisa.api:setting.manage'])->group(function () {
        Route::post('/kurs/sync', [CeisaApiController::class, 'syncKurs']);
        Route::post('/tarif-hs/sync', [CeisaApiController::class, 'syncHsCodes']);
    });

    Route::middleware(['ceisa.api:document.view|ceisa.submit'])->group(function () {
        Route::get('/dokumen/{nomorAju}/status', [CeisaApiController::class, 'getStatus']);
        Route::get('/kurs/{valuta}', [CeisaApiController::class, 'getKurs']);
        Route::get('/tarif-hs/{hsCode}', [CeisaApiController::class, 'getTarifHs']);
    });
});

// MCP (Model Context Protocol) Server & Customs AI Agent Endpoints
Route::prefix('mcp')->middleware(['throttle:mcp-api'])->group(function () {
    // Streamable HTTP Transport (MCP 2025-03-26+) & Unified Entrypoint
    Route::get('/', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'sse'])->name('api.mcp.index');
    Route::post('/', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'execute'])->name('api.mcp.rpc');
    Route::delete('/', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'closeSession'])->name('api.mcp.session.delete');
    Route::options('/', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'preflight'])->name('api.mcp.options');

    // Tokenized Remote Connector URL (ChatGPT Custom Connector / Claude / Remote Clients)
    Route::get('/connect/{mcpToken}', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'sse'])
        ->where('mcpToken', '[A-Za-z0-9_\-\.]+')
        ->name('api.mcp.connect.sse');
    Route::post('/connect/{mcpToken}', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'execute'])
        ->where('mcpToken', '[A-Za-z0-9_\-\.]+')
        ->name('api.mcp.connect.rpc');
    Route::delete('/connect/{mcpToken}', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'closeSession'])
        ->where('mcpToken', '[A-Za-z0-9_\-\.]+')
        ->name('api.mcp.connect.delete');
    Route::options('/connect/{mcpToken}', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'preflight'])
        ->where('mcpToken', '[A-Za-z0-9_\-\.]+')
        ->name('api.mcp.connect.options');

    // Legacy SSE & Execute endpoints (mendukung GET/POST/DELETE/OPTIONS agar tidak memicu 405 Method Not Allowed)
    Route::get('/sse', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'sse'])->name('api.mcp.sse');
    Route::post('/sse', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'execute']);
    Route::delete('/sse', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'closeSession']);
    Route::options('/sse', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'preflight']);

    Route::get('/tools', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'tools'])->name('api.mcp.tools');
    Route::get('/manifest', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'tools']);

    Route::post('/execute', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'execute'])->name('api.mcp.execute');
    Route::get('/execute', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'sse']);
    Route::delete('/execute', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'closeSession']);
    Route::options('/execute', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'preflight']);

    Route::post('/parse-packing-list', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'parsePackingList'])->name('api.mcp.parse-packing-list');
    Route::post('/check-hs', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'checkHs'])->name('api.mcp.check-hs');
    Route::post('/shipments/{id}/detect-hs', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'detectShipmentCustoms'])->name('api.mcp.shipments.detect-hs');
    Route::post('/shipments/{id}/generate-declaration', [\App\Http\Controllers\Api\McpCustomsAgentController::class, 'generateDeclaration'])->name('api.mcp.shipments.generate-declaration');
});

// WhatsApp Meta Cloud API Official Inbound Webhook (FSD 3.7)
Route::prefix('webhook/whatsapp')->middleware(['throttle:webhook-api'])->group(function () {
    Route::get('/', [\App\Http\Controllers\WhatsAppController::class, 'verifyWebhook'])->name('api.whatsapp.webhook.verify');
    Route::post('/', [\App\Http\Controllers\WhatsAppController::class, 'handleWebhook'])->name('api.whatsapp.webhook.handle');
});

// =========================================================================
// GENIE MOBILE APP REST API v1 (Bearer Token Auth + Full RBAC)
// =========================================================================
Route::prefix('v1/mobile')->name('api.mobile.')->group(function () {
    Route::post('/auth/login', [\App\Http\Controllers\Api\Mobile\MobileAuthController::class, 'login'])
        ->middleware(['throttle:mobile-login'])
        ->name('auth.login');
    Route::post('/auth/verify-otp', [\App\Http\Controllers\Api\Mobile\MobileAuthController::class, 'verifyOtp'])
        ->middleware(['throttle:mobile-login'])
        ->name('auth.verify-otp');

    Route::middleware(['mobile.api', 'throttle:mobile-api'])->group(function () {
        Route::post('/auth/logout', [\App\Http\Controllers\Api\Mobile\MobileAuthController::class, 'logout'])->name('auth.logout');
        Route::get('/me', [\App\Http\Controllers\Api\Mobile\MobileAuthController::class, 'me'])->name('me');
        Route::get('/dashboard', [\App\Http\Controllers\Api\Mobile\MobileAuthController::class, 'dashboard'])->name('dashboard');
        Route::get('/settings', [\App\Http\Controllers\Api\Mobile\MobileAuthController::class, 'settings'])->name('settings');

        // Core Bisnis & Kepabeanan
        Route::middleware(['mobile.api:document.view'])->group(function () {
            Route::get('/shipments', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'shipments'])->name('shipments.index');
            Route::get('/shipments/system-sources', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'systemSources'])->name('shipments.system-sources');
            Route::get('/shipments/{id}', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'shipmentDetail'])->name('shipments.show');
            Route::get('/bc-20', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'bc20List'])->name('bc20.index');
            Route::get('/bc-20/{id}', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'bc20Detail'])->name('bc20.show');
            Route::get('/bc-30', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'bc30List'])->name('bc30.index');
            Route::get('/bc-30/{id}', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'bc30Detail'])->name('bc30.show');
        });
        Route::middleware(['mobile.api:ceisa.submit|document.edit|document.edit_after_ceisa'])->group(function () {
            Route::post('/bc-20/{id}/sync-status', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'bc20SyncStatus'])->name('bc20.sync-status');
            Route::post('/bc-30/{id}/sync-status', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'bc30SyncStatus'])->name('bc30.sync-status');
        });
        Route::middleware(['mobile.api:document.create'])->group(function () {
            Route::post('/shipments/pull-from-source', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'pullFromSource'])->name('shipments.pull');
            Route::post('/shipments/{id}/advance-stage', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'advanceStage'])->name('shipments.advance');
            Route::post('/shipments/{id}/upload-document', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'uploadShipmentDocument'])->name('shipments.upload-document');
        });

        // DO & Traffic Lapangan
        Route::middleware(['mobile.api:do.view|document.view'])->group(function () {
            Route::get('/do', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'doShipments'])->name('do.index');
            Route::post('/do/{id}/release', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'releaseDo'])->middleware('mobile.api:do.manage|document.create')->name('do.release');
        });
        Route::middleware(['mobile.api:traffic.view|document.view'])->group(function () {
            Route::get('/traffic', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'trafficShipments'])->name('traffic.index');
            Route::post('/traffic/{id}/gate-out', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'trafficGateOut'])->middleware('mobile.api:traffic.process|traffic.gateout|traffic.manage')->name('traffic.gate-out');
        });

        // Salesman Tracking & CRM Lapangan
        Route::middleware(['mobile.api:crm.view'])->group(function () {
            Route::get('/sales/live', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'liveSalesmen'])->name('sales.live');
            Route::get('/sales/route', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'dailyRoute'])->name('sales.route');
            Route::get('/sales/targets', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'targets'])->name('sales.targets');
            Route::get('/sales/activity-report', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'activityReport'])->name('sales.activity-report');
            Route::get('/sales/visits', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'visits'])->name('sales.visits');
            Route::get('/crm/clients', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'clients'])->name('crm.clients');
            Route::get('/crm/quotations', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'quotations'])->name('crm.quotations');
            Route::get('/inbox', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'inbox'])->name('inbox');
        });
        Route::middleware(['mobile.api:crm.manage'])->group(function () {
            Route::post('/crm/clients', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'storeClient'])->name('crm.clients.store');
        });
        Route::middleware(['mobile.api:crm.deal'])->group(function () {
            Route::post('/sales/ping', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'pingLocation'])->name('sales.ping');
            Route::post('/sales/visits/check-in', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'visitCheckIn'])->name('sales.visits.check-in');
            Route::post('/sales/visits/{id}/check-out', [\App\Http\Controllers\Api\Mobile\MobileFieldAndCrmController::class, 'visitCheckOut'])->name('sales.visits.check-out');
        });

        // HRM & Absensi Lapangan (ESS)
        Route::get('/hrm/attendance', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'attendanceStatus'])->name('hrm.attendance');
        Route::post('/hrm/clock', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'clock'])->name('hrm.clock');
        Route::get('/hrm/leaves', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'leaves'])->name('hrm.leaves');
        Route::post('/hrm/leaves', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'storeLeave'])->name('hrm.leaves.store');
        Route::get('/hrm/payslips', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'payslips'])->name('hrm.payslips');

        // Finance & Accounting
        Route::middleware(['mobile.api:finance.view'])->group(function () {
            Route::get('/finance/summary', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'financeSummary'])->name('finance.summary');
            Route::get('/finance/invoices', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'invoices'])->name('finance.invoices');
            Route::get('/finance/bills', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'bills'])->name('finance.bills');
        });
        Route::middleware(['mobile.api:finance.ap_approve|finance.manage'])->group(function () {
            Route::post('/finance/bills/{id}/approve', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'approveBill'])->name('finance.bills.approve');
        });
        Route::middleware(['mobile.api:accounting.view'])->group(function () {
            Route::get('/accounting/trial-balance', [\App\Http\Controllers\Api\Mobile\MobileHrmAndFinanceController::class, 'trialBalance'])->name('accounting.trial-balance');
        });

        // Assets, Projects, To-Do & Calendar
        Route::get('/assets', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'assets'])->middleware('mobile.api:hrm.view')->name('assets.index');
        Route::post('/assets/{asset}/assign', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'assignAsset'])->middleware('mobile.api:hrm.manage')->name('assets.assign');
        Route::post('/assets/{asset}/return', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'returnAsset'])->middleware('mobile.api:hrm.manage')->name('assets.return');

        Route::get('/projects', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'projects'])->name('projects.index');
        Route::post('/projects', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'storeProject'])->middleware('mobile.api:document.create|hrm.manage|crm.manage|setting.manage')->name('projects.store');

        Route::get('/todos', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'todos'])->name('todos.index');
        Route::post('/todos', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'storeTodo'])->name('todos.store');
        Route::post('/todos/{id}/status', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'updateTodoStatus'])->name('todos.status');

        Route::get('/calendar', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'calendarEvents'])->name('calendar.index');
        Route::post('/calendar', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'storeCalendarEvent'])->name('calendar.store');
        Route::post('/calendar/google/sync', [\App\Http\Controllers\Api\Mobile\MobileOperationsController::class, 'syncGoogleCalendar'])->name('calendar.google.sync');

        // Master Data Dinamis & Unified Approval Center (Paritas Web <-> Mobile API v1)
        Route::get('/master/{type}', [\App\Http\Controllers\Api\Mobile\MobileMasterAndApprovalController::class, 'listMaster'])->name('master.index');
        Route::post('/master/{type}', [\App\Http\Controllers\Api\Mobile\MobileMasterAndApprovalController::class, 'storeMaster'])->name('master.store');
        Route::put('/master/{type}/{id}', [\App\Http\Controllers\Api\Mobile\MobileMasterAndApprovalController::class, 'updateMaster'])->name('master.update');
        Route::delete('/master/{type}/{id}', [\App\Http\Controllers\Api\Mobile\MobileMasterAndApprovalController::class, 'destroyMaster'])->name('master.destroy');

        Route::get('/approvals', [\App\Http\Controllers\Api\Mobile\MobileMasterAndApprovalController::class, 'pendingApprovals'])
            ->middleware('mobile.api:approval.view|dashboard.view')
            ->name('approvals.index');
        Route::post('/approvals/decide', [\App\Http\Controllers\Api\Mobile\MobileMasterAndApprovalController::class, 'decideApproval'])
            ->middleware('mobile.api:approval.manage|finance.ap_approve|finance.manage|document.approve|hrm.manage|crm.deal|setting.manage')
            ->name('approvals.decide');
    });
});
