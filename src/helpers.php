<?php
declare(strict_types=1);

use AudistoMcp\Core\{Csrf, I18n, Util};

function e(mixed $s): string
{
    if (is_array($s) || is_object($s)) return '';
    return Util::e($s === null ? '' : (string)$s);
}
function t(string $key, array $vars = []): string { return I18n::t($key, $vars); }
function url(string $path = ''): string { return Util::url($path); }
function csrf_field(): string { return Csrf::field(); }
/** Audisto.com URL with affiliate id (aalid). */
function audisto_url(): string { return 'https://audisto.com/?aalid=afe6ebc1'; }
/** Audisto Monitoring product page with affiliate id. */
function audisto_monitoring_url(): string { return 'https://audisto.com/monitoring/?aalid=afe6ebc1'; }
/** Official Audisto API 2.0 help with affiliate id. */
function audisto_api_docs_url(): string { return 'https://audisto.com/help/api/2.0/?aalid=afe6ebc1'; }
/** Audisto hint catalog (all technical hints) with affiliate id. */
function audisto_hints_url(): string { return 'https://audisto.com/hints/?aalid=afe6ebc1'; }
/** Admin tip key for Audisto queue/timeout HTTP statuses, or null. */
function audisto_status_tip_key(int $status): ?string
{
    return match ($status) {
        429 => 'tip_429',
        503 => 'tip_503',
        504 => 'tip_504',
        default => null,
    };
}
/** Format UTC DB datetime for display (settings display_timezone). */
function dt(?string $utc): string { return $utc === null || $utc === '' || $utc === '–' ? (string)($utc ?? '') : Util::formatDt($utc); }
