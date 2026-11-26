<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * @template-covariant TRoot of Model
 */
final readonly class RelationLoad
{
    /**
     * @param  RelationPath<TRoot, Model>  $path
     * @param  list<string>  $columns
     */
    private function __construct(private RelationPath $path, private array $columns) {}

    /**
     * @template TLoadRoot of Model
     *
     * @param  RelationPath<TLoadRoot, Model>  $path
     * @return RelationLoad<TLoadRoot>
     */
    public static function of(RelationPath $path): self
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
     * @return RelationPath<TRoot, Model>
     */
    public function path(): RelationPath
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
}
