<?php

declare(strict_types=1);

namespace App\Tests\Domain;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\ValueObject\SalesRules;
use App\FlightSchedule\Domain\AirFlight\ValueObject\TicketPrice;
use App\FlightSchedule\Domain\City\City;
use App\Tests\Support\Flights;
use Closure;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AirFlightTest extends TestCase
{
    public function testCanOfferSeatsAcrossServiceClasses(): void
    {
        $flight = Flights::july();
        $model = new AircraftModel('model', 'Small', ['economy' => 2, 'business' => 1]);
        $flight->edit($flight->departure, $model, ['business' => new TicketPrice(250)], new DateTimeImmutable('2026-07-01 17:00 UTC'));
        $now = new DateTimeImmutable('2026-07-19 12:00 UTC');

        self::assertTrue($flight->canOfferSeats(3, $now));
        self::assertFalse($flight->canOfferSeats(4, $now));
    }

    public function testCanOfferSeatsOnlyWhileSalesAreOpen(): void
    {
        $flight = Flights::july();

        self::assertFalse($flight->canOfferSeats(1, new DateTimeImmutable('2026-07-01 17:59:59 UTC')));
        self::assertTrue($flight->canOfferSeats(1, new DateTimeImmutable('2026-07-01 18:00:00 UTC')));
        self::assertTrue($flight->canOfferSeats(1, new DateTimeImmutable('2026-07-31 15:59:59 UTC')));
        self::assertFalse($flight->canOfferSeats(1, new DateTimeImmutable('2026-07-31 16:00:00 UTC')));
    }

    public function testCanEditOnlyBeforeSalesOpen(): void
    {
        $flight = Flights::july();

        self::assertTrue($flight->canEdit(new DateTimeImmutable('2026-07-01 17:59:59 UTC')));
        self::assertFalse($flight->canEdit(new DateTimeImmutable('2026-07-01 18:00:00 UTC')));
        self::assertFalse($flight->canEdit(new DateTimeImmutable('2026-07-31 15:59:59 UTC')));
        self::assertFalse($flight->canEdit(new DateTimeImmutable('2026-07-31 16:00:00 UTC')));
    }

    public function testSeatCountAndMinimumPriceFollowTheCurrentModel(): void
    {
        $flight = Flights::july();
        $now = new DateTimeImmutable('2026-07-01 17:00 UTC');
        $flight->edit($flight->departure, Flights::twoClassModel(), ['business' => new TicketPrice(250)], $now);

        self::assertSame(162, $flight->availableSeats());
        self::assertEquals(new TicketPrice(100), $flight->priceFrom());

        $flight->edit($flight->departure, Flights::businessOnlyModel(), [], $now);
        self::assertSame(32, $flight->availableSeats());
        self::assertEquals(new TicketPrice(250), $flight->priceFrom());
    }

    public function testMinimumPriceCanComeFromTheSecondClass(): void
    {
        $flight = Flights::july();
        $flight->edit($flight->departure, Flights::twoClassModel(), ['business' => new TicketPrice(80)], new DateTimeImmutable('2026-06-01 UTC'));

        self::assertEquals(new TicketPrice(80), $flight->priceFrom());
    }

    public function testAircraftModelSumsSeatsAcrossServiceClasses(): void
    {
        $model = new AircraftModel('model', 'Boeing 737-800', ['economy' => 150, 'business' => 12]);

        self::assertSame(162, $model->totalCapacity());
    }

    /** @param array<array-key, int|float> $capacities */
    #[DataProvider('invalidCapacities')]
    public function testRejectsInvalidCapacities(array $capacities): void
    {
        $this->expectException(DomainException::class);

        new AircraftModel('model', 'Boeing 737-800', $capacities);
    }

    /** @return iterable<string, array{array<array-key, int|float>}> */
    public static function invalidCapacities(): iterable
    {
        yield 'no classes' => [[]];
        yield 'unknown class' => [['economy' => 150, 'first' => 12]];
        yield 'numeric key' => [[180]];
        yield 'no seats' => [['economy' => 0]];
        yield 'negative seats' => [['business' => -1]];
        yield 'fractional seats' => [['economy' => 1.5]];
    }

    public function testCapacityCannotChangeThroughAnInputReference(): void
    {
        $seats = 180;
        $model = new AircraftModel('model', 'Boeing 737-800', ['economy' => &$seats]);

        $seats = 0;

        self::assertSame(['economy' => 180], $model->capacities);
    }

    #[DataProvider('nonPositiveValues')]
    public function testRejectsNonPositivePrice(int $usd): void
    {
        $this->expectException(DomainException::class);

        new TicketPrice($usd);
    }

    /** @return iterable<string, array{int}> */
    public static function nonPositiveValues(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    public function testRejectsSameCityById(): void
    {
        $this->expectException(DomainException::class);

        Flights::july(to: new City(Flights::BELGRADE_ID, 'г. Белград', 'Europe/Belgrade'));
    }

    #[DataProvider('nonPositiveValues')]
    public function testRejectsNonPositiveDuration(int $minutes): void
    {
        $this->expectException(DomainException::class);

        Flights::july(durationMinutes: $minutes);
    }

    /** @param array<array-key, TicketPrice|int> $prices */
    #[DataProvider('invalidPrices')]
    public function testRejectsInvalidPricesOnCreation(array $prices): void
    {
        $this->expectException(DomainException::class);

        Flights::july(prices: $prices);
    }

    /** @return iterable<string, array{array<array-key, TicketPrice|int>}> */
    public static function invalidPrices(): iterable
    {
        yield 'unknown class' => [['economy' => new TicketPrice(100), 'first' => new TicketPrice(250)]];
        yield 'numeric key' => [['economy' => new TicketPrice(100), new TicketPrice(250)]];
        yield 'raw amount' => [['economy' => 100]];
        yield 'invalid inactive price' => [['economy' => new TicketPrice(100), 'business' => 250]];
    }

    /** @param array<string, TicketPrice> $prices */
    #[DataProvider('missingEconomyPrice')]
    public function testCreationRequiresAPriceForEveryClassOnTheModel(array $prices): void
    {
        $this->expectException(DomainException::class);

        Flights::july(prices: $prices);
    }

    /** @return iterable<string, array{array<string, TicketPrice>}> */
    public static function missingEconomyPrice(): iterable
    {
        yield 'no prices' => [[]];
        yield 'only business' => [['business' => new TicketPrice(250)]];
    }

    public function testFlightKeepsPricesWhenTheModelChanges(): void
    {
        $prices = ['economy' => new TicketPrice(120), 'business' => new TicketPrice(250)];
        $flight = Flights::july(prices: $prices);
        $now = new DateTimeImmutable('2026-07-01 17:30:00 UTC');

        self::assertSame($prices, $flight->prices);
        self::assertSame(['economy' => $prices['economy']], $flight->pricesForCurrentAircraftModel());

        $flight->edit($flight->departure, Flights::businessOnlyModel(), [], $now);
        self::assertSame(['business' => $prices['business']], $flight->pricesForCurrentAircraftModel());

        $flight->edit($flight->departure, Flights::twoClassModel(), [], $now);
        self::assertSame($prices, $flight->pricesForCurrentAircraftModel());
    }

    public function testUpdatingOnePricePreservesTheOtherClassAndCopiesTheInputValue(): void
    {
        $business = new TicketPrice(250);
        $flight = Flights::july(prices: ['economy' => new TicketPrice(120), 'business' => &$business]);
        $business = new TicketPrice(300);
        $flight->edit(
            $flight->departure,
            $flight->aircraftModel,
            ['economy' => new TicketPrice(140)],
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );

        self::assertSame(140, $flight->prices['economy']->usd);
        self::assertSame(250, $flight->prices['business']->usd);
    }

    public function testCannotReplaceOnlyTheModelAtSalesOpening(): void
    {
        $flight = Flights::july(prices: ['economy' => new TicketPrice(120), 'business' => new TicketPrice(250)]);

        self::assertRejectedWithoutChanges($flight, fn () => $flight->edit(
            $flight->departure,
            Flights::businessOnlyModel(),
            [],
            $flight->window()->opensAt,
        ));
    }

    public function testArrivalUsesTheFlightDuration(): void
    {
        $flight = Flights::july(durationMinutes: 375);

        self::assertSame('2026-08-01 00:15:00 UTC', $flight->arrival()->format('Y-m-d H:i:s e'));
        self::assertSame('2026-07-01 18:00:00 UTC', $flight->window()->opensAt->format('Y-m-d H:i:s e'));
    }

    /** @param array<array-key, TicketPrice|int> $prices */
    #[DataProvider('invalidPrices')]
    public function testInvalidPricesLeaveTheFlightUnchanged(array $prices): void
    {
        $flight = Flights::july();
        $now = new DateTimeImmutable('2026-07-01 17:30:00 UTC');
        $departure = new DateTimeImmutable('2026-07-31 20:00:00 UTC');

        self::assertRejectedWithoutChanges(
            $flight,
            fn () => $flight->edit($departure, $flight->aircraftModel, $prices, $now),
        );
    }

    public function testCanEditAgainBeforeOpening(): void
    {
        $flight = Flights::july();
        $beforeOpening = new DateTimeImmutable('2026-07-01 17:59:59 UTC');
        $originalOpening = new DateTimeImmutable('2026-07-01 18:00:00 UTC');
        $later = new DateTimeImmutable('2026-07-31 20:00:00 UTC');

        $flight->edit($later, $flight->aircraftModel, $flight->prices, $beforeOpening);
        $flight->edit($later, $flight->aircraftModel, ['economy' => new TicketPrice(120)], $originalOpening);

        self::assertSame(['20:00', '21:30', ['economy' => 120], false], self::snapshot($flight, $originalOpening));
    }

    public function testPriceCannotChangeThroughAnInputReference(): void
    {
        $flight = Flights::july();
        $now = new DateTimeImmutable('2026-07-01 17:30:00 UTC');
        $departure = new DateTimeImmutable('2026-07-31 17:00:00 UTC');
        $price = new TicketPrice(120);
        $flight->edit($departure, $flight->aircraftModel, ['economy' => &$price], $now);

        $price = new TicketPrice(130);

        self::assertSame(120, $flight->prices['economy']->usd);
    }

    public function testCanMoveDepartureOneSecondBeforeNewSalesClose(): void
    {
        $flight = Flights::july();
        $now = new DateTimeImmutable('2026-07-01 17:30:00 UTC');
        $departure = new DateTimeImmutable('2026-07-01 21:30:01+02:00');

        $flight->edit($departure, $flight->aircraftModel, $flight->prices, $now);

        self::assertSame('2026-07-01 19:30:01 UTC', $flight->departure->format('Y-m-d H:i:s e'));
        self::assertSame('2026-07-01 21:00:01 UTC', $flight->arrival()->format('Y-m-d H:i:s e'));
        self::assertTrue($flight->window()->isOpen($now));
    }

    public function testMissingBusinessPrice(): void
    {
        $flight = Flights::july();
        $originalModel = $flight->aircraftModel;
        $twoClassModel = Flights::twoClassModel();
        $now = new DateTimeImmutable('2026-07-01 17:30:00 UTC');
        $departure = new DateTimeImmutable('2026-07-31 17:00:00 UTC');
        $prices = ['economy' => new TicketPrice(120)];

        self::assertRejectedWithoutChanges(
            $flight,
            fn () => $flight->edit($departure, $twoClassModel, $prices, $now),
        );

        self::assertSame($originalModel, $flight->aircraftModel);
        self::assertSame(['18:00', '19:30', ['economy' => 100], false], self::snapshot($flight, $now));

        $prices['business'] = new TicketPrice(250);
        $flight->edit($departure, $twoClassModel, $prices, $now);
        self::assertSame($twoClassModel, $flight->aircraftModel);
    }

    public function testImmediateOpening(): void
    {
        $flight = Flights::july();
        $twoClassModel = Flights::twoClassModel();
        $now = new DateTimeImmutable('2026-07-01 17:30:00 UTC');
        $departure = new DateTimeImmutable('2026-07-31 17:00:00 UTC');
        $prices = ['economy' => new TicketPrice(120), 'business' => new TicketPrice(250)];

        $flight->edit($departure, $twoClassModel, $prices, $now);

        self::assertSame($twoClassModel, $flight->aircraftModel);
        self::assertSame(
            ['17:00', '18:30', ['economy' => 120, 'business' => 250], true],
            self::snapshot($flight, $now),
        );

        $prices['economy'] = new TicketPrice(130);
        self::assertRejectedWithoutChanges(
            $flight,
            fn () => $flight->edit($departure, $twoClassModel, $prices, $now),
        );
    }

    #[DataProvider('forbiddenEdits')]
    public function testForbiddenEdit(string $now, string $departure): void
    {
        $flight = Flights::july();
        $model = Flights::twoClassModel();
        $prices = ['economy' => new TicketPrice(120), 'business' => new TicketPrice(250)];

        self::assertRejectedWithoutChanges($flight, fn () => $flight->edit(
            new DateTimeImmutable($departure),
            $model,
            $prices,
            new DateTimeImmutable($now),
        ));
    }

    /** @return iterable<string, array{string, string}> */
    public static function forbiddenEdits(): iterable
    {
        yield 'original sales open now' => ['2026-07-01 18:00:00 UTC', '2026-08-31 20:00:00 UTC'];
        yield 'original sales already closed' => ['2026-07-31 16:01:00 UTC', '2026-08-31 20:00:00 UTC'];
        yield 'new sales close now' => ['2026-07-01 17:30:00 UTC', '2026-07-01 19:30:00 UTC'];
        yield 'new sales already closed' => ['2026-07-01 17:30:00 UTC', '2026-07-01 19:29:59 UTC'];
    }

    public function testPolicyFrozenAtOpening(): void
    {
        $flight = Flights::july();
        $now = new DateTimeImmutable('2026-07-01 18:00:00 UTC');
        $rules = new SalesRules(14, 150, 60);

        self::assertRejectedWithoutChanges($flight, fn () => $flight->changeSalesRules($rules, $now));

        self::assertSame([30, 120, 90], [
            $flight->rules->openDays,
            $flight->rules->closeMinutes,
            $flight->rules->seatMinutes,
        ]);
    }

    public function testLongerPeriodOpensSalesImmediately(): void
    {
        $flight = Flights::july();
        $shorter = new SalesRules(14, 150, 60);
        $flight->changeSalesRules($shorter, new DateTimeImmutable('2026-07-01 17:59:59 UTC'));
        $now = new DateTimeImmutable('2026-07-11 18:00:00 UTC');
        $window = $flight->window();
        self::assertFalse($window->hasOpened($now));
        self::assertTrue($flight->canEdit($now));
        self::assertSame('15:30', $window->closesAt->format('H:i'));
        self::assertSame('17:00', $window->seatClosesAt->format('H:i'));

        $flight->changeSalesRules(new SalesRules(30, 120, 90), $now);

        self::assertTrue($flight->window()->isOpen($now));
        self::assertFalse($flight->canEdit($now));
        self::assertRejectedWithoutChanges($flight, fn () => $flight->changeSalesRules(
            $shorter,
            new DateTimeImmutable('2026-07-11 18:01:00 UTC'),
        ));
    }

    /** @return array{string, string, array<string, int>, bool} */
    private static function snapshot(AirFlight $flight, DateTimeImmutable $now): array
    {
        return [
            $flight->departure->format('H:i'),
            $flight->arrival()->format('H:i'),
            array_map(static fn (TicketPrice $price): int => $price->usd, $flight->prices),
            $flight->window()->isOpen($now),
        ];
    }

    private static function assertRejectedWithoutChanges(AirFlight $flight, Closure $change): void
    {
        $before = get_object_vars($flight);
        try {
            $change();
            self::fail('Expected the flight to reject the change.');
        } catch (DomainException) {
            self::assertSame($before, get_object_vars($flight));
        }
    }
}
