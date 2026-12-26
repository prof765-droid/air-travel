<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\Exception;

use RuntimeException;

/**
 * Возникает при оптимистической блокировке.
 */
final class AirFlightVersionConflict extends RuntimeException
{
    public function __construct(string $id, int $expectedVersion)
    {
        parent::__construct(sprintf('Flight "%s" no longer has version %d.', $id, $expectedVersion));
    }
}
