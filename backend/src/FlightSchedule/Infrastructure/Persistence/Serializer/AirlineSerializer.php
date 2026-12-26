<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Serializer;

use App\FlightSchedule\Domain\Airline\Airline;

final class AirlineSerializer
{
    /** @return array{id: string, name: string} */
    public function serialize(Airline $airline): array
    {
        return ['id' => $airline->id, 'name' => $airline->name];
    }

    /** @param array{id: string, name: string} $row */
    public function deserialize(array $row): Airline
    {
        return new Airline($row['id'], $row['name']);
    }
}
