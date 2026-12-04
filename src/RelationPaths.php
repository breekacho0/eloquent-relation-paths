<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Breekacho0\RelationPaths\Support\ColumnList;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Enumerable;

/**
 * One typed entry point for loads and filters by relation paths. The root comes from the query (`with`, filters)
 * or from the models themselves (`load*`).
 */
final class RelationPaths
{
    /**
     * `template-type` keeps the loads out of template inference, so loads with parent and subclass roots can be mixed in one call.
     *
     * @template TQuery of Builder<covariant Model>
     *
     * @param  TQuery  $query
     * @param  RelationLoadable<template-type<TQuery, Builder, 'TModel'>>  ...$loads
     * @return TQuery
     */
    public static function with(Builder $query, RelationLoadable ...$loads): Builder
    {
        $rootColumns = ColumnList::names($query->getQuery()->columns ?? []);
        $query->with(RelationLoads::forModel($query->getModel()::class)->compileColumns($rootColumns, ...$loads));

        return $query;
    }

    /**
     * @template TQuery of Builder<covariant Model>
     *
     * @param  TQuery  $query
     * @param  RelationPathLike<template-type<TQuery, Builder, 'TModel'>, Model>  $path
     * @param  (Closure(Builder<covariant Model>): mixed)|null  $callback
     * @return TQuery
     */
    public static function whereHas(Builder $query, RelationPathLike $path, ?Closure $callback = null): Builder
    {
        RelationResolver::shared()->assertPathApplies($query->getModel()::class, $path);
        $query->whereHas($path->toString(), $callback);

        return $query;
    }

    /**
     * @template TQuery of Builder<covariant Model>
     *
     * @param  TQuery  $query
     * @param  RelationPathLike<template-type<TQuery, Builder, 'TModel'>, Model>  $path
     * @param  (Closure(Builder<covariant Model>): mixed)|null  $callback
     * @return TQuery
     */
    public static function orWhereHas(Builder $query, RelationPathLike $path, ?Closure $callback = null): Builder
    {
        RelationResolver::shared()->assertPathApplies($query->getModel()::class, $path);
        $query->orWhereHas($path->toString(), $callback);

        return $query;
    }

    /**
     * @template TQuery of Builder<covariant Model>
     *
     * @param  TQuery  $query
     * @param  RelationPathLike<template-type<TQuery, Builder, 'TModel'>, Model>  $path
     * @param  (Closure(Builder<covariant Model>): mixed)|null  $callback
     * @return TQuery
     */
    public static function whereDoesntHave(Builder $query, RelationPathLike $path, ?Closure $callback = null): Builder
    {
        RelationResolver::shared()->assertPathApplies($query->getModel()::class, $path);
        $query->whereDoesntHave($path->toString(), $callback);

        return $query;
    }

    /**
     * @template TQuery of Builder<covariant Model>
     *
     * @param  TQuery  $query
     * @param  RelationPathLike<template-type<TQuery, Builder, 'TModel'>, Model>  $path
     * @return TQuery
     */
    public static function has(Builder $query, RelationPathLike $path, string $operator = '>=', int $count = 1): Builder
    {
        RelationResolver::shared()->assertPathApplies($query->getModel()::class, $path);
        $query->has($path->toString(), $operator, $count);

        return $query;
    }

