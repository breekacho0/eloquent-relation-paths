<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Feature;

use Breekacho0\RelationPaths\RelationMeta;
use Breekacho0\RelationPaths\RelationMetaCache;
use Breekacho0\RelationPaths\RelationPathsServiceProvider;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyComment;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\TestCase;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class ServiceProviderTest extends TestCase
{
    private string $bootstrapDir;

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $this->bootstrapDir = sys_get_temp_dir().'/relation-paths-'.bin2hex(random_bytes(6));
        mkdir($this->bootstrapDir.'/cache', 0777, true);
        $app->useBootstrapPath($this->bootstrapDir);
    }

    protected function tearDown(): void
    {
        $file = $this->bootstrapDir.'/cache/relation-paths.php';
        if (is_file($file)) {
            unlink($file);
        }
        rmdir($this->bootstrapDir.'/cache');
        rmdir($this->bootstrapDir);
        RelationMetaCache::shared()->useCompiledPath(null);

        parent::tearDown();
    }

    public function test_compiled_file_is_not_read_when_no_directories_are_configured(): void
    {
        RelationMetaCache::shared()->useCompiledPath('/leftover/relation-paths.php');
        (new RelationPathsServiceProvider($this->app))->register();
        self::assertNull(RelationMetaCache::shared()->compiledPath());

        $file = RelationPathsServiceProvider::compiledPath($this->app);
        $row = ['type' => BelongsTo::class, 'related' => KeyComment::class, 'parentKey' => 'account_id', 'childKey' => 'id', 'columns' => null];
        file_put_contents($file, RelationMetaCache::export([KeyPost::class.'::account' => RelationMeta::fromArray($row)], str_repeat('0', 40)));

        $live = RelationMeta::fromArray(['type' => BelongsTo::class, 'related' => KeyAccount::class, 'parentKey' => 'account_id', 'childKey' => 'id', 'columns' => null]);
        $meta = RelationMetaCache::shared()->get(KeyPost::class, 'account', static fn (): RelationMeta => $live);

        self::assertSame($live, $meta);
    }

    public function test_config_is_merged_with_empty_directories(): void
    {
        self::assertSame([], config('relation-paths.directories'));
    }

    public function test_compiled_path_defaults_to_bootstrap_cache_and_can_be_overridden(): void
    {
        self::assertSame($this->app->bootstrapPath('cache/relation-paths.php'), RelationPathsServiceProvider::compiledPath($this->app));

        config(['relation-paths.compiled' => '/custom/relations.php']);
        self::assertSame('/custom/relations.php', RelationPathsServiceProvider::compiledPath($this->app));
    }

    public function test_relative_compiled_path_is_resolved_against_base_path(): void
    {
        config(['relation-paths.compiled' => 'storage/relation-paths.php']);
        self::assertSame($this->app->basePath('storage/relation-paths.php'), RelationPathsServiceProvider::compiledPath($this->app));

        foreach (['/abs/relations.php', 'C:\\abs\\relations.php', '\\\\server\\share\\relations.php'] as $absolute) {
            config(['relation-paths.compiled' => $absolute]);
            self::assertSame($absolute, RelationPathsServiceProvider::compiledPath($this->app));
        }
    }

    public function test_registering_with_empty_directories_resets_a_leftover_compiled_path(): void
    {
        RelationMetaCache::shared()->useCompiledPath('/leftover/relation-paths.php');

        (new RelationPathsServiceProvider($this->app))->register();

        self::assertNull(RelationMetaCache::shared()->compiledPath());
    }

    public function test_registering_with_directories_points_the_cache_at_the_compiled_path(): void
    {
        config(['relation-paths.directories' => ['Acme\\Relations\\' => 'src/Relations']]);

        (new RelationPathsServiceProvider($this->app))->register();

        self::assertSame($this->app->bootstrapPath('cache/relation-paths.php'), RelationMetaCache::shared()->compiledPath());
    }

    public function test_commands_and_publish_tag_are_registered(): void
    {
        $commands = array_keys($this->app->make('Illuminate\Contracts\Console\Kernel')->all());
        self::assertContains('relation-paths:cache', $commands);
        self::assertContains('relation-paths:clear', $commands);
        self::assertNotEmpty(ServiceProvider::pathsToPublish(RelationPathsServiceProvider::class, 'relation-paths-config'));
    }
}
