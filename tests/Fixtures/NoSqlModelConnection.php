<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Closure;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\MySqlConnection;
use LogicException;

final class NoSqlModelConnection
{
    /**
     * @return Closure(): void
     */
    public static function install(?MySqlConnection $connection = null): Closure
    {
        $previous = Model::getConnectionResolver();

        $pdoResolver = static fn () => throw new LogicException('Unexpected SQL in no-SQL fixture');
        $connection ??= new MySqlConnection($pdoResolver);

        Model::setConnectionResolver(new class($connection) implements ConnectionResolverInterface
        {
            public function __construct(private readonly MySqlConnection $connection) {}

            public function connection($name = null): MySqlConnection
            {
                return $this->connection;
            }

            public function getDefaultConnection(): string
            {
                return 'no-sql';
            }

            public function setDefaultConnection($name): void {}
        });

        return static function () use ($previous): void {
            if ($previous === null) {
                Model::unsetConnectionResolver();

                return;
            }

            Model::setConnectionResolver($previous);
        };
    }
}
