<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DatabaseCredentialsTest extends KernelTestCase
{
    private const string USER = 'dev:local+qa@site';
    private const string PASSWORD = 'p@ss:/?# &%40+$flight=1';

    #[WithEnvironmentVariable('AIR_DB_HOST', 'localhost')]
    #[WithEnvironmentVariable('AIR_DB_NAME', 'air')]
    #[WithEnvironmentVariable('AIR_DB_USER', self::USER)]
    #[WithEnvironmentVariable('AIR_DB_PASSWORD', self::PASSWORD)]
    public function testDoctrineKeepsSpecialCharactersInCredentials(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $params = $connection->getParams();
        self::assertSame(self::USER, $params['user'] ?? null);
        self::assertSame(self::PASSWORD, $params['password'] ?? null);
    }
}
