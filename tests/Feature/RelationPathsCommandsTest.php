<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Feature;

use Breekacho0\RelationPaths\Exceptions\MissingRelationKey;
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;
use Breekacho0\RelationPaths\RelationMeta;
use Breekacho0\RelationPaths\RelationMetaCache;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\RelationPathsServiceProvider;
use Breekacho0\RelationPaths\RelationResolver;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\Compiled\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\NoSqlModelConnection;
use Breekacho0\RelationPaths\Tests\TestCase;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use LogicException;

final class RelationPathsCommandsTest extends TestCase
{
    private const NAMESPACE = 'Breekacho0\\RelationPaths\\Tests\\Fixtures\\Compiled\\';

    private string $bootstrapDir;

    private ?string $registeredCompiledPath;

    /** @var array<string, string> */
    private array $optimizeCommands;

    /** @var array<string, string> */
    private array $optimizeClearCommands;

    /**
     * Runs before providers register, which read the directories in register().
     *
     * @param  Application  $app
     */
    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('relation-paths.directories', [self::NAMESPACE => 'tests/Fixtures/Compiled']);
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        // Testbench keeps base_path() under vendor/: relative directories resolve against the package root instead.
        $app->setBasePath(dirname(__DIR__, 2));
        $app['config']->set('relation-paths.directories', [self::NAMESPACE => 'tests/Fixtures/Compiled']);
    }

    protected function setUp(): void
    {
        $this->optimizeCommands = ServiceProvider::$optimizeCommands;
        $this->optimizeClearCommands = ServiceProvider::$optimizeClearCommands;

        parent::setUp();

        $this->registeredCompiledPath = RelationMetaCache::shared()->compiledPath();

        $this->bootstrapDir = sys_get_temp_dir().'/relation-paths-'.bin2hex(random_bytes(6));
        mkdir($this->bootstrapDir.'/cache', 0777, true);
        $this->app->useBootstrapPath($this->bootstrapDir);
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
        ServiceProvider::$optimizeCommands = $this->optimizeCommands;
        ServiceProvider::$optimizeClearCommands = $this->optimizeClearCommands;

        parent::tearDown();
    }

    public function test_cache_command_writes_compiled_file_and_clear_command_removes_it_and_flushes_memo(): void
    {
        $file = RelationPathsServiceProvider::compiledPath($this->app);
        self::assertSame($this->bootstrapDir.'/cache/relation-paths.php', $file);

        $restore = NoSqlModelConnection::install();
        try {
            $this->command('relation-paths:cache')->assertSuccessful();
        } finally {
            $restore();
        }

        self::assertFileExists($file);

        $payload = RelationMetaCache::read($file);
        self::assertNotNull($payload);
        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $payload['fingerprint']);
        self::assertSame(KeyAccount::class, $payload['relations'][KeyPost::class.'::account']['related']);
        self::assertSame([], array_filter(
            array_keys($payload['relations']),
            static fn (string $key): bool => str_starts_with($key, BackendKeyPost::class),
        ), 'Only models of the configured directories are compiled.');

        $shared = RelationMetaCache::shared();
        $shared->useCompiledPath($file);
        $shared->get(KeyPost::class, 'account', static fn (): never => throw new LogicException('built live'));

        $this->command('relation-paths:clear')->assertSuccessful();

        self::assertFileDoesNotExist($file);
        $rebuilt = false;
        $shared->get(KeyPost::class, 'account', static function () use (&$rebuilt): RelationMeta {
            $rebuilt = true;

            return RelationMeta::fromArray(self::accountRow());
        });
        self::assertTrue($rebuilt, 'Clear flushes the process memo.');
    }

    public function test_subclass_path_resolves_live_when_compiled_file_is_present(): void
    {
        $file = RelationPathsServiceProvider::compiledPath($this->app);

        $restore = NoSqlModelConnection::install();
        try {
            $this->command('relation-paths:cache')->assertSuccessful();
            RelationMetaCache::shared()->useCompiledPath($file);

            $path = RelationPath::from(BackendKeyPost::class, KeyPostRelations::account());
            self::assertSame(KeyAccount::class, RelationResolver::shared()->resolve(KeyPostRelations::account(), new BackendKeyPost));

            $map = RelationLoads::forModel(BackendKeyPost::class)->compile(
                BackendKeyPost::query()->select('id', 'account_id'), // @phpstan-ignore argument.type (the fixture's newEloquentBuilder returns the parent KeyPostQuery)
                RelationLoad::of($path)->columns('id'),
            );
            self::assertSame(['account'], array_keys($map));

            try {
                RelationLoads::forModel(BackendKeyPost::class)->compile(
                    BackendKeyPost::query()->select('id'), // @phpstan-ignore argument.type (the fixture's newEloquentBuilder returns the parent KeyPostQuery)
                    RelationLoad::of($path)->columns('id'),
                );
                self::fail('Expected MissingRelationKey');
            } catch (MissingRelationKey $e) {
                self::assertSame('account_id', $e->column);
            }

            $payload = RelationMetaCache::read($file);
            self::assertNotNull($payload);
            self::assertArrayNotHasKey(BackendKeyPost::class.'::account', $payload['relations']);
            self::assertSame(KeyAccount::class, $payload['relations'][KeyPost::class.'::account']['related']);
        } finally {
            $restore();
        }
    }

    public function test_clear_succeeds_without_file_and_fails_when_file_cannot_be_deleted(): void
    {
        $file = RelationPathsServiceProvider::compiledPath($this->app);

        $this->command('relation-paths:clear')->assertSuccessful();

        file_put_contents($file, '<?php return [];');
        $undeletable = new class extends Filesystem
        {
            /** @param  string|array<string>  $paths */
            public function delete($paths): bool
            {
                return false;
            }
        };
        $this->app->instance('files', $undeletable);
        $this->app->instance(Filesystem::class, $undeletable);

        $shared = RelationMetaCache::shared();
        $shared->useCompiledPath(null);
        $shared->get(KeyPost::class, 'account', static fn (): RelationMeta => RelationMeta::fromArray(self::accountRow()));

        $this->command('relation-paths:clear')
            ->expectsOutputToContain('Cannot remove')
            ->assertFailed();

        $rebuilt = false;
        $shared->get(KeyPost::class, 'account', static function () use (&$rebuilt): RelationMeta {
            $rebuilt = true;

            return RelationMeta::fromArray(self::accountRow());
        });
        self::assertTrue($rebuilt, 'Memo is flushed even when the file cannot be deleted.');

        $this->command('relation-paths:cache')
            ->expectsOutputToContain('Cannot remove the previous file')
            ->assertFailed();
        self::assertSame('<?php return [];', file_get_contents($file), 'A failed build writes nothing.');
    }

    public function test_compiled_path_is_wired_when_directories_are_configured(): void
    {
        self::assertNotNull($this->registeredCompiledPath);
        self::assertStringEndsWith('/cache/relation-paths.php', $this->registeredCompiledPath);
    }

    public function test_cache_command_fails_when_no_directories_configured(): void
    {
        config(['relation-paths.directories' => []]);

        $this->command('relation-paths:cache')
            ->expectsOutputToContain('No relation directories configured')
            ->assertExitCode(1);

        self::assertFileDoesNotExist(RelationPathsServiceProvider::compiledPath($this->app));
    }

    public function test_clear_command_removes_compiled_file_and_is_idempotent(): void
    {
        $file = RelationPathsServiceProvider::compiledPath($this->app);
        file_put_contents($file, '<?php return [];');

        $this->command('relation-paths:clear')->assertSuccessful();
        self::assertFileDoesNotExist($file);

        $this->command('relation-paths:clear')->assertSuccessful();
        self::assertFileDoesNotExist($file);
    }

    public function test_relation_missing_from_compiled_file_resolves_live(): void
    {
        $file = RelationPathsServiceProvider::compiledPath($this->app);
        file_put_contents($file, RelationMetaCache::export([], str_repeat('0', 40)));

        $restore = NoSqlModelConnection::install();
        try {
            RelationMetaCache::shared()->useCompiledPath($file);

            self::assertSame(KeyAccount::class, RelationResolver::shared()->resolve(KeyPostRelations::account(), new KeyPost));
        } finally {
            $restore();
        }
    }

    public function test_directory_paths_are_normalized(): void
    {
        config(['relation-paths.directories' => [
            rtrim(self::NAMESPACE, '\\') => 'tests/Fixtures/Compiled/',
        ]]);

        $restore = NoSqlModelConnection::install();
        try {
            $this->command('relation-paths:cache')->assertSuccessful();
        } finally {
            $restore();
        }

        $payload = RelationMetaCache::read(RelationPathsServiceProvider::compiledPath($this->app));
        self::assertNotNull($payload);
        self::assertArrayHasKey(KeyPost::class.'::account', $payload['relations']);
    }

    public function test_optimize_hook_registered_only_with_directories(): void
    {
        self::assertSame('relation-paths:cache', ServiceProvider::$optimizeCommands['relation-paths'] ?? null);
        self::assertSame('relation-paths:clear', ServiceProvider::$optimizeClearCommands['relation-paths'] ?? null);

        unset(ServiceProvider::$optimizeCommands['relation-paths'], ServiceProvider::$optimizeClearCommands['relation-paths']);
        config(['relation-paths.directories' => []]);
        (new RelationPathsServiceProvider($this->app))->boot();

        self::assertArrayNotHasKey('relation-paths', ServiceProvider::$optimizeCommands);
        self::assertArrayNotHasKey('relation-paths', ServiceProvider::$optimizeClearCommands);
    }

    /**
     * @return array<string, mixed>
     */
    private static function accountRow(): array
    {
        return ['type' => BelongsTo::class, 'related' => KeyAccount::class, 'parentKey' => 'account_id', 'childKey' => 'id', 'columns' => null];
    }
}
