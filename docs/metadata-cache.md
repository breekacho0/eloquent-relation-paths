# Relation metadata cache

The checks that run before SQL (`RelationPath::from()` / `then()`, `RelationLoads::compile()`, `whereHasPath()`)
need only metadata about a relation: its type, the related model, the parent and related keys (for the supported
types) and the relation's own `select`, normalised. `RelationMeta` holds exactly that. The `Relation` object itself
is never cached.

The key is "actual model class + relation name", never the declared source or the path string. A subclass that
overrides a relation therefore gets its own entry and cannot hide behind its parent's.

## Layers

1. **Process memo.** `RelationMetaCache::shared()`, used by `RelationResolver::shared()`. Under PHP-FPM it lives for
   one request; in long-running processes (queue workers, schedulers, Octane-style servers) until the process
   restarts. `new RelationResolver()` without arguments gets its own empty cache, which is handy in tests.
2. **Compiled file.** `bootstrap/cache/relation-paths.php` by default, written as `var_export` PHP so that OPcache
   can keep the array in shared memory. It is read once per process on first access. A missing file, or a key that
   is not in the file, falls back to building metadata live and filling the memo.

## Modes

- **Live (default).** `relation-paths.directories` is empty: the compiled file is not read (even a leftover one),
  and the optimize hook is not registered. Fine for development and for applications that do not need the file.
- **Compiled.** `directories` is set: the provider points the cache at the compiled file and registers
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

Relative directories and a relative `compiled` path are resolved against `base_path()`; absolute paths (including Windows drive and UNC paths) are
used as they are.

## Commands

### `relation-paths:cache`

Removes the previous file, compiles everything in memory and writes the new file atomically, only on success.
With no directories configured it fails immediately and leaves an existing file untouched. In the cases below it
fails with a non-zero exit code and a message naming the directory, class or `Class::method` at fault, leaving no file:

- a directory does not exist or contains no `*Relations.php` class;
- a relations class cannot be loaded, or has no public static factories;
- a factory requires parameters or does not return a `RelationSegment`;
- a segment fails on its declared source model.

Discovery rules: only `*Relations.php` files directly inside each configured directory are considered (it is not
recursive); the class name is the namespace prefix plus the file name, so the files must follow that layout. Every
public static method declared in such a class (not inherited) is treated as a factory, so a public static helper
with parameters, or one that returns something else, fails the build. Files outside this convention are not
discovered.

What is compiled: every public static factory declared in the `*Relations.php` classes of the configured
directories, for the declared source and for every subclass among the sources and related models of those
segments. An override on a subclass that is incompatible with the segment is skipped; it is rejected at runtime in
the same way as without a file.

### `relation-paths:clear`

Resets the memo of the current process and deletes the file. No file is a success; a file that cannot be deleted is
a failure (non-zero exit code). If a cache was built as another user (for example root), remove it as that user.

Both commands are registered through `ServiceProvider::optimizes()` under the key `relation-paths`, so
`php artisan optimize` and `optimize:clear` run them when directories are configured.

## Staleness

The compiled file is **not** compared with your code at runtime, and neither is the process memo. The file stores a
`fingerprint` (a SHA-1 of the `*Relations` classes, the models involved and their parent classes), but checking it
on every request would cost more than it saves, so it is informational only.

Therefore, after you change a `*Relations` class or a model's relations:

- rebuild the file with `php artisan relation-paths:cache`, or delete it with `relation-paths:clear`;
- if OPcache runs with `opcache.validate_timestamps=0`, reload PHP-FPM after rebuilding in place;
- restart long-running workers, because they keep the memo until they exit.

A stale file leads to wrong keys or a wrong related model in the pre-SQL checks. It typically happens when
`bootstrap/cache` is copied between releases, the cache step is skipped in a deploy, or code is edited in place.

In a deploy script, run `relation-paths:cache` explicitly and let a failure fail the deploy; `optimize` is
convenient locally, but some Laravel 11 releases exit with code 0 even when a subtask fails, so do not rely on its
exit code in a deploy.

## Robustness

- There is no separate `is_file()` check. A file removed between a check and the `include` would be a race, so a
  missing file simply means "live fallback", never a 500.
- An existing but broken file (parse error, wrong format version, missing fingerprint or relations, a row with a
  missing or mistyped field) throws `UnexpectedValueException` with the path and the hint to run
  `relation-paths:clear` and then `relation-paths:cache`.
- Every row has five required fields: `type`, `related`, `parentKey`, `childKey`, `columns` (`null` or
  `list<string>`; `null` means all columns).
