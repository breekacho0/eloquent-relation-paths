<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests;

use Breekacho0\RelationPaths\RelationPathsServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Testing\PendingCommand;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** @var Application */
    protected $app;

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [RelationPathsServiceProvider::class];
    }

    /**
     * Narrows the `PendingCommand|int` union returned by `artisan()` when a command name is given.
     */
    protected function command(string $command): PendingCommand
    {
        $pending = $this->artisan($command);
        assert($pending instanceof PendingCommand);

        return $pending;
    }
}
