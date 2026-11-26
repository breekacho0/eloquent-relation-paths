<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Console;

use Breekacho0\RelationPaths\RelationMetaCache;
use Breekacho0\RelationPaths\RelationPathsServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

final class ClearRelationPathsCommand extends Command
{
    protected $signature = 'relation-paths:clear';

    protected $description = 'Remove the compiled relation metadata and reset the process memo';

    public function handle(Filesystem $files): int
    {
        $path = RelationPathsServiceProvider::compiledPath($this->laravel);
        RelationMetaCache::shared()->flush();

        if ($files->exists($path) && ! $files->delete($path)) {
            $this->components->error("Cannot remove [{$path}]; check its owner (caches built as another user, for example root, must be removed by that user).");

            return self::FAILURE;
        }

        $this->components->info('Relation paths cache cleared successfully.');

        return self::SUCCESS;
    }
}
