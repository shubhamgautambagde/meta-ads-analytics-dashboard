<?php
/* Copy to config.php in the project root (NOT in public/) for production MySQL,
   or use public/install.php once and then delete it. Never commit real secrets.
   Without config.php the app runs a labelled SQLite demo with SAMPLE data. */
return [
    'driver'   => 'mysql',
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'database' => 'meta_ads_analytics',
    'username' => 'CHANGE_ME',
    'password' => 'CHANGE_ME',
];
