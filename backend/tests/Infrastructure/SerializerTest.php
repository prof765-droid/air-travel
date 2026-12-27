<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure;

use App\FlightSchedule\Domain\AirFlight\Money;
use App\FlightSchedule\Domain\AirFlight\SalesRules;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AircraftModelSerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AirFlightSerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AirlineSerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\CitySerializer;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\SalesRulesSerializer;
use App\Tests\Support\Flights;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class SerializerTest extends TestCase
{
    public function testCityAndAirlineRows(): void
    {
        $flight = Flights::july();
        $cities = new CitySerializer();
        $airlines = new AirlineSerializer();
        $city = ['id' => Flights::BELGRADE_ID, 'name' => 'Белград', 'zone' => 'Europe/Belgrade'];
        $airline = ['id' => $flight->airline->id, 'name' => 'Перевозчик А'];

        self::assertSame($city, $cities->serialize($flight->from));
        self::assertEquals($flight->from, $cities->deserialize($city));
        self::assertSame($airline, $airlines->serialize($flight->airline));
        self::assertEquals($flight->airline, $airlines->deserialize($airline));
    }

    public function testOneRowPerServiceClass(): void
    {
        $model = Flights::twoClassModel();
        $serializer = new AircraftModelSerializer();
        $data = [
            'model' => ['id' => $model->id, 'name' => 'Boeing 737-800 №2'],
            'capacities' => [
                ['model_id' => $model->id, 'service_class' => 'economy', 'seats' => 150],
                ['model_id' => $model->id, 'service_class' => 'business', 'seats' => 12],
            ],
        ];

        self::assertSame($data, $serializer->serialize($model));
        self::assertEquals($model, $serializer->deserialize($data));
    }

    public function testModelWithoutClassesIsRejectedOnRead(): void
    {
        $this->expectException(DomainException::class);
        (new AircraftModelSerializer())->deserialize([
            'model' => ['id' => 'model', 'name' => 'Boeing'],
            'capacities' => [],
        ]);
    }

    public function testSalesRulesCanBeReadFromThePolicyOrFlightRow(): void
    {
        $serializer = new SalesRulesSerializer();
        $rules = new SalesRules(14, 150, 60);
        $intervals = ['open_days' => 14, 'close_minutes' => 150, 'seat_minutes' => 60];

        self::assertSame($intervals, $serializer->serialize($rules));
        self::assertEquals($rules, $serializer->deserialize(['id' => 1] + $intervals));
    }

    public function testFlightStoresReferencesUtcSecondsAndIntegerPrices(): void
    {
        $flight = Flights::july();
        $model = Flights::twoClassModel();
        $flight->edit(
            new DateTimeImmutable('2026-08-01 01:00:35+02:00'),
            $model,
            ['economy' => new Money(120), 'business' => new Money(250)],
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );

        $row = $this->flights()->serialize($flight);
        self::assertSame($flight->id, $row['id']);
        self::assertSame(Flights::BELGRADE_ID, $row['from_id']);
        self::assertSame(Flights::MOSCOW_ID, $row['to_id']);
        self::assertSame($flight->airline->id, $row['airline_id']);
        self::assertSame($model->id, $row['model_id']);
        self::assertSame('2026-07-31 23:00:35', $row['departure_at']);
        self::assertSame('2026-08-01 00:30:35', $row['arrival_at']);
        self::assertSame(['economy' => 120, 'business' => 250], json_decode($row['prices'], true, flags: JSON_THROW_ON_ERROR));
        self::assertSame([30, 120, 90], [$row['open_days'], $row['close_minutes'], $row['seat_minutes']]);
    }

    #[DataProvider('singleClassModels')]
    public function testBothPricesSurviveASingleClassRow(string $class, int $seats, int $usd): void
    {
        $row = $this->flightRow() + ['service_class' => $class, 'seats' => $seats];
        $serializer = $this->flights();
        $flight = $serializer->deserialize([$row]);

        self::assertEquals([$class => new Money($usd)], $flight->pricesForCurrentAircraftModel());
        $stored = $serializer->serialize($flight);
        self::assertSame(['economy' => 120, 'business' => 250], json_decode($stored['prices'], true, flags: JSON_THROW_ON_ERROR));
    }

    /** @return iterable<string, array{string, int, int}> */
    public static function singleClassModels(): iterable
    {
        yield 'economy only' => ['economy', 180, 120];
        yield 'business only' => ['business', 32, 250];
    }

    public function testJoinedRowsRestoreOneOvernightFlight(): void
    {
        $row = $this->flightRow();
        $flight = $this->flights()->deserialize([
            $row + ['service_class' => 'business', 'seats' => 12],
            $row + ['service_class' => 'economy', 'seats' => 150],
        ]);

        self::assertEquals(Flights::twoClassModel(), $flight->model);
        self::assertSame(7, $flight->version);
        self::assertSame(7, $this->flights()->serialize($flight)['version']);
        self::assertEquals(new SalesRules(10, 90, 30), $flight->rules);
        self::assertSame(250, $flight->prices['business']->usd);
        self::assertSame(120, $flight->prices['economy']->usd);
        self::assertSame(375, $flight->durationMinutes);
        self::assertSame('2026-08-01 00:15:00 UTC', $flight->arrival()->format('Y-m-d H:i:s e'));
    }

    public function testStoredFlightRequiresAPositiveVersion(): void
    {
        $row = $this->flightRow() + ['service_class' => 'economy', 'seats' => 180];
        $row['version'] = 0;

        $this->expectException(DomainException::class);
        $this->flights()->deserialize([$row]);
    }

    #[DataProvider('invalidFlightFields')]
    public function testRejectsInvalidStoredFieldTypes(string $field, int|string $value): void
    {
        $row = $this->flightRow() + ['service_class' => 'economy', 'seats' => 180];
        $row[$field] = $value;

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage($field);
        $this->flights()->deserialize([$row]);
    }

    /** @return iterable<string, array{string, int|string}> */
    public static function invalidFlightFields(): iterable
    {
        yield 'numeric city name' => ['from_name', 42];
        yield 'string version' => ['version', '7'];
        yield 'string capacity' => ['seats', '180'];
        yield 'scalar prices' => ['prices', 'false'];
        yield 'empty price list' => ['prices', '[]'];
        yield 'price list without classes' => ['prices', '[120]'];
        yield 'numeric class key' => ['prices', '{"0":120}'];
        yield 'string price for an inactive class' => ['prices', '{"economy":120,"business":"250"}'];
    }

    public function testEmptyPriceObjectIsMissingTheRequiredClass(): void
    {
        $row = $this->flightRow() + ['service_class' => 'economy', 'seats' => 180];
        $row['prices'] = '{}';

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('economy');
        $this->flights()->deserialize([$row]);
    }

    /** @return array<string, int|string> */
    private function flightRow(): array
    {
        return [
            'id' => '42cbb671-f5f2-42b6-8a6a-447cb38bf32b',
            'version' => 7,
            'from_id' => Flights::BELGRADE_ID, 'from_name' => 'Белград', 'from_zone' => 'Europe/Belgrade',
            'to_id' => Flights::MOSCOW_ID, 'to_name' => 'Москва', 'to_zone' => 'Europe/Moscow',
            'airline_id' => '4570dc89-7045-40b2-8c69-20d8333b2e82', 'airline_name' => 'Перевозчик А',
            'model_id' => 'a43e79bd-d9bc-4c16-9efe-0a0d246c0523', 'model_name' => 'Boeing 737-800 №2',
            'departure_at' => '2026-07-31 18:00:00', 'arrival_at' => '2026-08-01 00:15:00',
            'prices' => '{"economy":120,"business":250}',
            'open_days' => 10, 'close_minutes' => 90, 'seat_minutes' => 30,
        ];
    }

    private function flights(): AirFlightSerializer
    {
        return new AirFlightSerializer(
            new CitySerializer(),
            new AirlineSerializer(),
            new AircraftModelSerializer(),
            new SalesRulesSerializer(),
        );
    }
}
