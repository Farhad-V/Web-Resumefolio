<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use stdClass;

final class ApplicationReminder
{
    public static function pending(Builder $query): Builder
    {
        return $query->whereNull('a.archived_at')->whereNotNull('a.follow_up_date')
            ->whereNull('a.follow_up_completed_at')->whereNotIn('a.status', ['rejected', 'withdrawn'])
            ->whereNull('a.offer_outcome');
    }

    public static function state(stdClass $application, CarbonImmutable $now): ?string
    {
        if ($application->follow_up_date === null) {
            return null;
        }
        if ($application->follow_up_completed_at !== null) {
            return 'completed';
        }
        if ($application->archived_at !== null || in_array($application->status, ['rejected', 'withdrawn'], true) || $application->offer_outcome !== null) {
            return null;
        }
        $today = $now->setTimezone($application->follow_up_timezone)->toDateString();

        return match (true) {
            $application->follow_up_date < $today => 'overdue',
            $application->follow_up_date === $today => 'today',
            default => 'upcoming',
        };
    }
}
