<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuses to run against any database that is not a *_testing database, so RefreshDatabase can
     * never wipe the development database (docs/TESTING_STRATEGY.md §1).
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $database = $app->make('config')->get('database.connections.'.$app->make('config')->get('database.default').'.database');

        if (! is_string($database) || ! str_ends_with($database, '_testing')) {
            throw new RuntimeException("Refusing to run tests against database [{$database}]: its name must end with _testing.");
        }

        return $app;
    }
}
