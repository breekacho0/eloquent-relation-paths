<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Suite-level strict mode: enables Model::preventLazyLoading() for the whole test.
 * Laravel sets the per-model guard only when a query hydrates more than one row
 * (Eloquent\Builder::hydrate), so lazy loads on single-row reads are not caught
 * by this mode.
 * Call enableStrictLazyLoading() after parent::setUp() and
 * restoreStrictLazyLoading() from tearDown() (restore is idempotent).
 */
trait StrictLazyLoading
{
    private bool $lazyLoadingSnapshotCaptured = false;

    private bool $lazyLoadingSnapshot = false;

    protected function enableStrictLazyLoading(): void
    {
        $this->lazyLoadingSnapshot = Model::preventsLazyLoading();
        $this->lazyLoadingSnapshotCaptured = true;
        Model::preventLazyLoading(true);
    }

    protected function restoreStrictLazyLoading(): void
    {
        if (! $this->lazyLoadingSnapshotCaptured) {
            return;
        }

        $this->lazyLoadingSnapshotCaptured = false;
        Model::preventLazyLoading($this->lazyLoadingSnapshot);
    }
}
