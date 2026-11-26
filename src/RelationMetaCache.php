<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Closure;
use ErrorException;
use Illuminate\Database\Eloquent\Model;
use ParseError;
use UnexpectedValueException;

/**
 * Relation metadata cache keyed by "actual class + name": a per-process memo on top of an optional
 * compiled file (`relation-paths:cache`). Without a file the metadata is built live.
 * Neither the file nor the memo checks that the sources are still current: after relations change, the file
 * is rebuilt or deleted, and long-running processes are restarted.
 *
 * @phpstan-import-type RelationMetaRow from RelationMeta
 *
 * @phpstan-type CompiledRelations array{version: int, fingerprint: string, relations: array<string, RelationMetaRow>}
 */
final class RelationMetaCache
{
    public const FORMAT_VERSION = 1;

    private static ?self $shared = null;

    /** @var array<string, RelationMeta> */
    private array $memo = [];

    /** @var array<string, array<array-key, mixed>>|null */
    private ?array $compiled = null;

    public function __construct(private ?string $compiledPath = null) {}

    /**
     * The process-wide cache used by `RelationResolver::shared()`.
     */
    public static function shared(): self
    {
        return self::$shared ??= new self;
    }

    /**
     * Sets the compiled file path (null means live only) and resets the memo.
     */
    public function useCompiledPath(?string $path): void
    {
        $this->compiledPath = $path;
        $this->flush();
    }

    public function compiledPath(): ?string
    {
        return $this->compiledPath;
    }

    /**
     * Fast memo path that avoids creating the build closure.
     */
    public function memoized(string $class, string $relation): ?RelationMeta
    {
        return $this->memo[$class.'::'.$relation] ?? null;
    }

    /**
     * @param  class-string<Model>  $class
     * @param  Closure(): RelationMeta  $build
     */
    public function get(string $class, string $relation, Closure $build): RelationMeta
    {
        $key = $class.'::'.$relation;

        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        $this->compiled ??= $this->loadCompiled();

        if (! array_key_exists($key, $this->compiled)) {
            return $this->memo[$key] = $build();
        }

        $row = $this->compiled[$key];

        if (! is_array($row)) {
            throw new UnexpectedValueException(self::invalidFile((string) $this->compiledPath, "row {$key}: expected array, got ".get_debug_type($row)));
        }

        try {
            return $this->memo[$key] = RelationMeta::fromArray($row);
        } catch (UnexpectedValueException $e) {
            throw new UnexpectedValueException(self::invalidFile((string) $this->compiledPath, "row {$key}: ".$e->getMessage()), 0, $e);
        }
    }

    /**
     * Resets the memo; the file is re-read on the next access.
     */
    public function flush(): void
    {
        $this->memo = [];
        $this->compiled = null;
    }

    /**
     * @param  array<string, RelationMeta>  $relations
     */
    public static function export(array $relations, string $fingerprint): string
    {
        ksort($relations);

        $payload = [
            'version' => self::FORMAT_VERSION,
            'fingerprint' => $fingerprint,
            'relations' => array_map(static fn (RelationMeta $meta): array => $meta->toArray(), $relations),
        ];

        return '<?php return '.var_export($payload, true).';'.PHP_EOL;
    }

    /**
     * There is no separate `is_file()`: a file deleted between the check and the read (a process manager or
     * a clear command running during a request) is indistinguishable from a missing one, which gives a live
     * fallback rather than a 500. An existing but corrupted file throws an exception with a hint about
     * the commands to run.
     *
     * @return CompiledRelations|null null means there is no file
     */
    public static function read(string $path): ?array
    {
        try {
            $payload = @include $path;
        } catch (ParseError $e) {
            throw new UnexpectedValueException(self::invalidFile($path, 'parse error: '.$e->getMessage()), 0, $e);
        } catch (ErrorException $e) {
            // An error handler that ignores `@` turns the include warning into an exception
            if (! file_exists($path)) {
                return null;
            }

            throw new UnexpectedValueException(self::invalidFile($path, $e->getMessage()), 0, $e);
        }

        if ($payload === false && ! file_exists($path)) {
            return null;
        }

        if (! is_array($payload)) {
            throw new UnexpectedValueException(self::invalidFile($path, 'not an array'));
        }

        if (($payload['version'] ?? null) !== self::FORMAT_VERSION) {
            throw new UnexpectedValueException(self::invalidFile($path, 'unsupported format version, expected '.self::FORMAT_VERSION));
        }

        if (! is_string($payload['fingerprint'] ?? null) || ! is_array($payload['relations'] ?? null)) {
            throw new UnexpectedValueException(self::invalidFile($path, 'missing fingerprint or relations'));
        }

        /** @var CompiledRelations $payload */
        return $payload;
    }

    public static function invalidFile(string $path, string $reason): string
    {
        return "Invalid compiled relation metadata file [{$path}] ({$reason}); run relation-paths:clear, then relation-paths:cache.";
    }

    /**
     * The rows are untrusted: the type of each one is checked in get().
     *
     * @return array<string, mixed>
     */
    private function loadCompiled(): array
    {
        if ($this->compiledPath === null) {
            return [];
        }

        return self::read($this->compiledPath)['relations'] ?? [];
    }
}
