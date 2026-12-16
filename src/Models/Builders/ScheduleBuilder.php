<?php

namespace ZapRRule\Models\Builders;

use Carbon\Carbon;
use Zap\Models\Builders\ScheduleBuilder as BaseScheduleBuilder;

/**
 * Extends the core Eloquent query builder to include `rrule` schedules
 * in the forDate() scope.
 *
 * The core recurrence logic is NOT duplicated here: we delegate to the
 * parent scope and only OR-in the RRULE branch, so upstream fixes to
 * forDate() are picked up automatically.
 *
 * The occurrence check itself is deferred to
 * RRuleFrequencyConfig::shouldCreateRecurringInstance() at the PHP level,
 * exactly like the core does for `monthly_ordinal_weekday`.
 */
class ScheduleBuilder extends BaseScheduleBuilder
{
    public function forDate(string $date): static
    {
        $checkDate = Carbon::parse($date);

        // Wrapped in a single nested group so that any `where` clauses
        // chained before forDate() keep their precedence.
        return $this->where(function ($query) use ($date, $checkDate) {
            $query
                // Core frequencies — handled entirely by laravel-zap
                ->where(fn ($core) => $core->coreForDate($date))

                // RRULE — every in-range schedule is a candidate
                ->orWhere(function ($rrule) use ($checkDate) {
                    $rrule->where('is_recurring', true)
                        ->where('frequency', 'rrule')
                        ->where('start_date', '<=', $checkDate)
                        ->where(function ($end) use ($checkDate) {
                            $end->whereNull('end_date')
                                ->orWhere('end_date', '>=', $checkDate);
                        });
                });
        });
    }

    /**
     * Applies the untouched laravel-zap forDate() scope.
     *
     * The closure passed to where() receives an instance of this builder,
     * so calling forDate() there would recurse into our override.
     */
    protected function coreForDate(string $date): static
    {
        return parent::forDate($date);
    }
}
