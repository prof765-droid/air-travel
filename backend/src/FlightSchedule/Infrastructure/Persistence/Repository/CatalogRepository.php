<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Repository;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AirFlight\SalesRules;
use App\FlightSchedule\Domain\Airline\Airline;
use App\FlightSchedule\Domain\City\City;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AircraftModelSerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AirlineSerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\CitySerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\SalesRulesSerializer;
use Doctrine\DBAL\Connection;

final readonly class CatalogRepository
{
    public function __construct(
        private Connection $db,
        private CitySerializer $cities,
        private AirlineSerializer $airlines,
        private AircraftModelSerializer $models,
        private SalesRulesSerializer $rules,
    ) {
    }

    public function addCity(City $city): void
    {
        $this->db->insert('city', $this->cities->serialize($city));
    }

    public function addAirline(Airline $airline): void
    {
        $this->db->insert('airline', $this->airlines->serialize($airline));
    }

    public function addModel(AircraftModel $model): void
    {
        $data = $this->models->serialize($model);

        $this->db->transactional(static function (Connection $db) use ($data): void {
            $db->insert('aircraft_model', $data['model']);
            foreach ($data['capacities'] as $capacity) {
                $db->insert('capacity', $capacity);
            }
        });
    }

    public function addSalesRules(SalesRules $rules): void
    {
        $this->db->insert('sales_policy', ['id' => 1, ...$this->rules->serialize($rules)]);
    }
}
