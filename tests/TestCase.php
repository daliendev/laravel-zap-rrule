<?php

namespace ZapRRule\Tests;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;
use Zap\Models\SchedulePeriod;
use Zap\ZapServiceProvider;
use ZapRRule\Models\Schedule;
use ZapRRule\ZapRRuleServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Relation::enforceMorphMap(
            map: ['users' => ZapRRuleTestUser::class],
            merge: true,
        );
    }

    protected function getPackageProviders($app): array
    {
        return [
            ZapServiceProvider::class,
            ZapRRuleServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', $this->databaseConnectionConfig());

        $app['config']->set('zap', [
            'conflict_detection' => [
                'enabled' => true,
                'buffer_minutes' => 0,
            ],
            'validation' => [
                'require_future_dates' => false,
                'max_date_range' => 3650,
                'min_period_duration' => 1,
                'max_period_duration' => 1440,
                'max_periods_per_schedule' => 100,
                'allow_overlapping_periods' => true,
            ],
            'default_rules' => [
                'no_overlap' => [
                    'enabled' => true,
                    'applies_to' => ['appointment', 'blocked'],
                ],
                'working_hours' => ['enabled' => false, 'start' => '09:00', 'end' => '17:00'],
                'max_duration' => ['enabled' => false, 'minutes' => 480],
                'no_weekends' => ['enabled' => false, 'saturday' => true, 'sunday' => true],
            ],
            'cache' => ['enabled' => false],
            // ZapRRuleServiceProvider will override this, but we set it here for clarity
            'models' => [
                'schedule' => Schedule::class,
                'schedule_period' => SchedulePeriod::class,
            ],
        ]);
    }

    /**
     * SQLite in memory by default. Set DB_DRIVER=mysql|pgsql (plus DB_HOST,
     * DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD) to run the suite
     * against a real database server.
     */
    protected function databaseConnectionConfig(): array
    {
        $driver = env('DB_DRIVER', 'sqlite');

        if ($driver === 'sqlite') {
            return [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ];
        }

        return [
            'driver' => $driver,
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', $driver === 'pgsql' ? '5432' : '3306'),
            'database' => env('DB_DATABASE', 'laravel_test'),
            'username' => env('DB_USERNAME', $driver === 'pgsql' ? 'postgres' : 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
            'prefix' => '',
        ];
    }

    protected function defineDatabaseMigrations(): void
    {
        // Two separate calls: an array of paths breaks when migrations already ran
        // on a persistent database.
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadMigrationsFrom(__DIR__.'/../vendor/laraveljutsu/zap/database/migrations');
    }
}
