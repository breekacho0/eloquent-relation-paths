<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests;

use Breekacho0\RelationPaths\RelationPathsServiceProvider;
use Illuminate\Foundation\Application;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [RelationPathsServiceProvider::class];
    }
}
