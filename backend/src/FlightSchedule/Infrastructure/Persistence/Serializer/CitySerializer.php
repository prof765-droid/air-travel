<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Serializer;

use App\FlightSchedule\Domain\City\City;
use UnexpectedValueException;

final class CitySerializer
{
    /** @return array{id: string, name: string, zone: string} */
    public function serialize(City $city): array
    {
        return ['id' => $city->id, 'name' => $city->name, 'zone' => $city->zone];
    }

    /** @param array<string, mixed> $row */
    public function deserialize(array $row): City
    {
        if (!is_string($row['id'] ?? null) || !is_string($row['name'] ?? null) || !is_string($row['zone'] ?? null)) {
            throw new UnexpectedValueException('Expected a city ID, name and time zone.');
        }

        return new City($row['id'], $row['name'], $row['zone']);
    }
}
