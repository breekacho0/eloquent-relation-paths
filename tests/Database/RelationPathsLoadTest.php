<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Database;

use Breekacho0\RelationPaths\Exceptions\InvalidRelationPath;
use Breekacho0\RelationPaths\Exceptions\MissingRelationKey;
use Breekacho0\RelationPaths\Exceptions\UnsupportedRelationType;
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;
use Breekacho0\RelationPaths\RelationPaths;
use Breekacho0\RelationPaths\Tests\Concerns\InMemorySqlite;
use Breekacho0\RelationPaths\Tests\Concerns\StrictLazyLoading;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\TestCase;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Relation as EloquentRelation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

final class RelationPathsLoadTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    private const CONNECTION = 'relation_paths_load';

    private const OTHER_CONNECTION = 'relation_paths_load_other';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableStrictLazyLoading();

        $this->useInMemorySqlite(self::CONNECTION);
        $this->useInMemorySqlite(self::OTHER_CONNECTION, false);

        $this->createSchema(self::CONNECTION);
        DB::connection(self::CONNECTION)->table('key_accounts')->insert([['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']]);
        DB::connection(self::CONNECTION)->table('key_posts')->insert([
            ['id' => 10, 'account_id' => 1, 'title' => 'p10'],
            ['id' => 11, 'account_id' => 1, 'title' => 'p11'],
            ['id' => 12, 'account_id' => 2, 'title' => 'p12'],
        ]);
        DB::connection(self::CONNECTION)->table('key_comments')->insert([
            ['id' => 100, 'post_id' => 10, 'body' => 'c100'],
            ['id' => 101, 'post_id' => 12, 'body' => 'c101'],
        ]);

        $this->createSchema(self::OTHER_CONNECTION);
        DB::connection(self::OTHER_CONNECTION)->table('key_accounts')->insert([['id' => 1, 'name' => 'Other A']]);
        DB::connection(self::OTHER_CONNECTION)->table('key_posts')->insert([
            ['id' => 10, 'account_id' => 1, 'title' => 'other p10'],
        ]);
    }

    protected function tearDown(): void
    {
        try {
            $this->restoreStrictLazyLoading();
            $this->restoreInMemorySqlite();
        } finally {
            parent::tearDown();
        }
    }

    public function test_load_returns_same_collection(): void
    {
        $models = KeyPost::query()->orderBy('id')->get();

        $result = RelationPaths::load($models, KeyPostRelations::account());

        self::assertSame($models, $result);
        self::assertSame(['A', 'A', 'B'], $models->map(static fn (KeyPost $post): string => self::present($post->account)->name)->all());
    }

    public function test_load_equals_old_compile_on_full_models(): void
    {
        $loads = [
            RelationLoad::of(KeyPostRelations::account())->columns('id', 'name'),
            RelationLoad::of(KeyPostRelations::comments())->columns('id', 'post_id'),
            RelationLoad::of(KeyPostRelations::account()->then(KeyAccountRelations::posts()))->columns('id', 'account_id', 'title'),
        ];

        $old = KeyPost::query()->orderBy('id')->get();
        $old->load(RelationLoads::forModel(KeyPost::class)->compile(KeyPost::query(), ...$loads));

        $new = KeyPost::query()->orderBy('id')->get();
        RelationPaths::load($new, ...$loads);

        self::assertSame($old->toArray(), $new->toArray());
        self::assertSame(['id', 'name'], array_keys(self::present(self::present($new->first())->account)->getAttributes()));
        self::assertSame(['id', 'post_id'], array_keys(self::present(self::present(self::present($new->first())->comments)->first())->getAttributes()));
    }

    public function test_load_rejects_unsupported_relation_on_full_model(): void
    {
        $post = KeyPost::query()->findOrFail(10);
        $load = RelationLoad::of(KeyPostRelations::morphWatchers());
        $morphMap = EloquentRelation::morphMap();
        $requiresMorphMap = EloquentRelation::requiresMorphMap();

        EloquentRelation::morphMap(['key-post' => KeyPost::class]);
        try {
            // The old compile without root columns lets a relation without known keys through
            $oldMap = RelationLoads::forModel(KeyPost::class)->compile(KeyPost::query(), $load);
            self::assertArrayHasKey('morphWatchers', $oldMap);

            DB::connection(self::CONNECTION)->enableQueryLog();

            try {
                RelationPaths::load(new EloquentCollection([$post]), $load);
                self::fail('Expected UnsupportedRelationType');
            } catch (UnsupportedRelationType $e) {
                self::assertSame('morphWatchers', $e->relationPath);
            }

            self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
            self::assertFalse($post->relationLoaded('morphWatchers'));
        } finally {
            EloquentRelation::morphMap($morphMap, false);
            EloquentRelation::requireMorphMap($requiresMorphMap);
        }
    }

    public function test_load_on_partial_models_without_key_throws_before_sql(): void
    {
        $models = KeyPost::query()->select(['id'])->get();

        DB::connection(self::CONNECTION)->enableQueryLog();

        try {
            RelationPaths::load($models, KeyPostRelations::account());
            self::fail('Expected MissingRelationKey');
        } catch (MissingRelationKey $e) {
            self::assertSame('account_id', $e->column);
        }

        self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
    }

    public function test_one_model_without_key_in_collection_throws(): void
    {
        $models = new EloquentCollection([
            KeyPost::query()->findOrFail(10),
            KeyPost::query()->select(['id'])->findOrFail(11),
        ]);

        $this->expectException(MissingRelationKey::class);

        RelationPaths::load($models, KeyPostRelations::account());
    }

    public function test_models_with_different_attribute_sets_share_one_query_per_relation(): void
    {
        $full = KeyPost::query()->findOrFail(10);
        $partial = KeyPost::query()->select(['id', 'account_id'])->findOrFail(12);

        DB::connection(self::CONNECTION)->enableQueryLog();

        RelationPaths::load(new EloquentCollection([$full, $partial]), KeyPostRelations::account());

        self::assertCount(1, DB::connection(self::CONNECTION)->getQueryLog());
        self::assertSame('A', self::present($full->account)->name);
        self::assertSame('B', self::present($partial->account)->name);
    }

    public function test_second_group_error_runs_no_sql_for_first_group(): void
    {
        $full = KeyPost::query()->findOrFail(10);
        $partial = KeyPost::query()->select(['id'])->findOrFail(11);

        DB::connection(self::CONNECTION)->enableQueryLog();

        try {
            RelationPaths::load(new EloquentCollection([$full, $partial]), KeyPostRelations::account());
            self::fail('Expected MissingRelationKey');
        } catch (MissingRelationKey) {
            // expected
        }

        self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
        self::assertFalse($full->relationLoaded('account'));
    }

    public function test_mixed_classes_check_path_per_class(): void
    {
        $post = KeyPost::query()->findOrFail(10);
        $backend = BackendKeyPost::query()->findOrFail(11);

        RelationPaths::load(new EloquentCollection([$post, $backend]), KeyPostRelations::account());

        self::assertSame('A', self::present($post->account)->name);
        self::assertSame('A', self::present($backend->account)->name);

        $fresh = new EloquentCollection([BackendKeyPost::query()->findOrFail(11), KeyPost::query()->findOrFail(10)]);

        DB::connection(self::CONNECTION)->enableQueryLog();

        try {
            RelationPaths::load($fresh, BackendKeyPostRelations::account()); // @phpstan-ignore argument.type (intentional: a subclass-root path for a mixed collection)
            self::fail('Expected InvalidRelationPath');
        } catch (InvalidRelationPath) {
            // expected
        }

        self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
    }

    public function test_empty_collection_runs_no_queries(): void
    {
        DB::connection(self::CONNECTION)->enableQueryLog();

        $models = new EloquentCollection;
        $result = RelationPaths::load($models, KeyPostRelations::account());

        self::assertSame($models, $result);
        self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
    }

    public function test_load_model_wraps_single_model(): void
    {
        $post = KeyPost::query()->findOrFail(12);

        $result = RelationPaths::loadModel($post, KeyPostRelations::account());

        self::assertSame($post, $result);
        self::assertSame('B', self::present($post->account)->name);
    }

    public function test_model_without_attributes_throws(): void
    {
        $this->expectException(MissingRelationKey::class);

        RelationPaths::loadModel(new KeyPost, KeyPostRelations::account());
    }

    public function test_models_on_different_connections_hydrate_from_own_data(): void
    {
        $first = KeyPost::on(self::CONNECTION)->findOrFail(10);
        $second = KeyPost::on(self::OTHER_CONNECTION)->findOrFail(10);

        RelationPaths::load(new EloquentCollection([$first, $second]), KeyPostRelations::account());

        self::assertSame('A', self::present($first->account)->name);
        self::assertSame('Other A', self::present($second->account)->name);
    }

    public function test_load_missing_skips_already_loaded_relation(): void
    {
        $models = KeyPost::query()->orderBy('id')->get();
        RelationPaths::load($models, KeyPostRelations::account());

        DB::connection(self::CONNECTION)->enableQueryLog();

        $result = RelationPaths::loadMissing($models, KeyPostRelations::account());

        self::assertSame($models, $result);
        self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
    }

    public function test_load_missing_loads_only_nested_level(): void
    {
        $models = KeyPost::query()->orderBy('id')->get();
        RelationPaths::load($models, KeyPostRelations::account());
        $account = self::present(self::present($models->first())->account);

        DB::connection(self::CONNECTION)->enableQueryLog();

        RelationPaths::loadMissing($models, KeyPostRelations::account()->then(KeyAccountRelations::posts()));

        $log = DB::connection(self::CONNECTION)->getQueryLog();
        self::assertCount(1, $log);
        self::assertStringContainsString('key_posts', $log[0]['query']);
        self::assertSame($account, self::present($models->first())->account);
        self::assertSame([10, 11], self::present(self::present($models->first())->account)->posts->pluck('id')->sort()->values()->all());
    }

    public function test_load_missing_mixed_state_on_one_level(): void
    {
        $a = KeyPost::query()->findOrFail(10);
        $b = KeyPost::query()->findOrFail(12);
        RelationPaths::loadModel($a, KeyPostRelations::account());
        $accountOfA = $a->account;

        DB::connection(self::CONNECTION)->flushQueryLog();
        DB::connection(self::CONNECTION)->enableQueryLog();

        RelationPaths::loadMissing(
            new EloquentCollection([$a, $b]),
            KeyPostRelations::account()->then(KeyAccountRelations::posts()),
        );

        // One query per level: account for B, posts for both accounts together
        self::assertCount(2, DB::connection(self::CONNECTION)->getQueryLog());
        self::assertSame($accountOfA, $a->account);
        self::assertTrue(self::present($a->account)->relationLoaded('posts'));
        self::assertTrue(self::present($b->account)->relationLoaded('posts'));
        self::assertSame([10, 11], self::present($a->account)->posts->pluck('id')->sort()->values()->all());
        self::assertSame([12], self::present($b->account)->posts->pluck('id')->all());
    }

    public function test_load_missing_checks_keys_like_load(): void
    {
        $models = KeyPost::query()->select(['id'])->get();

        DB::connection(self::CONNECTION)->enableQueryLog();

        try {
            RelationPaths::loadMissing($models, KeyPostRelations::account());
            self::fail('Expected MissingRelationKey');
        } catch (MissingRelationKey $e) {
            self::assertSame('account_id', $e->column);
        }

        self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
    }

    public function test_load_missing_checks_path_even_if_loaded(): void
    {
        $post = KeyPost::query()->findOrFail(10);
        RelationPaths::loadModel($post, KeyPostRelations::account());

        DB::connection(self::CONNECTION)->enableQueryLog();

        try {
            RelationPaths::loadMissing(new EloquentCollection([$post]), BackendKeyPostRelations::account()); // @phpstan-ignore argument.type (intentional: a subclass-root path for a parent model)
            self::fail('Expected InvalidRelationPath');
        } catch (InvalidRelationPath) {
            // expected
        }

        self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
    }

    public function test_load_missing_skips_key_check_for_loaded_edge(): void
    {
        $post = KeyPost::query()->select(['id'])->findOrFail(10);
        $post->setRelation('account', new KeyAccount);

        DB::connection(self::CONNECTION)->enableQueryLog();

        $result = RelationPaths::loadModelMissing($post, KeyPostRelations::account());

        self::assertSame($post, $result);
        self::assertSame([], DB::connection(self::CONNECTION)->getQueryLog());
    }

    /**
     * The provider runs before the app boots: scalars only, the loads are built in the test.
     *
     * @return array<string, array{bool}>
     */
    public static function sharedPrefixOrders(): array
    {
        return [
            'nested first' => [true],
            'projection first' => [false],
        ];
    }

    #[DataProvider('sharedPrefixOrders')]
    public function test_load_missing_shared_prefix_is_order_independent(bool $nestedFirst): void
    {
        $nested = RelationLoad::of(KeyPostRelations::accountNameOnly()->then(KeyAccountRelations::posts()));
        $projection = RelationLoad::of(KeyPostRelations::accountNameOnly())->columns('id');
        $loads = $nestedFirst ? [$nested, $projection] : [$projection, $nested];

        $models = KeyPost::query()->orderBy('id')->get();

        DB::connection(self::CONNECTION)->enableQueryLog();

        RelationPaths::loadMissing($models, ...$loads);

        $accountQueries = array_filter(
            DB::connection(self::CONNECTION)->getQueryLog(),
            static fn (array $entry): bool => str_contains($entry['query'], 'from "key_accounts"'),
        );
        self::assertCount(1, $accountQueries);
        self::assertCount(2, DB::connection(self::CONNECTION)->getQueryLog());
        self::assertSame(['id'], array_keys(self::present(self::present($models->first())->accountNameOnly)->getAttributes()));
        self::assertSame([10, 11], self::present(self::present($models->first())->accountNameOnly)->posts->pluck('id')->sort()->values()->all());
    }

    public function test_load_missing_loads_relation_once_on_instance_reachable_by_two_paths(): void
    {
        $short = RelationLoad::of(KeyPostRelations::account());
        $long = RelationLoad::of(
            KeyPostRelations::account()
                ->then(KeyAccountRelations::posts())
                ->then(KeyPostRelations::account())
                ->then(KeyAccountRelations::posts()),
        );
        $comments = RelationLoad::of(KeyPostRelations::comments());

        // The order of the paths differs, the result and the query count are the same
        $orders = [[$comments, $short, $long], [$long, $short, $comments]];
        $counts = [];

        foreach ($orders as $loads) {
            $post = KeyPost::query()->findOrFail(10);
            $other = KeyPost::query()->findOrFail(12);
            $account = KeyAccount::query()->findOrFail(1);
            // The $post instance is reachable from the root and through account.posts of the other post
            $account->setRelation('posts', new EloquentCollection([$post]));
            $other->setRelation('account', $account);

            DB::connection(self::CONNECTION)->flushQueryLog();
            DB::connection(self::CONNECTION)->enableQueryLog();

            RelationPaths::loadMissing(new EloquentCollection([$post, $other]), ...$loads);

            $counts[] = count(DB::connection(self::CONNECTION)->getQueryLog());
            $postAccount = self::present($post->account);
            self::assertSame('A', $postAccount->name);
            self::assertTrue($postAccount->relationLoaded('posts'));
            $nested = $postAccount->posts->first();
            self::assertNotNull($nested);
            self::assertTrue($nested->relationLoaded('account'));
            self::assertTrue(self::present($nested->account)->relationLoaded('posts'));
            self::assertTrue($post->relationLoaded('comments'));
            self::assertTrue($other->relationLoaded('comments'));
        }

        // comments (both posts), account ($post), posts, then account and posts of the next levels: one query each
        self::assertSame([5, 5], $counts);
    }

    public function test_two_load_model_calls_reread_shared_relation(): void
    {
        $account = RelationLoad::of(KeyPostRelations::account());
        $posts = RelationLoad::of(KeyPostRelations::account()->then(KeyAccountRelations::posts()));

        $separate = KeyPost::query()->findOrFail(10);
        DB::connection(self::CONNECTION)->enableQueryLog();
        RelationPaths::loadModel($separate, $account);
        RelationPaths::loadModel($separate, $posts);
        // Laravel behaviour: account.posts rereads the account that is already loaded
        self::assertCount(3, DB::connection(self::CONNECTION)->getQueryLog());

        $single = KeyPost::query()->findOrFail(10);
        DB::connection(self::CONNECTION)->flushQueryLog();
        RelationPaths::loadModel($single, $account, $posts);
        self::assertCount(2, DB::connection(self::CONNECTION)->getQueryLog());
    }

    /**
     * @template T of object
     *
     * @param  T|null  $value
     * @return T
     */
    private static function present(?object $value): object
    {
        self::assertNotNull($value);

        return $value;
    }

    private function createSchema(string $connection): void
    {
        $schema = Schema::connection($connection);
        $schema->create('key_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        $schema->create('key_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->string('title');
        });
        $schema->create('key_comments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->string('body');
        });
    }
}
