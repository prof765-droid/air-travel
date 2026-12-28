<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Fixtures;

use App\FlightSchedule\Domain\AirFlight\AirFlight;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Uid\Uuid;

final class FixturesGenerator
{
    private const int ROUND_TRIPS = 24;

    /** @return iterable<AirFlight> */
    public function generate(DateTimeImmutable $now, FixturesData $data): iterable
    {
        foreach ($data->routes as [$from, $to, $minutes]) {
            $day = $now->setTimezone(new DateTimeZone($from->zone))->modify('tomorrow');
            $firstReturnDay = $now->setTimezone(new DateTimeZone($to->zone))->modify('tomorrow');

            // Each carrier has one plane per route. Even an overnight return finishes before the next trip.
            for ($trip = 0; $trip < self::ROUND_TRIPS; ++$trip) {
                $outbound = [];
                $returnDay = $firstReturnDay;
                foreach ($data->carriers as $carrier) {
                    $flight = new AirFlight(
                        id: Uuid::v4()->toRfc4122(),
                        from: $from,
                        to: $to,
                        airline: $carrier['airline'],
                        aircraftModel: $carrier['model'],
                        departure: $day->setTime(...$carrier['outbound']),
                        durationMinutes: $minutes,
                        prices: $carrier['prices'],
                        rules: $data->rules,
                    );
                    $outbound[] = [$flight, $carrier['return']];
                    $returnDay = max($returnDay, $this->firstReturnSlot($flight, ...$carrier['return']));
                }

                foreach ($outbound as [$flight, $returnTime]) {
                    $return = new AirFlight(
                        id: Uuid::v4()->toRfc4122(),
                        from: $to,
                        to: $from,
                        airline: $flight->airline,
                        aircraftModel: $flight->aircraftModel,
                        departure: $returnDay->setTime(...$returnTime),
                        durationMinutes: $minutes,
                        prices: $flight->prices,
                        rules: $data->rules,
                    );
                    yield $flight;
                    yield $return;
                }

                $day = $day->modify('+15 days');
            }
        }
    }

    private function firstReturnSlot(AirFlight $flight, int $hour, int $minute): DateTimeImmutable
    {
        $arrival = $flight->arrival()->setTimezone(new DateTimeZone($flight->to->zone));
        $slot = $arrival->setTime($hour, $minute);

        return $slot > $arrival ? $slot : $slot->modify('+1 day');
    }
}
