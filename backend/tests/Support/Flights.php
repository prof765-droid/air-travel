<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AircraftModel\ServiceClass;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\ValueObject\SalesRules;
use App\FlightSchedule\Domain\AirFlight\ValueObject\TicketPrice;
use App\FlightSchedule\Domain\Airline\Airline;
use App\FlightSchedule\Domain\City\City;
use DateTimeImmutable;

final class Flights
{
    public const string BELGRADE_ID = 'a1b6d7fb-3ebf-494c-886c-c549718c7975';
    public const string MOSCOW_ID = 'caf35aab-0ae2-4cfe-89f8-d8d23c55f0bb';

    /** @param array<array-key, mixed>|null $prices */
    public static function july(
        ?City $to = null,
        int $durationMinutes = 90,
        ?array $prices = null,
    ): AirFlight {
        return new AirFlight(
            id: '42cbb671-f5f2-42b6-8a6a-447cb38bf32b',
            from: new City(self::BELGRADE_ID, 'Белград', 'Europe/Belgrade'),
            to: $to ?? new City(self::MOSCOW_ID, 'Москва', 'Europe/Moscow'),
            airline: new Airline('4570dc89-7045-40b2-8c69-20d8333b2e82', 'Перевозчик А'),
            aircraftModel: new AircraftModel(
                '88b77519-a530-48b2-a3c2-2612092acb4a',
                'Boeing 737-800 №1',
                [ServiceClass::Economy->value => 180],
            ),
            departure: new DateTimeImmutable('2026-07-31 18:00:00 UTC'),
            durationMinutes: $durationMinutes,
            prices: $prices ?? [ServiceClass::Economy->value => new TicketPrice(usd: 100)],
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

    public static function businessOnlyModel(): AircraftModel
    {
        return new AircraftModel(
            '18dc95c1-e41b-4fec-a1fe-149111873b41',
            'Boeing 737-800 №3',
            [ServiceClass::Business->value => 32],
        );
    }
}
