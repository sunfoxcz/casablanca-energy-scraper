<?php

declare(strict_types=1);

use Sunfox\CasablancaIsScraper\CasablancaClient;

require_once __DIR__ . '/../vendor/autoload.php';

function createCasablancaClient(): CasablancaClient
{
    $email = getenv('CASABLANCA_EMAIL');
    $password = getenv('CASABLANCA_PASSWORD');

    if ($email === false || $email === '' || $password === false || $password === '') {
        $path = __DIR__ . '/../config.php';
        $config = is_file($path) ? require $path : [];
        if (is_array($config)) {
            $email = $config['login'] ?? null;
            $password = $config['password'] ?? null;
        }
    }

    if (!is_string($email) || $email === '' || !is_string($password) || $password === '') {
        fwrite(STDERR, "Set CASABLANCA_EMAIL and CASABLANCA_PASSWORD or supply login and password in config.php.\n");
        exit(1);
    }

    return new CasablancaClient($email, $password);
}
