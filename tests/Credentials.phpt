<?php

declare(strict_types=1);

use Sunfox\CasablancaEnergyScraper\Internal\Credentials;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

putenv('CASABLANCA_EMAIL');
putenv('CASABLANCA_PASSWORD');

$directory = sys_get_temp_dir() . '/casablanca-credentials-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$envFile = $directory . '/.env';

try {
    file_put_contents($envFile, <<<'ENV'
        CASABLANCA_EMAIL=file@example.invalid
        CASABLANCA_PASSWORD='test password # $literal'
        ENV);

    putenv('CASABLANCA_EMAIL=exported@example.invalid');
    $credentials = Credentials::fromDirectory($directory);
    Assert::same('exported@example.invalid', $credentials->email);
    Assert::same('test password # $literal', $credentials->password);
    Assert::false(getenv('CASABLANCA_PASSWORD'));

    file_put_contents($envFile, <<<'ENV'
        CASABLANCA_EMAIL=file@example.invalid
        CASABLANCA_PASSWORD='synthetic-unclosed-quote
        ENV);

    $failure = Assert::exception(
        fn() => Credentials::fromDirectory($directory),
        RuntimeException::class,
        'Could not load .env. Check its syntax, permissions and matching quotes.',
    );
    Assert::true($failure instanceof RuntimeException && $failure->getPrevious() === null);

    putenv('CASABLANCA_PASSWORD=exported-test-password');
    $credentials = Credentials::fromDirectory($directory);
    Assert::same('exported@example.invalid', $credentials->email);
    Assert::same('exported-test-password', $credentials->password);
} finally {
    unlink($envFile);
    rmdir($directory);
}
