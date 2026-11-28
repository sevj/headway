<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Symfony\Component\Scheduler\Trigger\TriggerInterface;

/**
 * Says a schedule in words: "every day at 06:00", "every 5 minutes". The expression stays shown below it.
 *
 * @internal
 */
final class ScheduleWords
{
    private const array DAYS = ['0' => 'sunday', '1' => 'monday', '2' => 'tuesday', '3' => 'wednesday', '4' => 'thursday', '5' => 'friday', '6' => 'saturday', '7' => 'sunday'];

    /**
     * @return array{key: string, params: array<string, string|int>, expression: string} the expression is empty when the words say it all
     */
    public static function of(TriggerInterface $trigger): array
    {
        $expression = (string) $trigger;
        if (null !== $words = self::cron($expression)) {
            return $words + ['expression' => $expression];
        }

        return (self::every($expression) ?? ['key' => 'schedule.expression', 'params' => ['%expression%' => $expression]]) + ['expression' => ''];
    }

    /**
     * @return array{key: string, params: array<string, string|int>}|null
     */
    private static function cron(string $expression): ?array
    {
        $fields = preg_split('/\s+/', trim($expression)) ?: [];
        if (5 !== \count($fields)) {
            return null;
        }
        [$minute, $hour, $day, $month, $weekday] = $fields;
        if ('*' !== $day || '*' !== $month) {
            return null;
        }

        if ('*' === $minute && '*' === $hour && '*' === $weekday) {
            return ['key' => 'schedule.every_minute', 'params' => []];
        }
        if (1 === preg_match('/^\*\/(\d+)$/', $minute, $m) && '*' === $weekday) {
            if ('*' === $hour) {
                return ['key' => 'schedule.every_n_minutes', 'params' => ['%count%' => (int) $m[1]]];
            }
            if (1 === preg_match('/^(\d+)-(\d+)$/', $hour, $h)) {
                return ['key' => 'schedule.every_n_minutes_between', 'params' => ['%count%' => (int) $m[1], '%from%' => \sprintf('%02d:00', $h[1]), '%to%' => \sprintf('%02d:00', (int) $h[2] + 1)]];
            }
        }
        if (!ctype_digit($minute)) {
            return null;
        }
        if ('*' === $hour && '*' === $weekday) {
            return ['key' => 'schedule.every_hour_at', 'params' => ['%minute%' => \sprintf(':%02d', $minute)]];
        }
        if (!ctype_digit($hour)) {
            return null;
        }
        $time = \sprintf('%02d:%02d', $hour, $minute);
        if ('*' === $weekday) {
            return ['key' => 'schedule.every_day_at', 'params' => ['%time%' => $time]];
        }
        if (isset(self::DAYS[$weekday])) {
            return ['key' => 'schedule.every_weekday_at.'.self::DAYS[$weekday], 'params' => ['%time%' => $time]];
        }
        if ('1-5' === $weekday) {
            return ['key' => 'schedule.every_working_day_at', 'params' => ['%time%' => $time]];
        }

        return null;
    }

    /**
     * @return array{key: string, params: array<string, string|int>}|null
     */
    private static function every(string $expression): ?array
    {
        if (1 !== preg_match('/^every (\d+) (second|minute|hour|day|week)s?$/', $expression, $m)) {
            return null;
        }
        $seconds = (int) $m[1] * ['second' => 1, 'minute' => 60, 'hour' => 3600, 'day' => 86400, 'week' => 604800][$m[2]];

        return match (true) {
            0 === $seconds % 86400 => ['key' => 'schedule.every_n_days', 'params' => ['%count%' => intdiv($seconds, 86400)]],
            0 === $seconds % 3600 => ['key' => 'schedule.every_n_hours', 'params' => ['%count%' => intdiv($seconds, 3600)]],
            0 === $seconds % 60 => ['key' => 'schedule.every_n_minutes', 'params' => ['%count%' => intdiv($seconds, 60)]],
            default => ['key' => 'schedule.every_n_seconds', 'params' => ['%count%' => $seconds]],
        };
    }
}
