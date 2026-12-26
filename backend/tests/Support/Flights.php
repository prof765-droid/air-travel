<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AircraftModel\ServiceClass;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Money;
use App\FlightSchedule\Domain\AirFlight\SalesRules;
use App\FlightSchedule\Domain\Airline\Airline;
use App\FlightSchedule\Domain\City\City;
use DateTimeImmutable;

final class Flights
{
    /** @param array<string, Money>|null $prices */
    public static function july(
        ?City $to = null,
        int $durationMinutes = 90,
        ?array $prices = null,
    ): AirFlight {
        return new AirFlight(
            id: '42cbb671-f5f2-42b6-8a6a-447cb38bf32b',
            from: new City('astana', 'Астана', 'Asia/Almaty'),
            to: $to ?? new City('moscow', 'Москва', 'Europe/Moscow'),
            airline: new Airline('4570dc89-7045-40b2-8c69-20d8333b2e82', 'Перевозчик А'),
            model: new AircraftModel(
                '88b77519-a530-48b2-a3c2-2612092acb4a',
                'Boeing 737-800 №1',
                [ServiceClass::Economy->value => 180],
            ),
            departure: new DateTimeImmutable('2026-07-31 18:00:00 UTC'),
            durationMinutes: $durationMinutes,
            prices: $prices ?? [ServiceClass::Economy->value => new Money(usd: 100)],
            rules: new SalesRules(30, 120, 90),
        );
    }

    public static function twoClassModel(): AircraftModel
    {
        return new AircraftModel(
            'a43e79bd-d9bc-4c16-9efe-0a0d246c0523',
            'Boeing 737-800 №2',
            [ServiceClass::Economy->value => 150, ServiceClass::Business->value => 12],
        );
    }
}
