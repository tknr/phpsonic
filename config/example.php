<?php
return [
    'dsn' => 'sqlite:' . __DIR__ . '/../var/phpsonic.db',
    // 'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=phpsonic;charset=utf8mb4',
    'user' => 'phpsonic',
    'password' => '',
    'music' => '/srv/music',
    'accel' => false,
];
