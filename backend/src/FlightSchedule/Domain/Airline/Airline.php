<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\Airline;

final readonly class Airline
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
