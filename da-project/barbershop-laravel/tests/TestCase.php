<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app['db']->connection()->getConfig('driver');
        $database = $app['db']->connection()->getDatabaseName();
        $safe = $connection === 'sqlite' && $database === ':memory:';
        $safe = $safe || ($connection === 'mysql' && $database === 'barbershop_testing');
        if (! $app->environment('testing') || ! $safe) {
            throw new RuntimeException('Pengujian hanya boleh memakai APP_ENV=testing dan SQLite :memory: atau MySQL barbershop_testing. RefreshDatabase tidak dijalankan.');
        }
        return $app;
    }
}
