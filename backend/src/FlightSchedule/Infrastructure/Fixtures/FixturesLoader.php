<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Fixtures;

use App\FlightSchedule\Domain\Contract\AirFlightRepositoryInterface;
use App\FlightSchedule\Infrastructure\Persistence\Repository\CatalogRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final readonly class FixturesLoader
{
    public function __construct(
        private Connection $db,
        private CatalogRepository $catalog,
        private AirFlightRepositoryInterface $flights,
        private FixturesGenerator $generator,
        private FixturesData $data,
    ) {
    }

    public function reload(DateTimeImmutable $now): int
    {
        return $this->db->transactional(function (Connection $db) use ($now): int {
            $db->executeStatement('TRUNCATE air_flight, capacity, aircraft_model, airline, city, sales_policy');

            foreach ($this->data->cities as $city) {
                $this->catalog->addCity($city);
            }
            foreach ($this->data->carriers as $carrier) {
                $this->catalog->addAirline($carrier['airline']);
                $this->catalog->addModel($carrier['model']);
            }
            $this->catalog->addSalesRules($this->data->rules);

            $count = 0;
            foreach ($this->generator->generate($now, $this->data) as $flight) {
                $this->flights->add($flight);
                ++$count;
            }

            return $count;
        });
    }
}
