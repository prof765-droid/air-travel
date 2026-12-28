<?php

declare(strict_types=1);

namespace App\FlightSchedule\Application\ListCities;

use App\FlightSchedule\Domain\City\City;
use App\FlightSchedule\Domain\City\Repository\CityRepositoryInterface;

final readonly class ListCitiesHandler
{
    public function __construct(private CityRepositoryInterface $cities)
    {
    }

    /** @return list<City> */
    public function handle(): array
    {
        return $this->cities->all();
    }
}
