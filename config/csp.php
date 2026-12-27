<?php

/**
 * Content Security Policy. Report-only for now: browsers log what the policy WOULD block to
 * /csp-report (storage/logs/csp-*.log) but block nothing. Read the log with `php artisan csp:summary`,
 * fix the sources it names, then switch CSP_ENFORCE=true. See security audit A06-005 / A08-001.
 */
return [
    'enabled' => env('CSP_ENABLED', true),

    // false = Content-Security-Policy-Report-Only (log only); true = enforce.
    'enforce' => env('CSP_ENFORCE', false),

    'report_uri' => '/csp-report',

    // Directive => sources. Inline styles stay allowed (style attributes are everywhere and are not the risk
    // scripts are). Inline scripts and eval are deliberately NOT allowed, so every one shows up in the report.
    'directives' => [
        'default-src'     => ["'self'"],
        'script-src'      => ["'self'", 'https://challenges.cloudflare.com'],
        'style-src'       => ["'self'", "'unsafe-inline'"],
        'img-src'         => ["'self'", 'data:', 'blob:', 'https:'],
        'font-src'        => ["'self'", 'data:'],
        'connect-src'     => ["'self'", 'https://challenges.cloudflare.com'],
        'frame-src'       => ["'self'", 'https://challenges.cloudflare.com'],
        'object-src'      => ["'none'"],
        'base-uri'        => ["'self'"],
        // Paystack checkout is reached by redirect after a form post, which form-action also governs.
        'form-action'     => ["'self'", 'https://checkout.paystack.com'],
        'frame-ancestors' => ["'self'"],
    ],
];
