<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\Contract;

use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\Exception\AirFlightVersionConflict;
use DomainException;
use LogicException;
use OutOfBoundsException;

interface AirFlightRepositoryInterface
{
    /** @throws DomainException If the catalog model has a class without a price. */
    public function add(AirFlight $flight): void;

    /**
     * @throws OutOfBoundsException     if no flight has this ID
     * @throws AirFlightVersionConflict if the supplied version is stale
     */
    public function get(string $id, ?int $expectedVersion = null): AirFlight;

    /**
     * Saves changes from edit() and changeSalesRules(). The stored route, airline and duration stay the same.
     *
     * @throws LogicException           if the flight has not been added yet
     * @throws DomainException          if the catalog model has a class without a price
     * @throws AirFlightVersionConflict if the stored version has changed since the flight was read
     */
    public function save(AirFlight $flight): void;
}
