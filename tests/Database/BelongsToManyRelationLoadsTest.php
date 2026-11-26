<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Database;

use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\Tests\Concerns\InMemorySqlite;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BelongsToManyRelationLoadsTest extends TestCase
{
    use InMemorySqlite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useInMemorySqlite('v2_btm_relation_loads');

        Schema::create('key_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('key_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->string('title');
        });
        Schema::create('key_post_watchers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('account_id');
            $table->timestamps();
        });

        DB::table('key_accounts')->insert(['id' => 1, 'name' => 'shared']);
        DB::table('key_posts')->insert([
            ['id' => 10, 'account_id' => 1, 'title' => 'parent one'],
            ['id' => 11, 'account_id' => 1, 'title' => 'parent two'],
        ]);
        DB::table('key_post_watchers')->insert([
            ['id' => 1, 'post_id' => 10, 'account_id' => 1, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'],
            ['id' => 2, 'post_id' => 11, 'account_id' => 1, 'created_at' => '2026-01-02 00:00:00', 'updated_at' => '2026-01-02 00:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        try {
            $this->restoreInMemorySqlite();
        } finally {
            parent::tearDown();
        }
    }

    public function test_restricted_belongs_to_many_load_hydrates_shared_related_models_and_pivot(): void
    {
        $query = KeyPost::query()->select('id');
        $watchers = RelationPath::from(KeyPost::class, KeyPostRelations::watchers());
        $nestedPosts = $watchers->then(KeyAccountRelations::posts());
        $with = RelationLoads::forModel(KeyPost::class)->compile(
            $query,
            RelationLoad::of($watchers)->columns('id', 'name'),
            RelationLoad::of($nestedPosts)->columns('id', 'account_id', 'title'),
        );

        $parents = $query->with($with)->orderBy('id')->get();

        self::assertCount(2, $parents);
        foreach ($parents as $parent) {
            self::assertSame('shared', $parent->watchers->sole()->name);
            self::assertSame(['id', 'name'], array_keys($parent->watchers->sole()->getAttributes()));
            self::assertSame(['post_id', 'account_id', 'id', 'created_at', 'updated_at'], array_keys($parent->watchers->sole()->pivot->getAttributes()));
            self::assertSame(['parent one', 'parent two'], $parent->watchers->sole()->posts->pluck('title')->sort()->values()->all());
        }
    }
}
