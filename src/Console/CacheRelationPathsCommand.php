<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Console;

use Breekacho0\RelationPaths\RelationMetaCache;
use Breekacho0\RelationPaths\RelationMetaCompiler;
use Breekacho0\RelationPaths\RelationPathsServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Throwable;

final class CacheRelationPathsCommand extends Command
{
    protected $signature = 'relation-paths:cache';

    protected $description = 'Compile relation metadata of the configured directories into a cache file';

    public function handle(Filesystem $files): int
    {
        $directories = $this->laravel->make('config')->get('relation-paths.directories');

        if (! is_array($directories) || $directories === []) {
            $this->components->error('No relation directories configured; set relation-paths.directories (namespace => directory).');

            return self::FAILURE;
        }

        /** @var array<string, string> $directories */
        $path = RelationPathsServiceProvider::compiledPath($this->laravel);
        RelationMetaCache::shared()->flush();

        try {
            if ($files->exists($path) && ! $files->delete($path)) {
                throw new RuntimeException("Cannot remove the previous file [{$path}]; check its owner (caches built as another user, for example root, must be removed by that user).");
            }

            $classes = [];
            foreach ($directories as $namespace => $directory) {
                $classes = [...$classes, ...RelationMetaCompiler::discover($this->resolveDirectory((string) $directory), $this->normalizeNamespace((string) $namespace))];
            }

            $compiled = (new RelationMetaCompiler)->compile(RelationMetaCompiler::segmentsOf($classes), $classes);
            $contents = RelationMetaCache::export($compiled['relations'], $compiled['fingerprint']);

            $files->ensureDirectoryExists(dirname($path));
            $files->replace($path, $contents);
        } catch (Throwable $e) {
            $this->components->error('Relation paths cache was not built: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            RelationMetaCache::shared()->flush();
        }

        $this->components->info(sprintf(
            'Relation paths cached successfully (%d relations, fingerprint %s).',
            count($compiled['relations']),
            substr($compiled['fingerprint'], 0, 12),
        ));

        return self::SUCCESS;
    }

    private function resolveDirectory(string $directory): string
    {
        $directory = rtrim($directory, '/\\');

        return preg_match('~^(/|[A-Za-z]:[/\\\\]|\\\\\\\\)~', $directory) === 1
            ? $directory
            : $this->laravel->basePath($directory);
    }

    private function normalizeNamespace(string $namespace): string
    {
        return rtrim($namespace, '\\').'\\';
    }
}
