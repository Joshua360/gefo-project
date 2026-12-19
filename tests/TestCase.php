<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Feature tests wipe the database they run against. Stop before that happens
     * if the settings point anywhere but a *_test database, for example after
     * `php artisan config:cache` in development.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $config = $app->make('config');
        $database = (string) $config->get('database.connections.'.$config->get('database.default').'.database');

        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Tests refused to run against the \"{$database}\" database. Run `php artisan config:clear` and check phpunit.xml.");
        }

        return $app;
    }
}
