<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Breekacho0\RelationPaths\Exceptions\MissingRelationKey;
use Breekacho0\RelationPaths\Exceptions\UnsupportedRelationType;
use Breekacho0\RelationPaths\Support\ColumnList;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * @template TRoot of Model
 */
final readonly class RelationLoads
{
    /**
     * @param  class-string<TRoot>  $rootModel
     */
    private function __construct(private string $rootModel) {}

    /**
     * @template TForModel of Model
     *
     * @param  class-string<TForModel>  $rootModel
     * @return RelationLoads<TForModel>
     */
    public static function forModel(string $rootModel): self
    {
        return new self($rootModel);
    }

    /**
     * @deprecated Use RelationPaths::with()
     *
     * @param  Builder<TRoot>  $query
     * @param  RelationLoadable<TRoot>  ...$loads
     * @return array<string, Closure(Relation<*, *, *>): mixed>
     */
    public function compile(Builder $query, RelationLoadable ...$loads): array
    {
        return $this->compileColumns(ColumnList::names($query->getQuery()->columns ?? []), ...$loads);
    }

    /**
     * The compile core, without a query. `null` means all root columns (`select *`): only the key
     * on the root side is not checked. `[]` means no root columns are known: a segment needs a root key that is not there.
     *
     * @param  list<string>|null  $rootColumns  Normalized root column names
     * @param  RelationLoadable<TRoot>  ...$loads
     * @return array<string, Closure(Relation<*, *, *>): mixed>
     */
    public function compileColumns(?array $rootColumns, RelationLoadable ...$loads): array
    {
        $loads = array_map(static fn (RelationLoadable $load): RelationLoad => $load->toLoad(), array_values($loads));

        $explicitNamesByPath = [];
        foreach ($loads as $load) {
            $path = $load->path();

            RelationResolver::shared()->assertRoot($this->rootModel, $path);

            $columns = $load->selectedColumns();
            // The source is chosen before normalization: explicit columns (including `*`) replace the relation's SELECT
            $explicitNamesByPath[$path->toString()] = $columns === [] ? false : ColumnList::names($columns);
        }

        $map = [];

        foreach ($loads as $load) {
            $path = $load->path()->toString();
            $this->validate($load->path(), $rootColumns, $explicitNamesByPath);

            $columns = $load->selectedColumns();
            $map[$path] = $columns === []
                ? static fn (Relation $relation): mixed => null
                : static function (Relation $relation) use ($columns): mixed {
                    if ($relation instanceof BelongsToMany) {
                        $model = $relation->getRelated();
                        $columns = array_map(static function (mixed $column) use ($model): mixed {
                            if (str_contains($column, '.') || $column === '*') {
                                return $column === '*' ? $model->qualifyColumn('*') : $column;
                            }

                            $parts = preg_split('/\\s+as\\s+/i', $column, 2);
                            if (! is_array($parts) || count($parts) !== 2) {
                                return $model->qualifyColumn($column);
                            }

                            return $model->qualifyColumn($parts[0]).' as '.$parts[1];
                        }, $columns);
                    }

                    return $relation->select($columns);
                };
        }

        return $map;
    }

    /**
     * @param  RelationPathLike<never, Model>  $path
     * @param  list<string>|null  $rootNames
     * @param  array<string, list<string>|null|false>  $explicitNamesByPath  false means there are no explicit columns
     */
    private function validate(RelationPathLike $path, ?array $rootNames, array $explicitNamesByPath): void
    {
        $resolver = RelationResolver::shared();
        $pathString = $path->toString();
        $currentModel = $this->rootModel;
        $prefix = '';
        $parentColumns = $rootNames;

        foreach ($path->segments() as $segment) {
            $name = $segment->name();
            $prefix = $prefix === '' ? $name : $prefix.'.'.$name;
            $meta = $resolver->meta($segment, $currentModel);
            $explicitNames = array_key_exists($prefix, $explicitNamesByPath) ? $explicitNamesByPath[$prefix] : false;
            $childColumns = $explicitNames !== false ? $explicitNames : $meta->columns;

            if ($parentColumns !== null || $childColumns !== null) {
                $this->checkKeys($pathString, $name, $meta, $parentColumns, $childColumns);
            }

            $currentModel = $meta->related;
            $parentColumns = $childColumns;
        }
    }

    /**
     * @param  list<string>|null  $parentColumns
     * @param  list<string>|null  $childColumns
     */
    private function checkKeys(string $path, string $segment, RelationMeta $meta, ?array $parentColumns, ?array $childColumns): void
    {
        $parentKey = $meta->parentKey;
        $childKey = $meta->childKey;

        if ($parentKey === null || $childKey === null) {
            throw new UnsupportedRelationType($path, $segment, $meta->type);
        }

        if ($parentColumns !== null && ! in_array($parentKey, $parentColumns, true)) {
            throw new MissingRelationKey($path, $parentKey, $segment);
        }

        if ($childColumns !== null && ! in_array($childKey, $childColumns, true)) {
            throw new MissingRelationKey($path, $childKey, $segment);
        }
    }
}
