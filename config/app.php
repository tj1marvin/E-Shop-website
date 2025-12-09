<?php
return [
    'app_name' => 'E-Shop',
    'app_url' => 'http://localhost/E_Shop',
    'timezone' => 'UTC',
    'debug' => true,
    'session' => [
        'lifetime' => 120,
        'path' => '/',
        'domain' => '',
        'secure' => false,
        'httponly' => true
    ],
    'upload_path' => __DIR__ . '/../uploads',
    'allowed_file_types' => ['jpg', 'jpeg', 'png', 'gif'],
    'max_file_size' => 5242880, // 5MB
];