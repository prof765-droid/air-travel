<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AirFlight;

use DomainException;

final readonly class Money
{
    public function __construct(public int $usd)
    {
        if ($usd <= 0) {
            throw new DomainException('Цена билета должна быть больше нуля.');
        }
    }
}
