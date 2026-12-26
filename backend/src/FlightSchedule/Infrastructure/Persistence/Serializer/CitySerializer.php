<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Serializer;

use App\FlightSchedule\Domain\City\City;

final class CitySerializer
{
    /** @return array{id: string, name: string, zone: string} */
    public function serialize(City $city): array
    {
        return ['id' => $city->id, 'name' => $city->name, 'zone' => $city->zone];
    }

    /** @param array{id: string, name: string, zone: string} $row */
    public function deserialize(array $row): City
    {
        return new City($row['id'], $row['name'], $row['zone']);
    }
}
