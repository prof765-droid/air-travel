<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Fixtures;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AircraftModel\ServiceClass;
use App\FlightSchedule\Domain\AirFlight\ValueObject\SalesRules;
use App\FlightSchedule\Domain\AirFlight\ValueObject\TicketPrice;
use App\FlightSchedule\Domain\Airline\Airline;
use App\FlightSchedule\Domain\City\City;

final readonly class FixturesData
{
    public SalesRules $rules;

    /** @var list<City> */
    public array $cities;

    /** @var list<array{City, City, int}> Origin, destination and minutes each way. */
    public array $routes;

    /**
     * @var list<array{
     *     airline: Airline, model: AircraftModel, prices: array<string, TicketPrice>,
     *     outbound: array{int, int}, return: array{int, int}
     * }>
     */
    public array $carriers;

    public function __construct(int $departureHourA = 9, int $departureHourB = 15)
    {
        $this->rules = new SalesRules(openDays: 30, closeMinutes: 120, seatMinutes: 90);

        $moscow = new City('caf35aab-0ae2-4cfe-89f8-d8d23c55f0bb', 'Москва', 'Europe/Moscow');
        $ankara = new City('936f4c4b-d248-41a7-bec8-94824e539b11', 'Анкара', 'Europe/Istanbul');
        $belgrade = new City('a1b6d7fb-3ebf-494c-886c-c549718c7975', 'Белград', 'Europe/Belgrade');
        $this->cities = [$moscow, $ankara, $belgrade];
        $this->routes = [
            [$moscow, $ankara, 180],
            [$ankara, $belgrade, 120],
            [$belgrade, $moscow, 90],
        ];

        $economy = ServiceClass::Economy->value;
        $business = ServiceClass::Business->value;
        $this->carriers = [
            [
                'airline' => new Airline('4570dc89-7045-40b2-8c69-20d8333b2e82', 'Перевозчик А'),
                'model' => new AircraftModel('88b77519-a530-48b2-a3c2-2612092acb4a', 'Boeing 737-800 №1', [$economy => 180]),
                'prices' => [$economy => new TicketPrice(100)],
                'outbound' => [$departureHourA, 0],
                'return' => [20, 0],
            ],
            [
                'airline' => new Airline('510fcd1f-016f-481f-a175-a2c04308e780', 'Перевозчик Б'),
                'model' => new AircraftModel('a43e79bd-d9bc-4c16-9efe-0a0d246c0523', 'Boeing 737-800 №2', [$economy => 150, $business => 12]),
                'prices' => [$economy => new TicketPrice(140), $business => new TicketPrice(250)],
                'outbound' => [$departureHourB, 0],
                'return' => [20, 15],
            ],
        ];
    }
}
