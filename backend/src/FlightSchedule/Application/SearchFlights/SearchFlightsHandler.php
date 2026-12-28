<?php

declare(strict_types=1);

namespace App\FlightSchedule\Application\SearchFlights;

use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Repository\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\City\CityNotFound;
use App\FlightSchedule\Domain\City\Repository\CityRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

final readonly class SearchFlightsHandler
{
    public function __construct(
        private CityRepositoryInterface $cities,
        private AirFlightRepositoryInterface $flights,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param string $date Calendar date (YYYY-MM-DD) in the departure city
     *
     * @return list<AirFlight>
     *
     * @throws CityNotFound
     */
    public function handle(string $from, string $to, string $date, int $seats): array
    {
        $cities = $this->cities->findByIds($from, $to);
        $origin = $cities[$from] ?? throw new CityNotFound($from);
        $destination = $cities[$to] ?? throw new CityNotFound($to);

        $now = $this->clock->now();
        $start = new DateTimeImmutable($date, new DateTimeZone($origin->zone));
        // The next local midnight can be 23 or 25 hours away.
        $end = $start->modify('tomorrow');
        if ($end <= $now) {
            return [];
        }

        $candidates = $this->flights->findByRoute($origin, $destination, $start, $end);
        $matches = [];
        foreach ($candidates as $flight) {
            if ($flight->canOfferSeats($seats, $now)) {
                $matches[] = $flight;
            }
        }

        usort($matches, static fn (AirFlight $a, AirFlight $b): int => [$a->priceFrom()->usd, $a->departure, $a->id]
            <=> [$b->priceFrom()->usd, $b->departure, $b->id]);

        return $matches;
    }
}
