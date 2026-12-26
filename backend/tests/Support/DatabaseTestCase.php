<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class DatabaseTestCase extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $db = self::connection();
        if ($db->fetchOne('SELECT current_database()') !== 'air_test') {
            throw new LogicException('Database tests may only run on air_test.');
        }

        $db->executeStatement('TRUNCATE air_flight, capacity, aircraft_model, airline, city, sales_policy');
    }

    protected static function connection(): Connection
    {
        return self::service(Connection::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    protected static function service(string $type): object
    {
        $service = self::getContainer()->get($type);
        if (!$service instanceof $type) {
            self::fail(sprintf('Expected a service of type %s.', $type));
        }

        return $service;
    }
}
