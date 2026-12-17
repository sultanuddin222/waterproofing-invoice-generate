<?php
/**
 * Copy this file to config.php and edit it if you want MySQL.
 * Without a config.php the app uses a SQLite file in /data (no setup needed).
 */
return [
    // 'sqlite' (default, zero setup) or 'mysql' (create the database in cPanel first)
    'db_driver'   => 'sqlite',
    'sqlite_path' => __DIR__ . '/data/app.sqlite',

    'mysql_host'  => 'localhost',
    'mysql_name'  => 'cpaneluser_invoices',
    'mysql_user'  => 'cpaneluser_invoices',
    'mysql_pass'  => '',

    'timezone'    => 'Asia/Karachi',
    'app_name'    => 'Quotation Maker',
];
