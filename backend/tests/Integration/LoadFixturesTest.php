<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Repository\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\AirFlight\ValueObject\TicketPrice;
use App\FlightSchedule\Infrastructure\Fixtures\FixturesData;
use App\FlightSchedule\Infrastructure\Fixtures\FixturesGenerator;
use App\FlightSchedule\Infrastructure\Fixtures\FixturesLoader;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\Flights;
use DateInterval;
use DatePeriod;
use DateTimeZone;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class LoadFixturesTest extends DatabaseTestCase
{
    use ClockSensitiveTrait;

    private const string COMMAND = 'app:fixtures:load';

    public function testRepeatLoad(): void
    {
        $clock = self::mockTime('2026-01-31 05:00 UTC');
        $this->load();
        $db = self::connection();
        $first = self::offers();
        $cities = $db->fetchAllKeyValue('SELECT name, id FROM city ORDER BY name');
        self::assertEquals([
            'Москва' => 'Europe/Moscow',
            'Анкара' => 'Europe/Istanbul',
            'Белград' => 'Europe/Belgrade',
        ], $db->fetchAllKeyValue('SELECT name, zone FROM city'));
        self::assertCount(288, $first);
        self::assertSame('2026-02-01', self::firstDay('Москва', 'Анкара'));

        $id = $db->fetchOne('SELECT id FROM air_flight ORDER BY departure_at DESC LIMIT 1');
        if (!is_string($id)) {
            self::fail('Expected a flight still available for editing.');
        }
        $repository = self::service(AirFlightRepositoryInterface::class);
        $flight = $repository->get($id);
        $flight->edit($flight->departure->modify('+1 hour'), $flight->aircraftModel, ['economy' => new TicketPrice(300)], $clock->now());
        $repository->save($flight);
        $db->executeStatement('UPDATE sales_policy SET open_days = 14');
        self::assertNotSame($first, self::offers());

        $this->load();
        self::assertSame($first, self::offers());
        self::assertSame($cities, $db->fetchAllKeyValue('SELECT name, id FROM city ORDER BY name'));
        self::assertSame([30, 120, 90], $db->fetchNumeric('SELECT open_days, close_minutes, seat_minutes FROM sales_policy'));
        self::assertSame([[30, 120, 90]], $db->fetchAllNumeric('SELECT DISTINCT open_days, close_minutes, seat_minutes FROM air_flight'));

        $clock->sleep(86400);
        self::assertSame('2026-02-01', self::firstDay('Москва', 'Анкара'));
        $this->load();
        self::assertSame('2026-02-02', self::firstDay('Москва', 'Анкара'));
    }

    public function testTwoLocalDates(): void
    {
        self::mockTime('2026-01-31 22:30 UTC');
        $this->load();

        self::assertSame('2026-02-02', self::firstDay('Москва', 'Анкара'));
        self::assertSame('2026-02-01', self::firstDay('Белград', 'Москва'));
        self::assertSame('2026-02-02', self::firstDay('Анкара', 'Москва'));
        self::assertSame('2026-02-02', self::firstDay('Москва', 'Белград'));
        self::assertSame('2026-02-02', self::firstDay('Анкара', 'Белград'));
        self::assertSame('2026-02-02', self::firstDay('Белград', 'Анкара'));
    }

    public function testBelgradeKeepsItsMorningDepartureAcrossClockChanges(): void
    {
        self::mockTime('2026-03-13 05:00 UTC');
        $this->load();

        $departures = self::connection()->fetchFirstColumn(<<<'SQL'
            SELECT MIN(f.departure_at)
            FROM air_flight f
            JOIN city origin ON origin.id = f.from_id
            JOIN city destination ON destination.id = f.to_id
            WHERE origin.name = 'Белград' AND destination.name = 'Москва'
              AND f.departure_at::date IN ('2026-03-14', '2026-03-29', '2026-10-10', '2026-10-25')
            GROUP BY f.departure_at::date
            ORDER BY f.departure_at::date
            SQL);

        // The same 09:00 departure in Belgrade is stored in UTC.
        self::assertSame([
            '2026-03-14 08:00:00', '2026-03-29 07:00:00',
            '2026-10-10 07:00:00', '2026-10-25 08:00:00',
        ], $departures);
    }

    #[DataProvider('lateArrivals')]
    public function testOvernightReturn(FixturesData $data, string $carrier, string $arrival): void
    {
        $clock = self::mockTime('2026-06-30 05:00 UTC');
        $flights = (new FixturesGenerator())->generate($clock->now(), $data);
        $outbound = $returns = [];
        foreach ($flights as $flight) {
            if ($flight->from->name === 'Москва' && $flight->to->name === 'Анкара') {
                $outbound[$flight->airline->name][] = $flight;
            }
            if ($flight->from->name === 'Анкара' && $flight->to->name === 'Москва') {
                $returns[$flight->airline->name][] = $flight;
            }
        }

        $ankara = new DateTimeZone('Europe/Istanbul');
        self::assertSame($arrival, $outbound[$carrier][0]->arrival()->setTimezone($ankara)->format('Y-m-d H:i'));
        foreach (['Перевозчик А' => '20:00', 'Перевозчик Б' => '20:15'] as $carrier => $time) {
            $return = $returns[$carrier][0];
            self::assertSame('2026-07-02 '.$time, $return->departure->setTimezone($ankara)->format('Y-m-d H:i'));
            self::assertLessThan($return->departure, $outbound[$carrier][0]->arrival());
            self::assertLessThan($outbound[$carrier][1]->departure, $return->arrival());
        }
    }

    /** @return iterable<string, array{FixturesData, string, string}> */
    public static function lateArrivals(): iterable
    {
        yield 'arrival after midnight' => [new FixturesData(departureHourB: 23), 'Перевозчик Б', '2026-07-02 02:00'];
        yield 'arrival at the return slot' => [new FixturesData(departureHourA: 17), 'Перевозчик А', '2026-07-01 20:00'];
    }

    #[DataProvider('startDates')]
    public function testCoverage(string $start, string $end): void
    {
        $clock = self::mockTime($start.' 05:00 UTC');
        $flights = iterator_to_array((new FixturesGenerator())->generate($clock->now(), new FixturesData()), false);
        self::assertCount(288, $flights);
        usort($flights, static fn (AirFlight $a, AirFlight $b): int => $a->departure <=> $b->departure);

        $schedule = $lastArrival = $overlaps = [];
        foreach ($flights as $flight) {
            $origin = $flight->from->name;
            $destination = $flight->to->name;
            $route = $origin.' → '.$destination;
            $carrier = $flight->airline->name;
            $departure = $flight->departure->setTimezone(new DateTimeZone($flight->from->zone));
            $schedule[$route][$departure->format('Y-m-d')][$carrier] = [$departure->format('H:i'), $flight->durationMinutes];

            $pair = [$origin, $destination];
            sort($pair);
            $plane = implode(' ↔ ', $pair).' '.$carrier;
            if (isset($lastArrival[$plane]) && $lastArrival[$plane] >= $flight->departure) {
                $overlaps[] = $plane.' '.$departure->format('Y-m-d H:i');
            }
            $lastArrival[$plane] = $flight->arrival();
        }

        self::assertSame([], $overlaps);
        self::assertCount(6, $lastArrival);
        self::assertCount(6, $schedule);
        $dates = [];
        foreach (new DatePeriod($clock->now()->modify('tomorrow'), new DateInterval('P15D'), 23) as $day) {
            $dates[] = $day->format('Y-m-d');
        }
        foreach ([
            'Москва → Анкара' => [180, '09:00', '15:00'], 'Анкара → Москва' => [180, '20:00', '20:15'],
            'Анкара → Белград' => [120, '09:00', '15:00'], 'Белград → Анкара' => [120, '20:00', '20:15'],
            'Белград → Москва' => [90, '09:00', '15:00'], 'Москва → Белград' => [90, '20:00', '20:15'],
        ] as $route => [$minutes, $timeA, $timeB]) {
            $offers = ['Перевозчик А' => [$timeA, $minutes], 'Перевозчик Б' => [$timeB, $minutes]];
            self::assertSame(array_fill_keys($dates, $offers), $schedule[$route], $route);
            self::assertLessThan($end, array_key_last($schedule[$route]), $route);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function startDates(): iterable
    {
        yield 'end of January' => ['2026-01-31', '2027-01-31'];
        yield 'leap day' => ['2028-02-29', '2029-03-01'];
    }

    public function testLocalTimesPricesAndCapacities(): void
    {
        self::mockTime('2026-07-19 05:00 UTC');
        $this->load();

        $offers = self::connection()->fetchAllNumeric(<<<'SQL'
            SELECT a.name, f.departure_at, f.arrival_at, c.service_class, c.seats,
                   (f.prices ->> c.service_class)::int, (SELECT COUNT(*) FROM jsonb_object_keys(f.prices))
            FROM air_flight f
            JOIN airline a ON a.id = f.airline_id
            JOIN capacity c ON c.model_id = f.model_id
            JOIN city origin ON origin.id = f.from_id
            JOIN city destination ON destination.id = f.to_id
            WHERE origin.name = 'Москва' AND destination.name = 'Анкара'
              AND f.departure_at::date = '2026-07-20'
            ORDER BY f.departure_at, c.seats DESC
            SQL);
        self::assertSame([
            ['Перевозчик А', '2026-07-20 06:00:00', '2026-07-20 09:00:00', 'economy', 180, 100, 1],
            ['Перевозчик Б', '2026-07-20 12:00:00', '2026-07-20 15:00:00', 'economy', 150, 140, 2],
            ['Перевозчик Б', '2026-07-20 12:00:00', '2026-07-20 15:00:00', 'business', 12, 250, 2],
        ], $offers);
    }

    public function testCapacityFailureRollsBackTheWholeModel(): void
    {
        $model = Flights::twoClassModel();
        // The second capacity exceeds the range of PostgreSQL INTEGER.
        $oversized = new AircraftModel($model->id, $model->name, ['economy' => 150, 'business' => 2_147_483_648]);

        try {
            self::service(FixturesLoader::class)->addModel($oversized);
            self::fail('The database must reject the second capacity.');
        } catch (DriverException $error) {
            self::assertSame('22003', $error->getSQLState());
        }

        self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM aircraft_model'));
        self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM capacity'));
    }

    public function testFailedLoadRestoresThePreviousSchedule(): void
    {
        self::mockTime('2026-01-31 05:00 UTC');
        $this->load();
        $db = self::connection();
        $ids = $db->fetchFirstColumn('SELECT id FROM air_flight ORDER BY id');

        // Keep the test constraint local even if the test process is interrupted.
        $db->beginTransaction();
        try {
            $db->executeStatement('UPDATE sales_policy SET open_days = 14');
            $db->executeStatement("ALTER TABLE air_flight ADD CONSTRAINT fail_load CHECK (departure_at < '2026-03-01') NOT VALID");
            self::runCommand(self::COMMAND);
            self::fail('The database should reject the first flight in March.');
        } catch (DriverException $error) {
            self::assertSame('23514', $error->getSQLState());
            self::assertSame($ids, $db->fetchFirstColumn('SELECT id FROM air_flight ORDER BY id'));
            self::assertSame(14, $db->fetchOne('SELECT open_days FROM sales_policy'));
        } finally {
            $db->rollBack();
        }
    }

    private function load(): void
    {
        $result = self::runCommand(self::COMMAND);
        $this->assertCommandIsSuccessful($result);
        self::assertStringContainsString('288', $result->getOutput());
    }

    /** @return list<list<mixed>> */
    private static function offers(): array
    {
        return self::connection()->fetchAllNumeric(<<<'SQL'
            SELECT origin.name, destination.name, a.name, m.name, f.prices,
                   f.departure_at AT TIME ZONE 'UTC' AT TIME ZONE origin.zone AS departure,
                   f.arrival_at AT TIME ZONE 'UTC' AT TIME ZONE destination.zone AS arrival
            FROM air_flight f
            JOIN city origin ON origin.id = f.from_id
            JOIN city destination ON destination.id = f.to_id
            JOIN airline a ON a.id = f.airline_id
            JOIN aircraft_model m ON m.id = f.model_id
            ORDER BY origin.name, destination.name, departure, a.name
            SQL);
    }

    private static function firstDay(string $from, string $to): mixed
    {
        return self::connection()->fetchOne(<<<'SQL'
            SELECT MIN(f.departure_at AT TIME ZONE 'UTC' AT TIME ZONE origin.zone)::date
            FROM air_flight f
            JOIN city origin ON origin.id = f.from_id
            JOIN city destination ON destination.id = f.to_id
            WHERE origin.name = ? AND destination.name = ?
            SQL, [$from, $to]);
    }
}
