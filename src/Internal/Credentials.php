<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\Internal;

use RuntimeException;
use SensitiveParameter;
use Symfony\Component\Dotenv\Dotenv;
use Throwable;

/** @internal */
final readonly class Credentials
{
    private function __construct(
        #[SensitiveParameter]
        public string $email,
        #[SensitiveParameter]
        public string $password,
    ) {}

    public static function fromDirectory(string $directory): self
    {
        $email = getenv('CASABLANCA_EMAIL');
        $password = getenv('CASABLANCA_PASSWORD');
        $envFile = $directory . '/.env';
        if (($email === false || $password === false) && file_exists($envFile)) {
            try {
                $contents = @file_get_contents($envFile);
                if ($contents === false) {
                    throw new RuntimeException();
                }

                $values = new Dotenv()->parse($contents, $envFile);
            } catch (Throwable) {
                throw new RuntimeException('Could not load .env. Check its syntax, permissions and matching quotes.');
            }

            $email = $email === false ? ($values['CASABLANCA_EMAIL'] ?? false) : $email;
            $password = $password === false ? ($values['CASABLANCA_PASSWORD'] ?? false) : $password;
        }

        if (!is_string($email) || $email === '' || !is_string($password) || $password === '') {
            throw new RuntimeException('Set CASABLANCA_EMAIL and CASABLANCA_PASSWORD in the environment or .env file.');
        }

        return new self($email, $password);
    }
}
