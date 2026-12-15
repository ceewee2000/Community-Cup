<?php
// Local demo data (CLI): php tests/seed_demo.php
// On the website the super-admin can do the same with the "Demo-Daten anlegen" button.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/bootstrap.php';
echo 'Demo-Event angelegt (ID ' . create_demo_event() . ").\n";
