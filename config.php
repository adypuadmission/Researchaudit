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
    'mysql'       => ['ssl' => getenv('DB_SSL') === '1', 'host' => getenv('DB_HOST') ?: 'localhost', 'port' => (int)(getenv('DB_PORT') ?: 3306), 'dbname' => getenv('DB_NAME') ?: '', 'user' => getenv('DB_USER') ?: '', 'pass' => getenv('DB_PASS') ?: ''],

    'upload_dir'    => __DIR__ . '/uploads',
    // Keep proof files inside the database (needed on hosts whose disk is wiped on restart, e.g. Render free).
    'files_in_db'   => getenv('FILES_IN_DB') !== false ? getenv('FILES_IN_DB') === '1' : (getenv('DB_DRIVER') === 'mysql'),
    'max_upload_mb' => (int)(getenv('MAX_UPLOAD_MB') ?: 5),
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
    // Initial password for the base role accounts on a clean install (set ADMIN_PASSWORD on the host).
    'initial_password' => getenv('ADMIN_PASSWORD') ?: null,
    'admin_email'      => getenv('ADMIN_EMAIL') ?: null,   // login of the administrator account
    'account_domain'   => getenv('ACCOUNT_DOMAIN') ?: (getenv('DEMO_MODE') === '0' ? 'adypu.edu.in' : 'adypu.demo'),

    // Public research showcase (approved items only) at showcase.php — visible without login.
    'public_showcase' => true,

    'timezone' => 'Asia/Kolkata',
];
