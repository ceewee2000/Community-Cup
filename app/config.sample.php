<?php
// Copy to app/config.php and fill in. app/config.php is not in Git.
return [
    // All-Inkl: MySQL database from KAS (Datenbanken)
    'db_dsn'  => 'mysql:host=localhost;dbname=d0xxxxxx;charset=utf8mb4',
    'db_user' => 'd0xxxxxx',
    'db_pass' => '',

    // Local test without MySQL:
    // 'db_dsn' => 'sqlite:' . __DIR__ . '/../data/community-cup.sqlite',

    'site_name' => 'Community Cup',
];
