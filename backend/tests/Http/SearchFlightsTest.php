<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Repository\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\AirFlight\ValueObject\SalesRules;
use App\FlightSchedule\Domain\AirFlight\ValueObject\TicketPrice;
use App\FlightSchedule\Domain\City\Repository\CityRepositoryInterface;
use App\FlightSchedule\Infrastructure\Fixtures\FixturesLoader;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\Flights;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class SearchFlightsTest extends DatabaseTestCase
{
    use ClockSensitiveTrait;

    private const string ANKARA_ID = '936f4c4b-d248-41a7-bec8-94824e539b11';
    private const array FILTER = [
        'from' => Flights::BELGRADE_ID,
        'to' => Flights::MOSCOW_ID,
        'date' => '2026-07-31',
        'seats' => '1',
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $client = self::getContainer()->get('test.client');
        if (!$client instanceof KernelBrowser) {
            self::fail('Expected the Symfony test client.');
        }
        $this->client = $client;

        $flight = Flights::july();
        $loader = self::service(FixturesLoader::class);
        $cities = self::service(CityRepositoryInterface::class);
        $cities->add($flight->from);
        $cities->add($flight->to);
        $loader->addAirline($flight->airline);
        $loader->addModel($flight->aircraftModel);
    }

    public function testCities(): void
    {
        $this->client->request('GET', '/api/cities');
        $response = $this->client->getInternalResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeader('Content-Type'));
        self::assertSame([
            ['id' => Flights::BELGRADE_ID, 'name' => 'Белград'],
            ['id' => Flights::MOSCOW_ID, 'name' => 'Москва'],
        ], $response->toArray());
    }

    public function testSeatsAndPrice(): void
    {
        self::mockTime('2026-07-19 05:00 UTC');
        $small = new AircraftModel(Uuid::v4()->toRfc4122(), 'Small', ['economy' => 2, 'business' => 1]);
        $large = new AircraftModel(Uuid::v4()->toRfc4122(), 'Large', ['economy' => 2, 'business' => 4]);
        $loader = self::service(FixturesLoader::class);
        $loader->addModel($small);
        $loader->addModel($large);
        $late = self::addFlight('2026-07-31 15:00 UTC', $small);
        $expensive = self::addFlight('2026-07-31 08:00 UTC', $large, 140);
        $early = self::addFlight('2026-07-31 09:00 UTC', $small);

        $forThree = $this->search(seats: 3);
        $forFour = $this->search(seats: 4);
        self::assertSame([$early, $late, $expensive], array_column($forThree, 'flightId'));
        self::assertSame([[3, 100], [3, 100], [6, 140]], self::seatsAndPrices($forThree));
        self::assertSame([[6, 140]], self::seatsAndPrices($forFour));
        self::assertSame($forThree, $this->search(seats: 3));
        self::assertSame($forFour, $this->search(seats: '04'));
    }

    public function testOnlyClassesOnTheCurrentModelSetThePrice(): void
    {
        self::mockTime('2026-07-19 05:00 UTC');
        $model = Flights::businessOnlyModel();
        self::service(FixturesLoader::class)->addModel($model);
        self::addFlight('2026-07-31 18:00 UTC', $model);

        self::assertSame([[32, 250]], self::seatsAndPrices($this->search()));
    }

    public function testPriceAboveThePostgresIntegerLimit(): void
    {
        self::mockTime('2026-07-19 05:00 UTC');
        self::addFlight('2026-07-31 18:00 UTC', economy: 2_147_483_648);

        self::assertSame([[180, 2_147_483_648]], self::seatsAndPrices($this->search()));
    }

    public function testEarliestValidLocalDateReturnsNoFlights(): void
    {
        self::mockTime('2026-07-19 05:00 UTC');
        self::assertSame([], $this->search('0001-01-01'));
    }

    public function testUppercaseCityIdsResolveToTheSameRoute(): void
    {
        self::mockTime('2026-07-19 05:00 UTC');
        $id = self::addFlight('2026-07-31 18:00 UTC');

        $result = $this->search(from: strtoupper(Flights::BELGRADE_ID), to: strtoupper(Flights::MOSCOW_ID));

        self::assertSame([$id], array_column($result, 'flightId'));
    }

    public function testLocalDay(): void
    {
        self::mockTime('2026-06-30 12:00 UTC');
        $id = self::addFlight('2026-07-02 00:30 Europe/Belgrade');

        self::assertSame(['2026-07-01 22:30:00', '2026-07-02 00:00:00'],
            self::connection()->fetchNumeric('SELECT departure_at, arrival_at FROM air_flight'));
        self::assertSame([[
            'flightId' => $id,
            'airline' => 'Перевозчик А',
            'departureAt' => '2026-07-02T00:30:00+02:00',
            'arrivalAt' => '2026-07-02T03:00:00+03:00',
            'availableSeats' => 180,
            'priceFrom' => 100,
        ]], $this->search('2026-07-02'));
        self::assertSame([], $this->search('2026-07-01'));
    }

    public function testLocalMidnightsOnClockChangeDays(): void
    {
        foreach ([
            '2026-03-29' => '2026-03-30T02:29:00+03:00',
            '2026-10-25' => '2026-10-26T03:29:00+03:00',
        ] as $day => $arrivalInMoscow) {
            $start = new DateTimeImmutable($day.' 00:00 Europe/Belgrade');
            self::mockTime($start->modify('-1 day'));
            $first = self::addFlight($day.' 00:00 Europe/Belgrade');
            $last = self::addFlight($day.' 23:59 Europe/Belgrade');
            self::addFlight($start->modify('tomorrow')->format(DATE_RFC3339));

            $flights = $this->search($day);
            self::assertSame([$first, $last], array_column($flights, 'flightId'));
            self::assertSame($arrivalInMoscow, array_column($flights, 'arrivalAt', 'flightId')[$last]);
        }
    }

    public function testSalesBoundaries(): void
    {
        self::addFlight('2026-07-31 18:00 UTC');
        $counts = [];
        foreach (['07-01 17:59:59', '07-01 18:00:00', '07-31 15:59:59', '07-31 16:00:00'] as $time) {
            self::mockTime('2026-'.$time.' UTC');
            $counts[] = count($this->search());
        }

        self::assertSame([0, 1, 1, 0], $counts);
    }

    public function testJulyDeparture(): void
    {
        self::addFlight('2026-07-31 18:00 Europe/Belgrade');
        self::addFlight('2026-07-31 20:00 Europe/Belgrade');
        $counts = [];
        foreach (['17:59:59', '18:00:00', '19:59:59', '20:00:00'] as $time) {
            self::mockTime('2026-07-01 '.$time.' Europe/Belgrade');
            $counts[] = count($this->search());
        }

        self::assertSame([0, 1, 1, 2], $counts);
    }

    public function testEachFlightUsesItsOwnSalesRules(): void
    {
        self::addFlight('2026-07-31 18:00 UTC', rules: new SalesRules(14, 180, 90));
        $ids = [
            self::addFlight('2026-07-31 18:00 UTC'),
            self::addFlight('2026-07-31 18:00 UTC'),
        ];
        sort($ids);

        foreach (['2026-07-10 12:00 UTC', '2026-07-31 15:00 UTC'] as $time) {
            self::mockTime($time);
            self::assertSame($ids, array_column($this->search(), 'flightId'), $time);
        }
    }

    public function testOnlyTheRequestedDirectionIsShownDuringSales(): void
    {
        self::mockTime('2026-07-19 05:00 UTC');
        $this->assertCommandIsSuccessful(self::runCommand('app:fixtures:load'));

        $outbound = $this->search('2026-07-20', 3, Flights::MOSCOW_ID, self::ANKARA_ID);
        self::assertSame(['Перевозчик А', 'Перевозчик Б'], array_column($outbound, 'airline'));
        self::assertSame(['2026-07-20T09:00:00+03:00', '2026-07-20T15:00:00+03:00'], array_column($outbound, 'departureAt'));
        self::assertSame([[180, 100], [162, 140]], self::seatsAndPrices($outbound));
        $return = $this->search('2026-07-20', 3, self::ANKARA_ID, Flights::MOSCOW_ID);
        self::assertSame(['2026-07-20T20:00:00+03:00', '2026-07-20T20:15:00+03:00'], array_column($return, 'departureAt'));
        self::assertSame([], $this->search('2027-01-16', 3, Flights::MOSCOW_ID, self::ANKARA_ID));
        self::mockTime('2027-01-15 05:00 UTC');
        self::assertCount(2, $this->search('2027-01-16', 3, Flights::MOSCOW_ID, self::ANKARA_ID));
    }

    /** @param string|list<string>|null $value */
    #[DataProvider('invalidFilters')]
    public function testInvalidFilter(string $field, string|array|null $value): void
    {
        $filter = self::FILTER;
        $filter[$field] = $value;
        $this->client->request('GET', '/api/flights?'.http_build_query($filter));
        $response = $this->client->getInternalResponse();

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['code' => 'invalid_filter'], $response->toArray());
    }

    /** @return iterable<string, array{string, string|list<string>|null}> */
    public static function invalidFilters(): iterable
    {
        foreach (self::FILTER as $field => $value) {
            yield 'missing '.$field => [$field, null];
            yield 'array '.$field => [$field, [$value]];
        }
        yield 'invalid origin' => ['from', 'Белград'];
        yield 'invalid destination' => ['to', 'MOW'];
        yield 'wrong UUID version' => ['from', 'b0458817-2dc5-7eea-90db-f2b28eab4a44'];
        yield 'same city' => ['to', strtoupper(Flights::BELGRADE_ID)];
        yield 'unknown origin' => ['from', self::ANKARA_ID];
        yield 'unknown destination' => ['to', self::ANKARA_ID];
        yield 'nonexistent date' => ['date', '2026-02-30'];
        yield 'year zero' => ['date', '0000-01-01'];
        yield 'wrong date format' => ['date', '2026-7-31'];
        yield 'date with time' => ['date', '2026-07-31 00:00'];
        yield 'fractional seats' => ['seats', '1.5'];
        yield 'no seats' => ['seats', '0'];
        yield 'only zeros' => ['seats', '000'];
        yield 'negative seats' => ['seats', '-1'];
        yield 'seats overflow' => ['seats', '99999999999999999999'];
    }

    private static function addFlight(
        string $departure,
        ?AircraftModel $model = null,
        int $economy = 100,
        ?SalesRules $rules = null,
    ): string {
        $base = Flights::july();
        $flight = new AirFlight(
            id: Uuid::v4()->toRfc4122(),
            from: $base->from,
            to: $base->to,
            airline: $base->airline,
            aircraftModel: $model ?? $base->aircraftModel,
            departure: new DateTimeImmutable($departure),
            durationMinutes: 90,
            prices: ['economy' => new TicketPrice($economy), 'business' => new TicketPrice(250)],
            rules: $rules ?? $base->rules,
        );
        self::service(AirFlightRepositoryInterface::class)->add($flight);

        return $flight->id;
    }

    /** @return array<array-key, mixed> */
    private function search(
        string $date = '2026-07-31',
        int|string $seats = 1,
        string $from = Flights::BELGRADE_ID,
        string $to = Flights::MOSCOW_ID,
    ): array {
        $this->client->request('GET', '/api/flights?'.http_build_query(compact('from', 'to', 'date', 'seats')));
        $response = $this->client->getInternalResponse();
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeader('Content-Type'));

        return $response->toArray();
    }

    /**
     * @param array<array-key, mixed> $flights
     *
     * @return list<array{mixed, mixed}>
     */
    private static function seatsAndPrices(array $flights): array
    {
        return array_map(null, array_column($flights, 'availableSeats'), array_column($flights, 'priceFrom'));
    }
}
