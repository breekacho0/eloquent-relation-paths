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
     * and class: all groups are checked first, and SQL runs only after that. A validation or compile error in any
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
     * Loads only what is missing. The paths are merged into one prefix tree, so the order of arguments does not
     * matter. Each path is checked for applicability against every model class before any SQL, even if the relation is
     * already loaded. Models without the relation get the whole subtree below it in one `load()` (keys are checked only
     * for them). Models with the relation loaded skip the key check for that level, and their related models are
     * visited next. All checks of all groups pass before the first query: loaded relations are walked in memory, and
     * SQL is needed only for the groups.
     *
     * @template TModels of EloquentCollection<array-key, covariant Model>
     *
     * @param  TModels  $models
     * @param  RelationLoadable<template-type<TModels, EloquentCollection, 'TModel'>>  ...$loads
     * @return TModels
     */
    public static function loadMissing(EloquentCollection $models, RelationLoadable ...$loads): EloquentCollection
    {
        $root = new RelationLoadNode;
        $resolver = RelationResolver::shared();
        $classes = [];

        foreach ($models as $model) {
            $classes[$model::class] = true;
        }

        foreach ($loads as $loadable) {
            $load = $loadable->toLoad();
            $node = $root;

            foreach (array_keys($classes) as $class) {
                $resolver->assertPathApplies($class, $load->path());
            }

            foreach ($load->path()->segments() as $segment) {
                $node = $node->child($segment);
            }
            $node->load = $load;
        }

        $jobs = [];
        self::planMissing(array_values($models->all()), $root, 0, $jobs);

        $prepared = [];
        foreach ($jobs as [$jobModels, $jobLoads]) {
            array_push($prepared, ...self::prepare(new EloquentCollection($jobModels), $jobLoads));
        }

        self::run($prepared);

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
     * First pass: groups the models by class and connection and compiles one map per group. The group's columns are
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
            $key = $model::class."\0".$model->getConnection()->getName();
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
     * Walks the levels in memory and collects load jobs: the models without the node's relation, and the subtree below it.
     *
     * @param  list<Model>  $models
     * @param  list<array{list<Model>, list<RelationLoad<Model>>}>  $jobs
     */
    private static function planMissing(array $models, RelationLoadNode $parent, int $depth, array &$jobs): void
    {
        foreach ($parent->children as $name => $node) {
            $unloaded = [];
            $related = [];

            foreach ($models as $model) {
                if (! $model->relationLoaded($name)) {
                    $unloaded[] = $model;

                    continue;
                }

                $value = $model->getRelation($name);
                foreach ($value instanceof Model ? [$value] : ($value instanceof Enumerable ? $value : []) as $item) {
                    if ($item instanceof Model) {
                        $related[spl_object_id($item)] = $item;
                    }
                }
            }

            if ($unloaded !== []) {
                $jobs[] = [$unloaded, self::subtreeLoads($node, $depth)];
            }

            if ($related !== [] && $node->children !== []) {
                self::planMissing(array_values($related), $node, $depth + 1, $jobs);
            }
        }
    }

    /**
     * The loads of the node subtree, with paths from a model at depth `$depth` and with explicit column lists.
     *
     * @return list<RelationLoad<Model>>
     */
    private static function subtreeLoads(RelationLoadNode $node, int $depth): array
    {
        $loads = [];

        if ($node->load !== null) {
            // A load node sits at its own depth or deeper, so the slice always has at least one segment
            /** @var non-empty-list<RelationSegment<never, Model>> $segments */
            $segments = array_slice($node->segments, $depth);
            $path = RelationPath::fromSegments($segments);
            $loads[] = RelationLoad::of($path)->columns(...$node->load->selectedColumns());
        }

        foreach ($node->children as $child) {
            array_push($loads, ...self::subtreeLoads($child, $depth));
        }

        return $loads;
    }
}
