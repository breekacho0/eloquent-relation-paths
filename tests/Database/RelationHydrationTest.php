<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Database;

use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\Tests\Concerns\InMemorySqlite;
use Breekacho0\RelationPaths\Tests\Concerns\StrictLazyLoading;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RelationHydrationTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableStrictLazyLoading();

        $this->useInMemorySqlite('relation_hydration');

        Schema::create('key_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('key_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->string('title');
        });

        DB::table('key_accounts')->insert([['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']]);
        DB::table('key_posts')->insert([
            ['id' => 10, 'account_id' => 1, 'title' => 'p10'],
            ['id' => 11, 'account_id' => 1, 'title' => 'p11'],
            ['id' => 12, 'account_id' => 2, 'title' => 'p12'],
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

    public function test_nested_relations_hydrate_with_explicit_keys(): void
    {
        $query = KeyPost::query()->select('id', 'account_id');
        $with = RelationLoads::forModel(KeyPost::class)->compile(
            $query,
            RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::account()))->columns('id', 'name'),
            RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::account())->then(KeyAccountRelations::posts()))
                ->columns('id', 'account_id', 'title'),
        );

        $post = $query->with($with)->orderBy('id')->firstOrFail();

        $account = $post->account;
        self::assertNotNull($account);
        self::assertSame('A', $account->name);
        self::assertSame(['id', 'name'], array_keys($account->getAttributes()));
        self::assertSame(['p10', 'p11'], $account->posts->pluck('title')->sort()->values()->all());
        $firstPost = $account->posts->first();
        self::assertNotNull($firstPost);
        self::assertSame(['id', 'account_id', 'title'], array_keys($firstPost->getAttributes()));
    }
}
