<?php

declare(strict_types=1);

namespace App\FlightSchedule\UI\Http\Response;

use App\FlightSchedule\Domain\AirFlight\AirFlight;
use DateTimeZone;

final readonly class FlightResponse
{
    private function __construct(
        public string $flightId,
        public string $airline,
        public string $departureAt,
        public string $arrivalAt,
        public int $availableSeats,
        public int $priceFrom,
    ) {
    }

    public static function fromFlight(AirFlight $flight): self
    {
        return new self(
            flightId: $flight->id,
            airline: $flight->airline->name,
            departureAt: $flight->departure->setTimezone(new DateTimeZone($flight->from->zone))->format(DATE_RFC3339),
            arrivalAt: $flight->arrival()->setTimezone(new DateTimeZone($flight->to->zone))->format(DATE_RFC3339),
            availableSeats: $flight->availableSeats(),
            priceFrom: $flight->priceFrom()->usd,
        );
    }
}
