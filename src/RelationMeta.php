<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Breekacho0\RelationPaths\Support\ColumnList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use UnexpectedValueException;

/**
 * Relation metadata for "actual class + name", needed by the checks that run before SQL; the Relation itself is not stored.
 *
 * @phpstan-type RelationMetaRow array{type: class-string<Relation<Model, Model, mixed>>, related: class-string<Model>, parentKey: string|null, childKey: string|null, columns: list<string>|null}
 */
final readonly class RelationMeta
{
    /**
     * @param  class-string<Relation<Model, Model, mixed>>  $type
     * @param  class-string<Model>  $related
     * @param  string|null  $parentKey  key on the parent side; null means a type without key checks
     * @param  string|null  $childKey  key on the related model side; null means a type without key checks
     * @param  list<string>|null  $columns  the relation's own select after `ColumnList::names()`; null means all columns
     */
    private function __construct(
        public string $type,
        public string $related,
        public ?string $parentKey,
        public ?string $childKey,
        public ?array $columns,
    ) {}

    /**
     * @param  Relation<Model, Model, mixed>  $relation
     */
    public static function fromRelation(Relation $relation): self
    {
        if ($relation instanceof BelongsTo) {
            $parentKey = $relation->getForeignKeyName();
            $childKey = $relation->getOwnerKeyName();
        } elseif ($relation instanceof HasOne || $relation instanceof HasMany) {
            $parentKey = $relation->getLocalKeyName();
            $childKey = $relation->getForeignKeyName();
        } elseif ($relation instanceof BelongsToMany && ! $relation instanceof MorphToMany) {
            $parentKey = $relation->getParentKeyName();
            $childKey = $relation->getRelatedKeyName();
        } else {
            $parentKey = null;
            $childKey = null;
        }

        return new self(
            $relation::class,
            $relation->getRelated()::class,
            $parentKey,
            $childKey,
            ColumnList::names($relation->getQuery()->getQuery()->columns ?? []),
        );
    }

    /**
     * A row of the compiled file: all five fields are required (`columns: null` is an explicit "all columns").
     *
     * @param  array<array-key, mixed>  $row
     */
    public static function fromArray(array $row): self
    {
        foreach (['type', 'related', 'parentKey', 'childKey', 'columns'] as $field) {
            if (! array_key_exists($field, $row)) {
                throw new UnexpectedValueException("missing field \"{$field}\"");
            }
        }

        ['type' => $type, 'related' => $related, 'parentKey' => $parentKey, 'childKey' => $childKey, 'columns' => $columns] = $row;

        if (! is_string($type) || ! is_a($type, Relation::class, true)) {
            throw new UnexpectedValueException('field "type" must be a Relation class');
        }

        if (! is_string($related) || ! is_a($related, Model::class, true)) {
            throw new UnexpectedValueException('field "related" must be a Model class');
        }

        if (($parentKey !== null && ! is_string($parentKey)) || ($childKey !== null && ! is_string($childKey))) {
            throw new UnexpectedValueException('fields "parentKey" and "childKey" must be string or null');
        }

        if ($columns !== null && (! is_array($columns) || ! array_is_list($columns) || array_filter($columns, is_string(...)) !== $columns)) {
            throw new UnexpectedValueException('field "columns" must be null or list<string>');
        }

        /** @var class-string<Relation<Model, Model, mixed>> $type */
        /** @var list<string>|null $columns */
        return new self($type, $related, $parentKey, $childKey, $columns);
    }

    /**
     * @return RelationMetaRow
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'related' => $this->related,
            'parentKey' => $this->parentKey,
            'childKey' => $this->childKey,
            'columns' => $this->columns,
        ];
    }
}
