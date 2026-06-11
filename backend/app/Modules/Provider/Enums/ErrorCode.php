<?php

declare(strict_types=1);

namespace App\Modules\Provider\Enums;

/**
 * Normalized provider error taxonomy. See docs/specs/02_Provider_Interface.md §4.
 */
enum ErrorCode: string
{
    case Auth = 'auth';                   // bad/expired key — not retryable, mark key invalid
    case RateLimit = 'rate_limit';        // 429 — retryable, failover after N
    case Timeout = 'timeout';             // network/timeout — retryable, failover
    case Server = 'server';               // provider 5xx — retryable, failover
    case BadRequest = 'bad_request';      // malformed/unsupported — not retryable
    case ContextLength = 'context_length'; // prompt too long — not retryable
    case ContentFilter = 'content_filter'; // provider refused — not retryable
    case Unsupported = 'unsupported';     // method not in capabilities — not retryable

    public function isRetryable(): bool
    {
        return match ($this) {
            self::RateLimit, self::Timeout, self::Server => true,
            default => false,
        };
    }
}
