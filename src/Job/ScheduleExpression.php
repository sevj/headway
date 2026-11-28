<?php

declare(strict_types=1);

namespace Headway\Job;

use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Trigger\MessageProviderInterface;

/**
 * A schedule written as a cron expression ("0 3 * * *", "@daily") or an interval ("5 minutes", "PT5M", 300).
 *
 * @internal
 */
final class ScheduleExpression
{
    /**
     * Intervals count from a fixed time, so "every 2 minutes" runs at :00, :02… whenever the scheduler
     * worker builds the schedule, instead of drifting with each restart or change.
     */
    public const string ANCHOR = '2000-01-01T00:00:00+00:00';

    public static function isCron(string $expression): bool
    {
        return str_starts_with($expression, '@') || \count(preg_split('/\s+/', trim($expression)) ?: []) >= 5;
    }

    public static function recurring(string $expression, MessageProviderInterface $provider, ?string $timezone = null): RecurringMessage
    {
        if (self::isCron($expression)) {
            return RecurringMessage::cron($expression, $provider, $timezone);
        }

        return RecurringMessage::every(ctype_digit($expression) ? (int) $expression : $expression, $provider, new \DateTimeImmutable(self::ANCHOR));
    }
}