    /**
     * Loads relations onto models that are already loaded. Each model is checked by its own attributes, connection
     * object and class (`mysql` and `mysql::write` are different connections): all groups are checked first, and SQL runs only after that. A validation or compile error in any
     * group leaves the collection untouched; an SQL error in the second pass does not give that guarantee.
     *
     * @template TModels of EloquentCollection<array-key, covariant Model>
     *
     * @param  TModels  $models
     * @param  RelationLoadable<template-type<TModels, EloquentCollection, 'TModel'>>  ...$loads
     * @return TModels
     */
    public static function load(EloquentCollection $models, RelationLoadable ...$loads): EloquentCollection
    {
        self::run(self::prepare($models, array_values($loads)));

        return $models;
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  RelationLoadable<TModel>  ...$loads
     * @return TModel
     */
    public static function loadModel(Model $model, RelationLoadable ...$loads): Model
    {
        self::load(new EloquentCollection([$model]), ...$loads);

        return $model;
    }

    /**
     * Loads only what is missing, like `Collection::loadMissing()` in Laravel. Before any SQL, only the applicability
     * of each path to each root class is checked. Then each path is walked level by level: models without the
     * segment's relation get it through `load()` (keys and columns are checked there, per group), then the related
     * models follow. Explicit columns of any load apply to the segment where its path ends, on any path. A relation
     * that is already loaded is not read again. A key error can happen after the SQL of earlier paths and levels:
     * this is accepted.
     *
     * @template TModels of EloquentCollection<array-key, covariant Model>
     *
     * @param  TModels  $models
     * @param  RelationLoadable<template-type<TModels, EloquentCollection, 'TModel'>>  ...$loads
     * @return TModels
     */
    public static function loadMissing(EloquentCollection $models, RelationLoadable ...$loads): EloquentCollection
    {
        $resolver = RelationResolver::shared();
        $classes = [];

        foreach ($models as $model) {
            $classes[$model::class] = true;
        }

        $loads = array_map(static fn (RelationLoadable $loadable): RelationLoad => $loadable->toLoad(), array_values($loads));

        // Columns by path, as in compileColumns(): for a repeated path the last load wins
        $columnsByPrefix = [];

        foreach ($loads as $load) {
            foreach (array_keys($classes) as $class) {
                $resolver->assertPathApplies($class, $load->path());
            }

            $columnsByPrefix[$load->path()->toString()] = $load->selectedColumns();
        }

        foreach ($loads as $load) {
            self::loadMissingLevel(array_values($models->all()), $load->path()->segments(), 0, '', $columnsByPrefix);
        }

        return $models;
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  RelationLoadable<TModel>  ...$loads
     * @return TModel
     */
    public static function loadModelMissing(Model $model, RelationLoadable ...$loads): Model
    {
        self::loadMissing(new EloquentCollection([$model]), ...$loads);

        return $model;
    }

    /**
     * First pass: groups the models by class and connection object and compiles one map per group. The group's columns are
     * the intersection of its models' attributes, so a key that any model lacks fails the check before SQL. Models
     * with different attribute sets that all have the needed keys load in one query per relation. No SQL runs.
     *
     * @param  EloquentCollection<array-key, covariant Model>  $models
     * @param  list<RelationLoadable<never>>  $loads
     * @return list<array{EloquentCollection<array-key, Model>, array<string, Closure(Relation<*, *, *>): mixed>}>
     */
    private static function prepare(EloquentCollection $models, array $loads): array
    {
        $groups = [];
        $common = [];

        foreach ($models as $model) {
            $key = $model::class."\0".spl_object_id($model->getConnection());
            $columns = array_map(strval(...), array_keys($model->getAttributes()));

            $common[$key] = isset($groups[$key]) ? array_values(array_intersect($common[$key], $columns)) : $columns;
            $groups[$key][] = $model;
        }

        $maps = [];
        foreach ($common as $key => $columns) {
            sort($columns);
            $maps[$key] = RelationLoads::forModel($groups[$key][0]::class)->compileColumns($columns, ...$loads);
        }

        $prepared = [];
        foreach ($groups as $key => $group) {
            $prepared[] = [new EloquentCollection($group), $maps[$key]];
        }

        return $prepared;
    }

    /**
     * Second pass: runs SQL for the prepared groups.
     *
     * @param  list<array{EloquentCollection<array-key, Model>, array<string, Closure(Relation<*, *, *>): mixed>}>  $prepared
     */
    private static function run(array $prepared): void
    {
        foreach ($prepared as [$group, $map]) {
            $group->load($map);
        }
    }

    /**
     * One level of `loadMissing()`: loads the segment onto the models that lack it, then descends to the related models.
     *
     * @param  list<Model>  $models
     * @param  non-empty-list<RelationSegment<never, Model>>  $segments
     * @param  array<string, list<string>>  $columnsByPrefix  Explicit columns by the path where a load ends
     */
    private static function loadMissingLevel(array $models, array $segments, int $depth, string $parentPrefix, array $columnsByPrefix): void
    {
        $segment = $segments[$depth];
        $prefix = $parentPrefix === '' ? $segment->name() : $parentPrefix.'.'.$segment->name();
        $isLeaf = ! isset($segments[$depth + 1]);
        $missing = array_values(array_filter(
            $models,
            static fn (Model $model): bool => ! $model->relationLoaded($segment->name()),
        ));

        if ($missing !== []) {
            $load = RelationLoad::of($segment)->columns(...($columnsByPrefix[$prefix] ?? []));
            self::run(self::prepare(new EloquentCollection($missing), [$load]));
        }

        if ($isLeaf) {
            return;
        }

        $related = [];

        foreach ($models as $model) {
            $value = $model->getRelation($segment->name());

            foreach ($value instanceof Model ? [$value] : ($value instanceof Enumerable ? $value : []) as $item) {
                if ($item instanceof Model) {
                    $related[spl_object_id($item)] = $item;
                }
            }
        }

        if ($related !== []) {
            self::loadMissingLevel(array_values($related), $segments, $depth + 1, $prefix, $columnsByPrefix);
        }
    }
}
