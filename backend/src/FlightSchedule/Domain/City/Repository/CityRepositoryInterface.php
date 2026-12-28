<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\City\Repository;

use App\FlightSchedule\Domain\City\City;

interface CityRepositoryInterface
{
    public function add(City $city): void;

    /** @return array<string, City> Known cities indexed by ID. */
    public function findByIds(string ...$ids): array;

    /** @return list<City> Ordered by name and ID. */
    public function all(): array;
}
