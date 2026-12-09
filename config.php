<?php
/*
 * ADYPU Research Publications — Approval Workflow & Audit System
 * ---------------------------------------------------------------
 * Edit this file before going live.
 */
return [
    'app_name'    => 'ADYPU Research Publications',
    'app_tagline' => 'Approval Workflow & Audit System',
    'university'  => 'Ajeenkya D Y Patil University, Pune',

    // Database: 'sqlite' works out of the box (file in /data). For MySQL set 'mysql' and fill credentials.
    'db_driver'   => getenv('DB_DRIVER') ?: 'sqlite',
    'sqlite_path' => __DIR__ . '/data/research.sqlite',
    'mysql'       => ['host' => getenv('DB_HOST') ?: 'localhost', 'port' => (int)(getenv('DB_PORT') ?: 3306), 'dbname' => getenv('DB_NAME') ?: '', 'user' => getenv('DB_USER') ?: '', 'pass' => getenv('DB_PASS') ?: ''],

    'upload_dir'    => __DIR__ . '/uploads',
    'max_upload_mb' => 10,
    'allowed_ext'   => ['pdf', 'jpg', 'jpeg', 'png'],

    // Working days allowed at each approval level before an item is flagged OVERDUE (SLA).
    'sla_days' => [1 => 3, 2 => 3, 3 => 5, 4 => 5],

    // When faculty resubmit a returned item: true = go straight back to the level that returned it,
    // false = restart from Level 1 (School Research Head).
    'resume_at_returning_level' => true,

    // Demo data & demo logins (turn both OFF before go-live, then delete data/research.sqlite once).
    'seed_demo_data'   => getenv('DEMO_MODE') !== '0',
    'show_demo_logins' => getenv('DEMO_MODE') !== '0',
    'demo_password'    => 'Adypu@123',

    // Public research showcase (approved items only) at showcase.php — visible without login.
    'public_showcase' => true,

    'timezone' => 'Asia/Kolkata',
];
