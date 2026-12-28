<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AirFlight\Repository;

use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\City\City;
use DateTimeImmutable;
use DomainException;
use OutOfBoundsException;

interface AirFlightRepositoryInterface
{
    /** @throws DomainException If the catalog model has a class without a price. */
    public function add(AirFlight $flight): void;

    /** @throws OutOfBoundsException if no flight has this ID */
    public function get(string $id): AirFlight;

    /** @return list<AirFlight> Departures from start (inclusive) to end (exclusive), regardless of sales. */
    public function findByRoute(City $from, City $to, DateTimeImmutable $start, DateTimeImmutable $end): array;

    /**
     * Saves changes from edit() and changeSalesRules(). The stored route, airline and duration stay the same.
     *
     * @throws OutOfBoundsException if no flight has this ID
     * @throws DomainException      if the catalog model has a class without a price
     */
    public function save(AirFlight $flight): void;
}
