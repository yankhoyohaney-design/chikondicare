<?php
/**
 * Copy this file to config/config.php and fill in your local values.
 * Each member keeps their own config/config.php.
 */
return [
    'app' => [
        'name'     => 'ChikondiCare',
        'timezone' => 'Africa/Blantyre',
        'debug'    => true,
    ],

    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'chikondicare',
        'user'     => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],

    'security' => [
        // FR-AUTH-006: log out after this many seconds of inactivity
        'session_timeout' => 900,   // 15 minutes
        'password_min_length' => 8,
        // Lock an account for lockout_minutes after this many wrong passwords in a row
        'max_failed_logins' => 5,
        'lockout_minutes'   => 15,
    ],
];
