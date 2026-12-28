<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $database = (string) config('database.connections.'.config('database.default').'.database');
        if ($database === 'radar') {
            throw new \RuntimeException('Refusing to run tests against the live radar database.');
        }

        $this->withoutVite();
    }
}
