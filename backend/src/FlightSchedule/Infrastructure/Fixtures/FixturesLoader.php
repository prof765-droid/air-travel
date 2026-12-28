<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Fixtures;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AirFlight\Repository\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\AirFlight\ValueObject\SalesRules;
use App\FlightSchedule\Domain\Airline\Airline;
use App\FlightSchedule\Domain\City\Repository\CityRepositoryInterface;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AircraftModelSerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AirlineSerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\SalesRulesSerializer;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final readonly class FixturesLoader
{
    public function __construct(
        private Connection $db,
        private CityRepositoryInterface $cities,
        private AirFlightRepositoryInterface $flights,
        private AirlineSerializer $airlineSerializer,
        private AircraftModelSerializer $modelSerializer,
        private SalesRulesSerializer $rulesSerializer,
        private FixturesGenerator $generator,
        private FixturesData $data,
    ) {
    }

    public function reload(DateTimeImmutable $now): int
    {
        return $this->db->transactional(function (Connection $db) use ($now): int {
            $db->executeStatement('TRUNCATE air_flight, capacity, aircraft_model, airline, city, sales_policy');

            foreach ($this->data->cities as $city) {
                $this->cities->add($city);
            }
            foreach ($this->data->carriers as $carrier) {
                $this->addAirline($carrier['airline']);
                $this->addModel($carrier['model']);
            }
            $this->addSalesRules($this->data->rules);

            $count = 0;
            foreach ($this->generator->generate($now, $this->data) as $flight) {
                $this->flights->add($flight);
                ++$count;
            }

            return $count;
        });
    }

    public function addAirline(Airline $airline): void
    {
        $this->db->insert('airline', $this->airlineSerializer->serialize($airline));
    }

    public function addModel(AircraftModel $model): void
    {
        $rows = $this->modelSerializer->serialize($model);

        $this->db->transactional(static function (Connection $db) use ($rows): void {
            $db->insert('aircraft_model', $rows['model']);
            foreach ($rows['capacities'] as $capacity) {
                $db->insert('capacity', $capacity);
            }
        });
    }

    public function addSalesRules(SalesRules $rules): void
    {
        $this->db->insert('sales_policy', ['id' => 1, ...$this->rulesSerializer->serialize($rules)]);
    }
}
