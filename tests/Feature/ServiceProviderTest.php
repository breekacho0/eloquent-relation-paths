<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Feature;

use Breekacho0\RelationPaths\RelationMetaCache;
use Breekacho0\RelationPaths\RelationPathsServiceProvider;
use Breekacho0\RelationPaths\Tests\TestCase;
use Illuminate\Support\ServiceProvider;

final class ServiceProviderTest extends TestCase
{
    public function test_config_is_merged_with_empty_directories(): void
    {
        self::assertSame([], config('relation-paths.directories'));
    }

    public function test_compiled_path_defaults_to_bootstrap_cache_and_can_be_overridden(): void
    {
        self::assertSame($this->app->bootstrapPath('cache/relation-paths.php'), RelationPathsServiceProvider::compiledPath($this->app));
        self::assertSame(RelationPathsServiceProvider::compiledPath($this->app), RelationMetaCache::shared()->compiledPath());

        config(['relation-paths.compiled' => '/custom/relations.php']);
        self::assertSame('/custom/relations.php', RelationPathsServiceProvider::compiledPath($this->app));
    }

    public function test_commands_and_publish_tag_are_registered(): void
    {
        $commands = array_keys($this->app->make('Illuminate\Contracts\Console\Kernel')->all());
        self::assertContains('relation-paths:cache', $commands);
        self::assertContains('relation-paths:clear', $commands);
        self::assertNotEmpty(ServiceProvider::pathsToPublish(RelationPathsServiceProvider::class, 'relation-paths-config'));
    }
}
