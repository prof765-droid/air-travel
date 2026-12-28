<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\FlightSchedule\Application\SearchFlights\SearchFlightsHandler;
use App\FlightSchedule\Domain\AirFlight\Repository\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\AirFlight\ValueObject\TicketPrice;
use App\FlightSchedule\Domain\City\CityNotFound;
use App\FlightSchedule\Domain\City\Repository\CityRepositoryInterface;
use App\Tests\Support\Flights;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class SearchFlightsHandlerTest extends TestCase
{
    public function testLocalDayCanBeShorterThanTwentyFourHours(): void
    {
        $flight = Flights::july();
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-03-28 12:00 UTC'));
        $flights = $this->createMock(AirFlightRepositoryInterface::class);
        $flights->expects(self::once())->method('findByRoute')->with(
            $flight->from,
            $flight->to,
            self::callback(
                static fn (DateTimeImmutable $start): bool => $start->format('c e') === '2026-03-29T00:00:00+01:00 Europe/Belgrade',
            ),
            self::callback(
                static fn (DateTimeImmutable $end): bool => $end->format('c e') === '2026-03-30T00:00:00+02:00 Europe/Belgrade',
            ),
        )->willReturn([]);

        $handler = new SearchFlightsHandler($this->cities(), $flights, $clock);
        self::assertSame([], $handler->handle(Flights::BELGRADE_ID, Flights::MOSCOW_ID, '2026-03-29', 1));
    }

    public function testFiltersFlightsAtOneInstantAndReturnsTheMatchingFlight(): void
    {
        $open = Flights::july();
        $closed = Flights::july();
        $tooSmall = Flights::july();
        $beforeSales = new DateTimeImmutable('2026-06-01 UTC');
        $closed->edit(new DateTimeImmutable('2026-07-31 17:00 UTC'), $closed->aircraftModel, [], $beforeSales);
        $tooSmall->edit($tooSmall->departure, Flights::businessOnlyModel(), ['business' => new TicketPrice(250)], $beforeSales);

        $clock = $this->createMock(ClockInterface::class);
        $clock->expects(self::once())->method('now')->willReturn(new DateTimeImmutable('2026-07-31 15:00 UTC'));
        $flights = $this->createStub(AirFlightRepositoryInterface::class);
        $flights->method('findByRoute')->willReturn([$closed, $tooSmall, $open]);

        $handler = new SearchFlightsHandler($this->cities(), $flights, $clock);
        self::assertSame([$open], $handler->handle(Flights::BELGRADE_ID, Flights::MOSCOW_ID, '2026-07-31', 180));
    }

    public function testUnknownCityIsRejectedEvenOnAPastDate(): void
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-08-01 UTC'));
        $handler = new SearchFlightsHandler($this->cities(), $this->createStub(AirFlightRepositoryInterface::class), $clock);

        $this->expectException(CityNotFound::class);
        $handler->handle(Flights::BELGRADE_ID, '936f4c4b-d248-41a7-bec8-94824e539b11', '2026-07-31', 1);
    }

    private function cities(): CityRepositoryInterface
    {
        $flight = Flights::july();
        $cities = $this->createStub(CityRepositoryInterface::class);
        $cities->method('findByIds')->willReturn([$flight->to->id => $flight->to, $flight->from->id => $flight->from]);

        return $cities;
    }
}
