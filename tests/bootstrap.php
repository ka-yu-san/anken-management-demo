<?php

require dirname(__DIR__).'/vendor/autoload.php';

// Pin test settings before Laravel boots, even if local environment variables exist.
if (is_file(dirname(__DIR__).'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Clear the candidate configuration cache before testing.');
}

foreach ([
    'APP_ENV' => 'testing',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_CONFIG_CACHE' => dirname(__DIR__).'/bootstrap/cache/config.php',
    'APP_LOCALE' => 'ja',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'DB_URL' => '',
    'SESSION_DRIVER' => 'array',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
] as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
}
