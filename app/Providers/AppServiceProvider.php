<?php

namespace App\Providers;

use App\Services\Accounting\AccountingService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\DatabaseRefreshed;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Enterprise API Rate Limiters
        RateLimiter::for('mobile-login', function (Request $request) {
            $key = strtolower((string) $request->input('email')) . '|' . $request->ip();
            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('mobile-api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('mcp-api', function (Request $request) {
            $rawToken = $request->header('X-MCP-Token') ?: $request->bearerToken() ?: $request->route('mcpToken');
            $key = $rawToken ? hash('sha256', (string) $rawToken) : $request->ip();
            return Limit::perMinute(90)->by($key);
        });

        RateLimiter::for('webhook-api', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        // Shared layout badge counts via View Composer (avoids direct DB queries inside Blade layouts)
        View::composer(['layouts.sidebar', 'layouts.topbar'], static function ($view): void {
            static $sharedCache = [];
            $userId = auth()->id();
            $cacheKey = (string) ($userId ?? 'guest');

            if (!isset($sharedCache[$cacheKey])) {
                $myOpenTodosCount = $userId && Schema::hasTable('todos')
                    ? \App\Models\Todo::where('assigned_to_user_id', $userId)
                        ->whereIn('status', ['TODO', 'IN_PROGRESS'])
                        ->count()
                    : 0;

                $authUser = auth()->user();
                $canViewApprovalSidebar = $authUser && ($authUser->isSuperAdmin() || $authUser->hasAnyPermission([
                    'approval.view', 'approval.manage', 'finance.ap_approve', 'finance.manage',
                    'document.approve', 'hrm.manage', 'crm.deal', 'setting.manage',
                ]));
                $pendingApprovalsSidebarCount = ($canViewApprovalSidebar && Schema::hasTable('approvals'))
                    ? \App\Models\Approval::where('status', 'PENDING')->count()
                    : 0;

                $hasNotifTable = Schema::hasTable('erp_notifications');
                $erpNotifications = ($userId && $hasNotifTable)
                    ? \App\Models\ErpNotification::where('user_id', $userId)->latest()->limit(6)->get()
                    : collect();
                $unreadNotifCount = ($userId && $hasNotifTable)
                    ? \App\Models\ErpNotification::where('user_id', $userId)->whereNull('read_at')->count()
                    : 0;

                $sharedCache[$cacheKey] = [
                    'myOpenTodosCount' => $myOpenTodosCount,
                    'pendingApprovalsSidebarCount' => $pendingApprovalsSidebarCount,
                    'erpNotifications' => $erpNotifications,
                    'unreadNotifCount' => $unreadNotifCount,
                ];
            }

            $view->with($sharedCache[$cacheKey]);
        });

        // Super Admin Bypass and Dynamic Permission Check for Gates
        Gate::before(function ($user, $ability) {
            if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
                return true;
            }
            if (method_exists($user, 'hasPermission') && $user->hasPermission($ability)) {
                return true;
            }
        });

        // Blade directive: @role('R-ADM') or @role(['R-ADM', 'R-OWN'])
        Blade::if('role', function ($roles) {
            return auth()->check() && auth()->user()->hasRole($roles);
        });

        // Blade directive: @permission('document.create')
        Blade::if('permission', function ($permission) {
            return auth()->check() && auth()->user()->hasPermission($permission);
        });

        // Load Dynamic System Settings from Database into Laravel Config
        if (! ($this->app->runningUnitTests() && config('database.default') === 'sqlite' && config('database.connections.sqlite.database') === ':memory:')) {
            \App\Models\SystemSetting::loadIntoConfig();
        }

        // Accounting Lock Period Observers (Enforcing ISO 31000 Financial Integrity)
        \App\Models\JournalEntry::observe(\App\Observers\JournalEntryObserver::class);
        \App\Models\JournalLine::observe(\App\Observers\JournalLineObserver::class);

        // Invalidate COA lookup cache on transaction rollback or database/migration refresh
        Event::listen([
            TransactionRolledBack::class,
            DatabaseRefreshed::class,
            MigrationsEnded::class,
        ], static fn () => AccountingService::flushCoaCache());

        // Invalidate COA lookup cache on raw DB::table / Eloquent mass writes to chart_of_accounts
        DB::listen(static function (QueryExecuted $query): void {
            if (stripos($query->sql, 'chart_of_accounts') === false) {
                return;
            }

            $sql = ltrim($query->sql);
            if ($sql === '') {
                return;
            }

            $firstToken = strtolower((string) strtok($sql, " \t\r\n("));
            if (! in_array($firstToken, ['insert', 'update', 'delete', 'truncate', 'replace'], true)) {
                return;
            }

            if (preg_match('/(?:^|[^a-z0-9_])chart_of_accounts(?:[^a-z0-9_]|$)/i', $sql) === 1) {
                AccountingService::flushCoaCache();
            }
        });
    }
}
