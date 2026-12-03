<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * @template-contravariant TRoot of Model
 *
 * @implements RelationLoadable<TRoot>
 */
final readonly class RelationLoad implements RelationLoadable
{
    /**
     * @param  RelationPathLike<TRoot, Model>  $path
     * @param  list<string>  $columns
     */
    private function __construct(private RelationPathLike $path, private array $columns) {}

    /**
     * @template TLoadRoot of Model
     *
     * @param  RelationPathLike<TLoadRoot, Model>  $path
     * @return RelationLoad<TLoadRoot>
     */
    public static function of(RelationPathLike $path): self
    {
        return new self($path, []);
    }

    /**
     * Calling it with no arguments sets no explicit restriction: the relation's own select applies, if it has one.
     *
     * @return RelationLoad<TRoot>
     */
    public function columns(string ...$columns): self
    {
        return new self($this->path, array_values($columns));
    }

    /**
     * @return RelationPathLike<TRoot, Model>
     */
    public function path(): RelationPathLike
    {
        return $this->path;
    }

    /**
     * @return list<string>
     */
    public function selectedColumns(): array
    {
        return $this->columns;
    }

    /**
     * @return RelationLoad<TRoot>
     */
    public function toLoad(): self
    {
        return $this;
    }
}
