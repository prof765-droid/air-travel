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
        return self::getContainer()->get(Connection::class);
    }
}
