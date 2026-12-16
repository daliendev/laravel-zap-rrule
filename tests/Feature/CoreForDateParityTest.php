<?php

/**
 * The plugin overrides forDate() to add RRULE schedules. These tests make sure
 * the override does not alter the behaviour of core laravel-zap frequencies,
 * by replaying upstream regression scenarios with the plugin registered.
 *
 * @see https://github.com/ludoguenet/laravel-zap/issues/75
 * @see https://github.com/ludoguenet/laravel-zap/issues/76
 */

use Zap\Facades\Zap;
use ZapRRule\Models\Schedule;

describe('forDate() keeps core laravel-zap behaviour', function () {

    it('respects biweekly week parity (upstream #76)', function () {
        $user = createUser();

        Zap::for($user)
            ->availability()
            ->biweekly(['sunday'])
            ->from('2026-06-23')
            ->to('2026-08-31')
            ->addPeriod('09:00', '17:00')
            ->save();

        foreach (['2026-06-28', '2026-07-12', '2026-07-26', '2026-08-09', '2026-08-23'] as $date) {
            expect(Schedule::forDate($date)->count())->toBe(1, "Expected biweekly Sunday on {$date}");
        }

        foreach (['2026-07-05', '2026-07-19', '2026-08-02', '2026-08-16', '2026-08-30'] as $date) {
            expect(Schedule::forDate($date)->count())->toBe(0, "Expected no biweekly Sunday on off-week {$date}");
        }
    });

    it('matches annual schedules only on their month (upstream #75)', function () {
        $user = createUser();

        Zap::for($user)
            ->blocked()
            ->annually(['days_of_month' => [8], 'start_month' => 5])
            ->from('2025-05-08')
            ->to('2027-05-08')
            ->addPeriod('00:00', '23:59')
            ->save();

        expect(Schedule::forDate('2025-05-08')->count())->toBe(1);
        expect(Schedule::forDate('2026-05-08')->count())->toBe(1);

        foreach (['2025-06-08', '2025-09-08', '2025-12-08', '2026-01-08', '2026-04-08'] as $date) {
            expect(Schedule::forDate($date)->count())->toBe(0, "Annual May-8 schedule should not appear on {$date}");
        }
    });

    it('matches quarterly schedules only on quarter months (upstream #75)', function () {
        $user = createUser();

        Zap::for($user)
            ->blocked()
            ->quarterly(['days_of_month' => [15], 'start_month' => 1])
            ->from('2025-01-15')
            ->to('2025-12-31')
            ->addPeriod('09:00', '10:00')
            ->save();

        foreach (['2025-01-15', '2025-04-15', '2025-07-15', '2025-10-15'] as $date) {
            expect(Schedule::forDate($date)->count())->toBe(1, "Expected quarterly schedule on {$date}");
        }

        foreach (['2025-02-15', '2025-03-15', '2025-05-15', '2025-11-15'] as $date) {
            expect(Schedule::forDate($date)->count())->toBe(0, "Expected no quarterly schedule on {$date}");
        }
    });

    it('returns both core and rrule schedules for the same date', function () {
        $user = createUser();

        Zap::for($user)
            ->named('Weekly core')
            ->availability()
            ->weekly(['monday'])
            ->from('2025-01-01')->to('2025-12-31')
            ->addPeriod('09:00', '10:00')
            ->save();

        Zap::for($user)
            ->named('RRule')
            ->from('2025-01-01')->to('2025-12-31')
            ->addPeriod('14:00', '15:00')
            ->rrule('FREQ=WEEKLY;BYDAY=MO')
            ->save();

        expect(Schedule::forDate('2025-01-06')->count())->toBe(2);
    });

    it('keeps constraints chained before forDate()', function () {
        $alice = createUser(['email' => 'alice@example.com']);
        $bob = createUser(['email' => 'bob@example.com']);

        foreach ([$alice, $bob] as $user) {
            Zap::for($user)
                ->availability()
                ->daily()
                ->from('2025-01-01')->to('2025-12-31')
                ->addPeriod('09:00', '10:00')
                ->save();

            Zap::for($user)
                ->from('2025-01-01')->to('2025-12-31')
                ->addPeriod('14:00', '15:00')
                ->rrule('FREQ=DAILY')
                ->save();
        }

        $count = Schedule::query()
            ->where('schedulable_id', $alice->getKey())
            ->forDate('2025-03-10')
            ->count();

        expect($count)->toBe(2);
    });

    it('casts a null frequency_config on an rrule schedule to null without deprecation', function () {
        $user = createUser();

        $schedule = Zap::for($user)
            ->from('2025-01-01')->to('2025-12-31')
            ->addPeriod('09:00', '10:00')
            ->rrule('FREQ=DAILY')
            ->save();

        Schedule::query()->whereKey($schedule->getKey())->update(['frequency_config' => null]);

        // Before the null guard, json_decode(null) returned null too, but
        // emitted an E_DEPRECATED notice: assert on the notice, not only on the value.
        $deprecations = [];
        set_error_handler(function (int $no, string $msg) use (&$deprecations) {
            $deprecations[] = $msg;

            return true;
        }, E_DEPRECATED);

        try {
            $config = Schedule::find($schedule->getKey())->frequency_config;
        } finally {
            restore_error_handler();
        }

        expect($config)->toBeNull()
            ->and($deprecations)->toBe([]);
    });

});
