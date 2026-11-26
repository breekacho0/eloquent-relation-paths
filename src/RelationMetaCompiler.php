<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Breekacho0\RelationPaths\Exceptions\InvalidRelationPath;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;
use RuntimeException;
use Throwable;

/**
 * Collects the metadata of all segments for the compiled file: on the declared source
 * and on each of its subclasses among the sources and related models. Any discovery error
 * or segment error on the declared source aborts the build (`RuntimeException` with `Class::method`);
 * an incompatible override on a subclass is skipped, because at runtime it is rejected in the same way as without a file.
 */
final class RelationMetaCompiler
{
    /**
     * The `*Relations.php` classes of the directory; an empty or missing directory and a class that cannot be loaded are errors.
     *
     * @return list<class-string>
     */
    public static function discover(string $directory, string $namespace): array
    {
        if (! is_dir($directory)) {
            throw new RuntimeException("Relations directory [{$directory}] does not exist.");
        }

        $files = glob($directory.'/*Relations.php') ?: [];
        if ($files === []) {
            throw new RuntimeException("Relations directory [{$directory}] contains no *Relations.php classes.");
        }

        sort($files);
        $classes = [];

        foreach ($files as $file) {
            $class = $namespace.basename($file, '.php');
            if (! class_exists($class)) {
                throw new RuntimeException("Relations class [{$class}] from [{$file}] is not loadable.");
            }

            $classes[] = $class;
        }

        return $classes;
    }

    /**
     * Public static factories without parameters, declared in the `*Relations` classes themselves, keyed by `Class::method`.
     *
     * @param  list<class-string>  $relationClasses
     * @return array<string, RelationSegment<Model, Model>>
     */
    public static function segmentsOf(array $relationClasses): array
    {
        $segments = [];

        foreach ($relationClasses as $class) {
            $found = 0;

            foreach ((new ReflectionClass($class))->getMethods() as $method) {
                if (! $method->isPublic() || ! $method->isStatic() || $method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                $label = $class.'::'.$method->getName();
                if ($method->getNumberOfRequiredParameters() > 0) {
                    throw new RuntimeException("{$label}: segment factory must not require parameters.");
                }

                try {
                    $segment = $method->invoke(null);
                } catch (Throwable $e) {
                    throw new RuntimeException("{$label}: {$e->getMessage()}", 0, $e);
                }

                if (! $segment instanceof RelationSegment) {
                    throw new RuntimeException("{$label}: segment factory must return ".RelationSegment::class.'.');
                }

                $segments[$label] = $segment;
                $found++;
            }

            if ($found === 0) {
                throw new RuntimeException("Relations class [{$class}] has no public static segment factories.");
            }
        }

        return $segments;
    }

    /**
     * The build happens entirely in memory; writing the file is the caller's concern and only after success.
     *
     * @param  array<array-key, RelationSegment<Model, Model>>  $segments  string key is the `Class::method` label used in errors
     * @param  list<class-string>  $definitionClasses  classes whose files are additionally part of the fingerprint (`*Relations`)
     * @return array{fingerprint: string, relations: array<string, RelationMeta>}
     */
    public function compile(array $segments, array $definitionClasses = []): array
    {
        $resolver = new RelationResolver(new RelationMetaCache);
        $models = [];

        foreach ($segments as $key => $segment) {
            $models[$segment->source()] = true;
            $models[$this->guard($key, $segment, static fn (): string => $resolver->resolve($segment, new ($segment->source())))] = true;
        }

        $relations = [];
        foreach ($segments as $key => $segment) {
            foreach (array_keys($models) as $model) {
                if (! is_a($model, $segment->source(), true)) {
                    continue;
                }

                if ($model === $segment->source()) {
                    $relations[$model.'::'.$segment->name()] = $this->guard($key, $segment, static fn (): RelationMeta => $resolver->meta($segment, $model));

                    continue;
                }

                try {
                    $relations[$model.'::'.$segment->name()] = $resolver->meta($segment, $model);
                } catch (InvalidRelationPath) {
                    // Incompatible override on a subclass: runtime will reject it in the same way.
                }
            }
        }

        ksort($relations);

        return [
            'fingerprint' => $this->fingerprint([...array_keys($models), ...$definitionClasses]),
            'relations' => $relations,
        ];
    }

    /**
     * @template T
     *
     * @param  RelationSegment<Model, Model>  $segment
     * @param  callable(): T  $build
     * @return T
     */
    private function guard(int|string $key, RelationSegment $segment, callable $build): mixed
    {
        try {
            return $build();
        } catch (Throwable $e) {
            $label = is_string($key) ? $key : $segment->source().'::'.$segment->name();

            throw new RuntimeException("{$label}: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * @param  list<class-string>  $classes
     */
    private function fingerprint(array $classes): string
    {
        $files = [];

        foreach ($classes as $class) {
            for ($reflection = new ReflectionClass($class); $reflection !== false && $reflection->getName() !== Model::class; $reflection = $reflection->getParentClass()) {
                $file = $reflection->getFileName();
                if ($file !== false) {
                    $files[$reflection->getName()] = $file;
                }
            }
        }

        ksort($files);

        $hashes = '';
        foreach ($files as $class => $file) {
            $hashes .= $class."\0".sha1_file($file)."\n";
        }

        return sha1($hashes);
    }
}
