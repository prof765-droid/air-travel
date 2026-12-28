<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Repository;

use App\FlightSchedule\Domain\City\City;
use App\FlightSchedule\Domain\City\Repository\CityRepositoryInterface;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\CitySerializer;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final readonly class CityRepository implements CityRepositoryInterface
{
    public function __construct(
        private Connection $db,
        private CitySerializer $serializer,
    ) {
    }

    public function add(City $city): void
    {
        $this->db->insert('city', $this->serializer->serialize($city));
    }

    public function findByIds(string ...$ids): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, name, zone FROM city WHERE id IN (?)',
            [$ids],
            [ArrayParameterType::STRING],
        );
        $cities = [];
        foreach ($rows as $row) {
            $city = $this->serializer->deserialize($row);
            $cities[$city->id] = $city;
        }

        return $cities;
    }

    public function all(): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT id, name, zone FROM city ORDER BY name, id');

        return array_map($this->serializer->deserialize(...), $rows);
    }
}
