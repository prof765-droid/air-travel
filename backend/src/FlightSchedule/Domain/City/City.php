<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\City;

final readonly class City
{
    public function __construct(
        public string $id,
        public string $name,
        public string $zone,
    ) {
    }
}
