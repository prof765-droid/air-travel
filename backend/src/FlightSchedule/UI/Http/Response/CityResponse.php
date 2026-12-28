<?php

declare(strict_types=1);

namespace App\FlightSchedule\UI\Http\Response;

use App\FlightSchedule\Domain\City\City;

final readonly class CityResponse
{
    private function __construct(
        public string $id,
        public string $name,
    ) {
    }

    public static function fromCity(City $city): self
    {
        return new self($city->id, $city->name);
    }
}
