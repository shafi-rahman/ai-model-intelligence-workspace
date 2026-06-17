<?php

declare(strict_types=1);

namespace App\Support;

use Sentry\Event;
use Sentry\EventHint;

/**
 * Sentry before_send PII scrubber. Referenced from config/sentry.php as a
 * [class, method] callable (NOT a closure) so the config stays serializable for
 * `config:cache` — a closure there crashes the production boot.
 *
 * This is a BYOK app: request bodies/query/cookies can carry user prompts, model
 * responses, and provider API keys. Strip them before any event leaves the process.
 */
final class SentryScrubber
{
    public static function beforeSend(Event $event, ?EventHint $hint = null): ?Event
    {
        $request = $event->getRequest();
        if (! empty($request)) {
            unset($request['data'], $request['cookies'], $request['query_string']);

            if (isset($request['headers']) && is_array($request['headers'])) {
                unset($request['headers']['authorization'], $request['headers']['Authorization'], $request['headers']['cookie']);
            }

            $event->setRequest($request);
        }

        return $event;
    }
}
