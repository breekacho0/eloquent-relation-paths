<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Unit;

use Breekacho0\RelationPaths\Exceptions\InvalidRelationPath;
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;
use Breekacho0\RelationPaths\RelationMeta;
use Breekacho0\RelationPaths\RelationMetaCache;
use Breekacho0\RelationPaths\RelationMetaCompiler;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\RelationResolver;
use Breekacho0\RelationPaths\RelationSegment;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\CountingKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\NoFactoryRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\NonSegmentFactoryRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\NoSqlModelConnection;
use Breekacho0\RelationPaths\Tests\Fixtures\ParameterFactoryRelations;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class RelationMetaCacheTest extends TestCase
{
    private ?string $sharedPath = null;

    private string $file;

    /** @var Closure(): void */
    private Closure $restoreConnection;

    /** @var array<string, class-string<Model>> */
    private array $morphMap;

    private bool $requiresMorphMap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restoreConnection = NoSqlModelConnection::install();
        $this->morphMap = Relation::morphMap();
        $this->requiresMorphMap = Relation::requiresMorphMap();
        Relation::morphMap(['key-post' => KeyPost::class]);
        $this->sharedPath = RelationMetaCache::shared()->compiledPath();
        RelationMetaCache::shared()->useCompiledPath(null);
        $this->file = sys_get_temp_dir().'/relation-paths-'.bin2hex(random_bytes(6)).'.php';
        CountingKeyPost::$accountCalls = 0;
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }

        RelationMetaCache::shared()->useCompiledPath($this->sharedPath);
        Relation::morphMap($this->morphMap, false);
        Relation::requireMorphMap($this->requiresMorphMap);
        ($this->restoreConnection)();

        parent::tearDown();
    }

    public function test_memo_hit_does_not_rebuild_relation_on_repeated_compile(): void
    {
        $path = RelationPath::from(CountingKeyPost::class, CountingKeyPost::accountSegment());
        self::assertSame(1, CountingKeyPost::$accountCalls);

        $loads = RelationLoads::forModel(CountingKeyPost::class);
        for ($i = 0; $i < 3; $i++) {
            $map = $loads->compile(CountingKeyPost::query()->select('id', 'account_id'), RelationLoad::of($path)->columns('id'));
            self::assertSame(['account'], array_keys($map));
        }

        self::assertSame(1, CountingKeyPost::$accountCalls);

        (new RelationResolver)->resolve(CountingKeyPost::accountSegment(), new CountingKeyPost);
        self::assertSame(2, CountingKeyPost::$accountCalls, 'A resolver with its own cache builds the relation again.');
    }

    public function test_compiled_file_round_trip_matches_live_metadata_and_compile_results(): void
    {
        $compiled = (new RelationMetaCompiler)->compile($this->validSegments(), [KeyPostRelations::class]);
        file_put_contents($this->file, RelationMetaCache::export($compiled['relations'], $compiled['fingerprint']));
        $live = new RelationResolver;

        $payload = RelationMetaCache::read($this->file);
        self::assertNotNull($payload);
        self::assertSame($compiled['fingerprint'], $payload['fingerprint']);
        self::assertArrayHasKey(BackendKeyPost::class.'::comments', $payload['relations'], 'Inherited segments are compiled for subclasses.');

        $fromFile = new RelationMetaCache($this->file);
        foreach ($compiled['relations'] as $key => $meta) {
            /** @var class-string<Model> $class */
            [$class, $name] = explode('::', $key);
            $loaded = $fromFile->get($class, $name, static fn (): never => throw new LogicException("{$key} was built live"));

            self::assertEquals($meta, $loaded);
            self::assertEquals($live->meta(new RelationSegment($class, $name, $meta->related), $class), $loaded);
        }

        $scenarios = $this->compileScenarios();
        $liveResults = array_map($this->outcome(...), $scenarios);
        CountingKeyPost::$accountCalls = 0;

        RelationMetaCache::shared()->useCompiledPath($this->file);
        $fileResults = array_map($this->outcome(...), $scenarios);

        self::assertSame($liveResults, $fileResults);
        self::assertSame(0, CountingKeyPost::$accountCalls, 'With the compiled file the relation method is not called.');
    }

    public function test_compiled_metadata_extracts_keys_and_relation_select(): void
    {
        $relations = (new RelationMetaCompiler)->compile($this->validSegments())['relations'];

        self::assertSame(
            ['type' => BelongsTo::class, 'related' => KeyAccount::class, 'parentKey' => 'account_id', 'childKey' => 'id', 'columns' => ['name']],
            $relations[KeyPost::class.'::accountNameOnly']->toArray(),
        );
        self::assertSame(
            ['type' => HasMany::class, 'related' => KeyPost::class, 'parentKey' => 'id', 'childKey' => 'account_id', 'columns' => null],
            $relations[KeyAccount::class.'::posts']->toArray(),
        );
        self::assertSame(
            ['type' => BelongsToMany::class, 'related' => KeyAccount::class, 'parentKey' => 'id', 'childKey' => 'id', 'columns' => null],
            $relations[KeyPost::class.'::watchers']->toArray(),
        );
    }

    public function test_compiler_fails_on_broken_declared_segment_with_factory_label(): void
    {
        try {
            (new RelationMetaCompiler)->compile(RelationMetaCompiler::segmentsOf([KeyPostRelations::class]));
            self::fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            self::assertStringStartsWith(KeyPostRelations::class.'::subject: ', $e->getMessage());
            self::assertInstanceOf(InvalidRelationPath::class, $e->getPrevious());
        }
    }

    public function test_segment_discovery_fails_fast(): void
    {
        $dir = sys_get_temp_dir().'/relations-discover-'.bin2hex(random_bytes(6));
        $cases = [
            'does not exist' => fn () => RelationMetaCompiler::discover($dir, 'Nope\\'),
            'contains no' => function () use ($dir): void {
                mkdir($dir);
                RelationMetaCompiler::discover($dir, 'Nope\\');
            },
            'is not loadable' => function () use ($dir): void {
                file_put_contents($dir.'/GhostRelations.php', '<?php');
                RelationMetaCompiler::discover($dir, 'Nope\\');
            },
            'no public static segment factories' => fn () => RelationMetaCompiler::segmentsOf([NoFactoryRelations::class]),
            'must return' => fn () => RelationMetaCompiler::segmentsOf([NonSegmentFactoryRelations::class]),
            'must not require parameters' => fn () => RelationMetaCompiler::segmentsOf([ParameterFactoryRelations::class]),
        ];

        try {
            foreach ($cases as $expected => $call) {
                try {
                    $call();
                    self::fail("Expected RuntimeException ({$expected})");
                } catch (RuntimeException $e) {
                    self::assertStringContainsString($expected, $e->getMessage());
                }
            }
        } finally {
            @unlink($dir.'/GhostRelations.php');
            @rmdir($dir);
        }

        self::assertSame([KeyAccountRelations::class.'::posts'], array_keys(RelationMetaCompiler::segmentsOf([KeyAccountRelations::class])));
    }

    public function test_file_vanishing_before_include_falls_back_to_live_even_with_strict_error_handler(): void
    {
        set_error_handler(static function (int $level, string $message): never {
            throw new \ErrorException($message, 0, $level);
        });

        try {
            self::assertNull(RelationMetaCache::read($this->file));

            $built = (new RelationMetaCache($this->file))->get(
                KeyPost::class,
                'account',
                static fn (): RelationMeta => (new RelationResolver)->meta(KeyPostRelations::account(), KeyPost::class),
            );
            self::assertSame(KeyAccount::class, $built->related);
        } finally {
            restore_error_handler();
        }
    }

    public function test_row_requires_all_fields_but_accepts_explicit_null_columns(): void
    {
        $row = ['type' => BelongsTo::class, 'related' => KeyAccount::class, 'parentKey' => 'account_id', 'childKey' => 'id', 'columns' => null];
        self::assertNull(RelationMeta::fromArray($row)->columns);

        unset($row['columns']);
        file_put_contents($this->file, RelationMetaCache::export([], 'x'));
        $payload = RelationMetaCache::read($this->file);
        self::assertNotNull($payload);
        $payload['relations'][KeyPost::class.'::account'] = $row;
        file_put_contents($this->file, '<?php return '.var_export($payload, true).';');

        try {
            (new RelationMetaCache($this->file))->get(KeyPost::class, 'account', static fn (): never => throw new LogicException('unreachable'));
            self::fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            self::assertStringContainsString('missing field "columns"', $e->getMessage());
            self::assertStringContainsString($this->file, $e->getMessage());
            self::assertStringContainsString('relation-paths:cache', $e->getMessage());
        }
    }

    public function test_missing_file_falls_back_to_live_and_memoizes(): void
    {
        $cache = new RelationMetaCache($this->file);
        $builds = 0;
        $build = static function () use (&$builds): RelationMeta {
            $builds++;

            return (new RelationResolver)->meta(KeyPostRelations::account(), KeyPost::class);
        };

        $first = $cache->get(KeyPost::class, 'account', $build);
        $second = $cache->get(KeyPost::class, 'account', $build);

        self::assertSame(1, $builds);
        self::assertSame($first, $second);
    }

    public function test_flush_drops_memo_and_rereads_file(): void
    {
        $compiled = (new RelationMetaCompiler)->compile([KeyPostRelations::account()]);
        file_put_contents($this->file, RelationMetaCache::export($compiled['relations'], $compiled['fingerprint']));
        $cache = new RelationMetaCache($this->file);
        $builds = 0;
        $build = static function () use (&$builds): RelationMeta {
            $builds++;

            return (new RelationResolver)->meta(KeyPostRelations::account(), KeyPost::class);
        };

        $cache->get(KeyPost::class, 'account', $build);
        self::assertSame(0, $builds);

        unlink($this->file);
        $cache->get(KeyPost::class, 'account', $build);
        self::assertSame(0, $builds, 'Memo survives until flush.');

        $cache->flush();
        $cache->get(KeyPost::class, 'account', $build);
        self::assertSame(1, $builds);
    }

    public function test_rejects_malformed_compiled_file(): void
    {
        file_put_contents($this->file, '<?php return ["version" => 0];');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('relation-paths:cache');

        (new RelationMetaCache($this->file))->get(KeyPost::class, 'account', static fn (): never => throw new LogicException('unreachable'));
    }

    public function test_rejects_unparsable_file_and_invalid_columns_row_with_reset_hint(): void
    {
        $invalid = [
            '<?php return [',
            '<?php return ["version" => 1, "fingerprint" => "x", "relations" => ["'.addslashes(KeyPost::class).'::account" => ["type" => "'.addslashes(BelongsTo::class).'", "related" => "'.addslashes(KeyAccount::class).'", "parentKey" => "account_id", "childKey" => "id", "columns" => [1]]]];',
            // a null row is not "no entry": the fallback is allowed only when the key is absent
            '<?php return ["version" => 1, "fingerprint" => "x", "relations" => ["'.addslashes(KeyPost::class).'::account" => null]];',
            '<?php return ["version" => 1, "fingerprint" => "x", "relations" => ["'.addslashes(KeyPost::class).'::account" => 42]];',
        ];

        foreach ($invalid as $index => $content) {
            file_put_contents($this->file, $content);
            try {
                (new RelationMetaCache($this->file))->get(KeyPost::class, 'account', static fn (): never => throw new LogicException('unreachable'));
                self::fail('Expected UnexpectedValueException');
            } catch (UnexpectedValueException $e) {
                self::assertStringContainsString($this->file, $e->getMessage());
                self::assertStringContainsString('relation-paths:clear', $e->getMessage());
                if ($index > 0) { // the string cases name the relation key
                    self::assertStringContainsString(KeyPost::class.'::account', $e->getMessage());
                }
            }
        }
    }

    /**
     * @return list<RelationSegment<never, Model>>
     */
    private function validSegments(): array
    {
        return [
            KeyPostRelations::account(),
            KeyPostRelations::accountNameOnly(),
            KeyPostRelations::comments(),
            KeyPostRelations::watchers(),
            KeyAccountRelations::posts(),
            BackendKeyPostRelations::account(),
            CountingKeyPost::accountSegment(),
        ];
    }

    /**
     * @return list<Closure(): array<string, Closure>>
     */
    private function compileScenarios(): array
    {
        $account = static fn (): RelationPath => RelationPath::from(KeyPost::class, KeyPostRelations::account());
        $nameOnly = static fn (): RelationPath => RelationPath::from(KeyPost::class, KeyPostRelations::accountNameOnly());
        $posts = static fn (): RelationPath => $account()->then(KeyAccountRelations::posts());
        $loads = RelationLoads::forModel(KeyPost::class);

        return [
            static fn (): array => $loads->compile(KeyPost::query(), RelationLoad::of($account())->columns('id'), RelationLoad::of($posts())->columns('id', 'account_id')),
            static fn (): array => $loads->compile(KeyPost::query()->select('id'), RelationLoad::of($account())->columns('id')),
            static fn (): array => $loads->compile(KeyPost::query()->select('account_id'), RelationLoad::of($nameOnly())),
            static fn (): array => $loads->compile(KeyPost::query()->select('account_id'), RelationLoad::of($nameOnly())->columns('id', 'name')),
            static fn (): array => $loads->compile(KeyPost::query(), RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::comments()))->columns('id')),
            static fn (): array => $loads->compile(KeyPost::query(), RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::watchers()))->columns('id')),
            static fn (): array => RelationLoads::forModel(BackendKeyPost::class)->compile(
                BackendKeyPost::query()->select('id', 'account_id'), // @phpstan-ignore argument.type (the fixture's newEloquentBuilder returns the parent KeyPostQuery)
                RelationLoad::of(RelationPath::from(BackendKeyPost::class, BackendKeyPostRelations::account()))->columns('id'),
            ),
            static fn (): array => RelationLoads::forModel(CountingKeyPost::class)->compile(
                CountingKeyPost::query()->select('id', 'account_id'),
                RelationLoad::of(RelationPath::from(CountingKeyPost::class, CountingKeyPost::accountSegment()))->columns('id'),
            ),
        ];
    }

    /**
     * @param  Closure(): array<string, Closure>  $scenario
     * @return array{0: string, 1: string}
     */
    private function outcome(Closure $scenario): array
    {
        try {
            return ['ok', implode(',', array_keys($scenario()))];
        } catch (Throwable $e) {
            return [$e::class, $e->getMessage()];
        }
    }
}
