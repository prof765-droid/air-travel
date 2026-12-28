<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AirFlight\ValueObject;

use DomainException;

final readonly class TicketPrice
{
    public function __construct(public int $usd)
    {
        if ($usd <= 0) {
            throw new DomainException('Цена билета должна быть больше нуля.');
        }
    }
}
