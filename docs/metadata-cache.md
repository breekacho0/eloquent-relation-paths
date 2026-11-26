# Relation metadata cache

`RelationPath::from()` / `then()`, `RelationLoads::compile()` and `whereHasPath()` check paths before SQL. These
checks need only a relation's metadata: its type, related model, normalized own `select` and, for the supported
types, its parent and related keys. `RelationMeta` holds exactly that metadata. The `Relation` object isn't cached.

The cache key is "actual model class + relation name", never the declared source or the path string. A subclass
that overrides a relation gets its own entry and can't hide behind its parent's.

## Layers

The cache has two layers.

1. **Process memo.** `RelationMetaCache::shared()` provides it, and `RelationResolver::shared()` uses it. Under
   PHP-FPM it lives for one request. In long-running processes (queue workers, schedulers, Octane-style servers)
   it lives until the process restarts. `new RelationResolver()` without arguments gets its own empty cache, handy
   in tests.
2. **Compiled file.** The default path is `bootstrap/cache/relation-paths.php`. It is `var_export` PHP, so OPcache
   can keep the array in shared memory. The package reads it once per process on first access. If the file is
   missing or lacks a key, the package builds the metadata live and fills the memo.

## Modes

- **Live (default).** `relation-paths.directories` is empty. The package doesn't read the compiled file, even a
  leftover one, and doesn't register the optimize hook. This suits development and applications that don't need the file.
- **Compiled.** `directories` is set. The provider points the cache at the compiled file and registers
  `relation-paths:cache` / `relation-paths:clear` with `optimize` / `optimize:clear`.

```php
// config/relation-paths.php
return [
    'directories' => [
        'Acme\\Blog\\Relations\\' => 'src/Relations',   // namespace prefix => directory
    ],
    'compiled' => null, // bootstrap/cache/relation-paths.php
];
```

Relative directories and a relative `compiled` path resolve against `base_path()`. Absolute paths, including
Windows drive and UNC paths, are used as is.

## Commands

### `relation-paths:cache`

The command removes the previous file, compiles everything in memory and writes the new file atomically, only on
success. With no directories configured, it fails immediately and leaves an existing file untouched. In the
cases below it fails with a non-zero exit code and a message naming the directory, class or `Class::method` at fault,
and leaves no file:

- a directory does not exist or contains no `*Relations.php` class;
- a relations class cannot be loaded, or has no public static factories;
- a factory requires parameters or does not return a `RelationSegment`;
- a segment fails on its declared source model.

Discovery rules:

- Only `*Relations.php` files directly inside each configured directory count, with no recursion.
- The class name is the namespace prefix plus the file name, so files must follow that layout.
- Every public static method declared in such a class, not inherited, is a factory. A public static helper that
  takes parameters or returns something else fails the build.
- Files outside this convention aren't discovered.

For each discovered factory, the file holds metadata for the declared source. It also holds metadata for
every subclass that appears as a source or related model of those segments. The command skips an
incompatible subclass override. The runtime rejects it the same way as without a file.

### `relation-paths:clear`

This command resets the memo of the current process and deletes the file. A missing file counts as success. A
file that can't be deleted is a failure (non-zero exit code). If another user built the cache (for example root),
remove it as that user.

The package registers both commands through `ServiceProvider::optimizes()` under the key `relation-paths`, so
`php artisan optimize` and `optimize:clear` run them when directories are configured.

## Staleness

The package does **not** compare the compiled file or the memo with your code at runtime. The file stores
a `fingerprint`, a SHA-1 of the `*Relations` classes, the models involved and their parents. Checking it on every
request would cost more than it saves, so it's informational only.

After you change a `*Relations` class or a model's relations, do this:

- Rebuild the file with `php artisan relation-paths:cache`, or delete it with `relation-paths:clear`.
- If OPcache runs with `opcache.validate_timestamps=0`, reload PHP-FPM after rebuilding in place.
- Restart long-running workers, because they keep the memo until they exit.

A stale file gives wrong keys or a wrong related model in the pre-SQL checks. It typically happens when
`bootstrap/cache` is copied between releases, a deploy skips the cache step or code is edited in place.

In a deploy script, run `relation-paths:cache` explicitly and let a failure fail the deploy. `optimize` is
convenient locally, but some Laravel 11 releases exit with code 0 even when a subtask fails, so don't rely on
its exit code in a deploy.

## Robustness

The package treats a missing file and a broken file differently.

- There is no separate `is_file()` check, because a file removed between the check and the `include` would be a
  race. A missing file means "live fallback", never a 500.
- A broken file throws `UnexpectedValueException` with the path and the hint to run `relation-paths:clear` and
  then `relation-paths:cache`. Broken means a parse error, a wrong format version, a missing fingerprint or
  relations, or a row with a missing or mistyped field.
- Every row has five required fields: `type`, `related`, `parentKey`, `childKey` and `columns`. `columns` is
  `null` or `list<string>`, and `null` means all columns.
