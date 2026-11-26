<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Breekacho0\RelationPaths\Console\CacheRelationPathsCommand;
use Breekacho0\RelationPaths\Console\ClearRelationPathsCommand;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the compiled relation metadata file and its commands, including `optimize` / `optimize:clear`.
 */
final class RelationPathsServiceProvider extends ServiceProvider
{
    public static function compiledPath(Application $app): string
    {
        $configured = $app->make('config')->get('relation-paths.compiled');

        if (! is_string($configured) || $configured === '') {
            return $app->bootstrapPath('cache/relation-paths.php');
        }

        // Relative paths follow the same rule as `directories`: the CLI and PHP-FPM have different working directories.
        return preg_match('~^(/|[A-Za-z]:[/\\\\]|\\\\\\\\)~', $configured) === 1
            ? $configured
            : $app->basePath($configured);
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/relation-paths.php', 'relation-paths');

        // No directories means live mode: a leftover compiled file must not be read.
        // The shared cache is process-static, so reset it explicitly instead of leaving earlier state behind.
        RelationMetaCache::shared()->useCompiledPath(
            self::configuredDirectories($this->app) !== [] ? self::compiledPath($this->app) : null,
        );
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CacheRelationPathsCommand::class, ClearRelationPathsCommand::class]);

            $this->publishes([
                __DIR__.'/../config/relation-paths.php' => $this->app->configPath('relation-paths.php'),
            ], 'relation-paths-config');
        }

        if (self::configuredDirectories($this->app) !== []) {
            $this->optimizes(
                optimize: 'relation-paths:cache',
                clear: 'relation-paths:clear',
                key: 'relation-paths',
            );
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function configuredDirectories(Application $app): array
    {
        $directories = $app->make('config')->get('relation-paths.directories');

        return is_array($directories) ? $directories : [];
    }
}
