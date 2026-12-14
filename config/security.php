<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy (CSP) Enforcement
    |--------------------------------------------------------------------------
    | Defaults to Report-Only so staging telemetry can audit violations before
    | promoting to strict blocking mode in production via SECURITY_CSP_ENFORCE.
    */
    'csp_enforce' => (bool) env('SECURITY_CSP_ENFORCE', false),

    'csp_report_uri' => env('SECURITY_CSP_REPORT_URI'),

    /*
    |--------------------------------------------------------------------------
    | MCP & Operational Governance Thresholds
    |--------------------------------------------------------------------------
    */
    'mcp_rotation_days' => (int) env('SECURITY_MCP_ROTATION_DAYS', 90),

    'mcp_allow_query_token' => (bool) env('MCP_ALLOW_QUERY_TOKEN', false),

    'ssrf_allow_private_endpoints' => (bool) env('SECURITY_ALLOW_PRIVATE_ENDPOINTS', false),

    'failed_jobs_alert_threshold' => (int) env('OPS_FAILED_JOBS_ALERT_THRESHOLD', 5),

    'disk_free_min_mb' => (int) env('OPS_DISK_FREE_MIN_MB', 512),

];
