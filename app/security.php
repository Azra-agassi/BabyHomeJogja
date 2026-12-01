<?php
declare(strict_types=1);

const BABYHOME_PRODUCTION_HOST = 'babyhomedata.rf.gd';
const BABYHOME_HSTS_MAX_AGE = 300; // Use null during a new rollout until production HTTPS is verified.
const BABYHOME_APACHE_HEADERS = false; // Enable only with the corresponding .htaccess block.
const BABYHOME_TRUST_REMOTE_ADDR = false; // Enable only when hosting supplies the visitor IP here.

function security_production_request(): bool
{
    return strtolower($_SERVER['HTTP_HOST'] ?? '') === BABYHOME_PRODUCTION_HOST;
}

function security_https(): bool
{
    $https = strtolower($_SERVER['HTTPS'] ?? '');
    return in_array($https, ['on', '1'], true) || (security_production_request() && (
        strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || ($_SERVER['HTTP_CF_VISITOR'] ?? '') === '{"scheme":"https"}'
    ));
}

function security_session_options(): array
{
    return [
        'cookie_secure' => security_production_request() || security_https(),
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
        'use_only_cookies' => true,
    ];
}

function security_headers(): void
{
    if (BABYHOME_APACHE_HEADERS) {
        return;
    }
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
    if (security_production_request() && security_https() && BABYHOME_HSTS_MAX_AGE !== null) {
        header('Strict-Transport-Security: max-age=' . BABYHOME_HSTS_MAX_AGE);
    }
}
