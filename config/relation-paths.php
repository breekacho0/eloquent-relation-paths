<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Relation directories
    |--------------------------------------------------------------------------
    |
    | Directories with `*Relations.php` segment classes that `relation-paths:cache`
    | compiles into one file. Maps a namespace prefix to a directory, absolute or
    | relative to base_path(), for example:
    |
    |     'Acme\\Blog\\Relations\\' => 'src/Relations',
    |
    | With no directories, the cache command refuses to run and the optimize hook
    | is not registered; relations are then resolved live.
    |
    */

    'directories' => [],

    /*
    |--------------------------------------------------------------------------
    | Compiled file
    |--------------------------------------------------------------------------
    |
    | Path of the compiled metadata file, absolute or relative to base_path().
    | Leave null to use bootstrap/cache/relation-paths.php.
    |
    */

    'compiled' => null,

];
