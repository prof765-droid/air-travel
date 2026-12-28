<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Repository\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\AirFlight\ValueObject\SalesRules;
use App\FlightSchedule\Domain\AirFlight\ValueObject\TicketPrice;
use App\FlightSchedule\Domain\City\City;
use App\FlightSchedule\Domain\City\Repository\CityRepositoryInterface;
use App\FlightSchedule\Infrastructure\Fixtures\FixturesLoader;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\Flights;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DomainException;
use OutOfBoundsException;

final class AirFlightRepositoryTest extends DatabaseTestCase
{
    public function testFindByRouteRestoresTheWholeFlightOnlyOnceInsideTheUtcInterval(): void
    {
        $flight = Flights::july();
        $flight->edit($flight->departure, Flights::twoClassModel(), ['business' => new TicketPrice(250)], new DateTimeImmutable('2026-06-01 UTC'));
        $this->storeFlight($flight);
        $repository = self::repository();
        $start = new DateTimeImmutable('2026-07-31 18:00 UTC');
        $end = new DateTimeImmutable('2026-08-01 18:00 UTC');

        $found = $repository->findByRoute($flight->from, $flight->to, $start, $end);

        self::assertEquals([$repository->get($flight->id)], $found);
        self::assertCount(2, $found[0]->aircraftModel->capacities);
        self::assertSame([], $repository->findByRoute($flight->to, $flight->from, $start, $end));
        self::assertSame([], $repository->findByRoute($flight->from, $flight->to, $start->modify('-1 day'), $start));
    }

    public function testFindByRoutePreservesFractionalSecondsAtBothBoundaries(): void
    {
        $flight = Flights::july();
        $this->storeFlight($flight);
        $repository = self::repository();
        $boundary = new DateTimeImmutable('2026-07-31 20:00:00.000001+02:00');

        $before = $repository->findByRoute($flight->from, $flight->to, $boundary->modify('-1 second'), $boundary);
        $after = $repository->findByRoute($flight->from, $flight->to, $boundary, $boundary->modify('+1 second'));

        self::assertSame([[$flight->id], []], [array_column($before, 'id'), array_column($after, 'id')]);
    }

    public function testRoundTrip(): void
    {
        $original = Flights::july();
        $newModel = Flights::twoClassModel();
        $this->storeFlight($original, $newModel);

        self::connection()->transactional(function () use ($original, $newModel): void {
            $flight = self::repository()->get($original->id);
            self::assertEquals($original, $flight);
            $flight->edit(
                departure: new DateTimeImmutable('2026-07-31 20:00:00 UTC'),
                aircraftModel: $newModel,
                prices: ['economy' => new TicketPrice(120), 'business' => new TicketPrice(250)],
                now: new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
            );
            self::repository()->save($flight);
        });

        self::bootKernel();
        $reloaded = self::repository()->get($original->id);
        self::assertSame($original->id, $reloaded->id);
        self::assertEquals($original->from, $reloaded->from);
        self::assertEquals($original->to, $reloaded->to);
        self::assertSame('Белград', $reloaded->from->name);
        self::assertSame('Москва', $reloaded->to->name);
        self::assertEquals($original->airline, $reloaded->airline);
        self::assertEquals($original->rules, $reloaded->rules);
        self::assertSame('2026-07-31 20:00:00 UTC', $reloaded->departure->format('Y-m-d H:i:s e'));
        self::assertSame('2026-07-31 21:30:00 UTC', $reloaded->arrival()->format('Y-m-d H:i:s e'));
        self::assertEquals($newModel, $reloaded->aircraftModel);
        self::assertEquals(['economy' => new TicketPrice(120), 'business' => new TicketPrice(250)], $reloaded->prices);
        self::assertSame(1, self::connection()->fetchOne('SELECT COUNT(*) FROM air_flight'));
        self::assertSame(14, self::connection()->fetchOne('SELECT open_days FROM sales_policy WHERE id = 1'));
    }

    public function testCityRequiresAVersionFourUuid(): void
    {
        $city = new City('b0458817-2dc5-7eea-90db-f2b28eab4a44', 'Белград', 'Europe/Belgrade');

        try {
            self::service(CityRepositoryInterface::class)->add($city);
            self::fail('The city table must reject a version 7 UUID.');
        } catch (DriverException $error) {
            self::assertSame('23514', $error->getSQLState());
        }
    }

    public function testModelReplacementsKeepBothPricesAcrossReloads(): void
    {
        $flight = Flights::july();
        $economyOnly = $flight->aircraftModel;
        $businessOnly = Flights::businessOnlyModel();
        $both = Flights::twoClassModel();
        $prices = ['economy' => new TicketPrice(120), 'business' => new TicketPrice(250)];
        $now = new DateTimeImmutable('2026-07-01 17:30:00 UTC');
        $flight->edit($flight->departure, $both, $prices, $now);
        $this->storeFlight($flight, $economyOnly, $businessOnly);

        foreach ([
            [$economyOnly, ['economy' => $prices['economy']]],
            [$businessOnly, ['business' => $prices['business']]],
            [$both, $prices],
        ] as [$model, $available]) {
            $flight->edit($flight->departure, $model, [], $now);
            self::repository()->save($flight);

            self::bootKernel();
            $flight = self::repository()->get($flight->id);
            self::assertEquals($model, $flight->aircraftModel);
            self::assertEquals($prices, $flight->prices);
            self::assertEquals($available, $flight->pricesForCurrentAircraftModel());
        }
    }

    public function testCatalogLayoutLimitsAvailablePricesWithoutLosingTheOtherPrice(): void
    {
        $flight = Flights::july();
        $catalogModel = $flight->aircraftModel;
        $this->storeCatalog($flight, $catalogModel);
        $flight->edit(
            $flight->departure,
            new AircraftModel($catalogModel->id, $catalogModel->name, Flights::twoClassModel()->capacities),
            ['business' => new TicketPrice(250)],
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );

        self::repository()->add($flight);
        self::bootKernel();
        $reloaded = self::repository()->get($flight->id);

        self::assertEquals($catalogModel, $reloaded->aircraftModel);
        self::assertEquals(['economy' => new TicketPrice(100)], $reloaded->pricesForCurrentAircraftModel());
        self::assertSame(250, $reloaded->prices['business']->usd);
    }

    public function testAddRequiresPricesForTheClassesInTheCatalog(): void
    {
        $flight = Flights::july();
        $model = new AircraftModel($flight->aircraftModel->id, $flight->aircraftModel->name, Flights::twoClassModel()->capacities);
        $this->storeCatalog($flight, $model);

        try {
            self::repository()->add($flight);
            self::fail('A missing business price must prevent the insert.');
        } catch (DomainException) {
            self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM air_flight'));
        }
    }

    public function testSaveLeavesTheFlightUnchangedIfACatalogClassHasNoPrice(): void
    {
        $flight = Flights::july();
        $both = Flights::twoClassModel();
        $this->storeFlight($flight, $both);
        $original = self::repository()->get($flight->id);
        $flight->edit(
            $flight->departure,
            new AircraftModel($both->id, $both->name, ['economy' => 150]),
            [],
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );

        try {
            self::repository()->save($flight);
            self::fail('A missing business price must prevent the update.');
        } catch (DomainException) {
            self::assertEquals($original, self::repository()->get($flight->id));
        }
    }

    public function testReorderingServiceClassesKeepsTheirPrices(): void
    {
        $flight = Flights::july();
        $model = Flights::twoClassModel();
        $flight->edit(
            $flight->departure,
            $model,
            ['economy' => new TicketPrice(120), 'business' => new TicketPrice(250)],
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );
        $this->storeFlight($flight);
        $flight->edit(
            $flight->departure,
            new AircraftModel($model->id, $model->name, ['business' => 12, 'economy' => 150]),
            array_reverse($flight->prices, true),
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );

        self::repository()->save($flight);

        $stored = self::repository()->get($flight->id);
        self::assertEquals($model, $stored->aircraftModel);
        self::assertSame(120, $stored->prices['economy']->usd);
        self::assertSame(250, $stored->prices['business']->usd);
    }

    public function testTheSameFlightCanBeSavedAgainWithoutReloading(): void
    {
        $flight = Flights::july();
        $this->storeFlight($flight);

        $this->changePrice($flight, 120);
        self::repository()->save($flight);
        self::assertSame(120, self::repository()->get($flight->id)->prices['economy']->usd);

        self::repository()->save($flight);
        self::assertEquals($flight, self::repository()->get($flight->id));

        $this->changePrice($flight, 130);
        self::repository()->save($flight);
        self::assertEquals($flight, self::repository()->get($flight->id));
    }

    public function testSaveDoesNotInsertAnUnknownFlight(): void
    {
        $flight = Flights::july();
        $this->storeCatalog($flight, $flight->aircraftModel);

        try {
            self::repository()->save($flight);
            self::fail('Saving an unknown flight must fail.');
        } catch (OutOfBoundsException) {
            self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM air_flight'));
        }
    }

    public function testSavePreservesTheStoredRouteAndDuration(): void
    {
        $original = Flights::july();
        $this->storeFlight($original);
        $other = Flights::july(
            to: new City('87f9c149-d5a9-4d38-847c-3a36b599e2af', 'Алматы', 'Asia/Almaty'),
            durationMinutes: 135,
        );

        self::repository()->save($other);

        self::assertEquals($original, self::repository()->get($original->id));
    }

    public function testMovingDepartureUsesTheDurationStoredInTheDatabase(): void
    {
        $original = Flights::july(durationMinutes: 90);
        $this->storeFlight($original);
        $other = Flights::july(durationMinutes: 135);
        $other->edit(
            new DateTimeImmutable('2026-07-31 23:00:00 UTC'),
            $other->aircraftModel,
            [],
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );

        self::repository()->save($other);

        $stored = self::repository()->get($original->id);
        self::assertSame(90, $stored->durationMinutes);
        self::assertSame('2026-08-01 00:30:00 UTC', $stored->arrival()->format('Y-m-d H:i:s e'));
    }

    public function testLastSaveWinsWhenTwoCopiesChangeThePrice(): void
    {
        $original = Flights::july();
        $this->storeFlight($original);
        $first = self::repository()->get($original->id);
        $second = self::repository()->get($original->id);
        $this->changePrice($first, 120);
        $this->changePrice($second, 130);

        self::repository()->save($first);
        self::assertSame(120, self::repository()->get($original->id)->prices['economy']->usd);

        self::repository()->save($second);
        self::assertSame(130, self::repository()->get($original->id)->prices['economy']->usd);
    }

    public function testDuplicateIdRollsBackAnEarlierUpdateInTheSameTransaction(): void
    {
        $flight = Flights::july();
        $this->storeFlight($flight);
        $this->changePrice($flight, 120);
        $duplicate = Flights::july();

        try {
            self::connection()->transactional(function () use ($flight, $duplicate): void {
                self::repository()->save($flight);
                self::assertSame(120, self::repository()->get($flight->id)->prices['economy']->usd);
                self::repository()->add($duplicate);
            });
            self::fail('A duplicate flight ID must fail.');
        } catch (UniqueConstraintViolationException) {
            self::bootKernel();
            self::assertSame(100, self::repository()->get($flight->id)->prices['economy']->usd);
        }
    }

    public function testDeletingAnUnusedModelRemovesOnlyItsCapacities(): void
    {
        $flight = Flights::july();
        $unused = Flights::twoClassModel();
        $this->storeFlight($flight, $unused);
        $db = self::connection();

        self::assertSame(2, $db->fetchOne('SELECT COUNT(*) FROM capacity WHERE model_id = ?', [$unused->id]));
        self::assertSame(1, $db->delete('aircraft_model', ['id' => $unused->id]));
        self::assertSame([$flight->aircraftModel->id], $db->fetchFirstColumn('SELECT model_id FROM capacity'));
    }

    public function testDeletingAModelUsedByAFlightIsBlockedAndKeepsItsCapacities(): void
    {
        $flight = Flights::july();
        $this->storeFlight($flight);

        try {
            self::connection()->delete('aircraft_model', ['id' => $flight->aircraftModel->id]);
            self::fail('A flight must prevent deletion of its aircraft model.');
        } catch (ForeignKeyConstraintViolationException) {
            self::assertEquals($flight, self::repository()->get($flight->id));
        }
    }

    public function testReloadedFlightKeepsItsOwnSalesWindowAndOvernightDuration(): void
    {
        $flight = Flights::july(durationMinutes: 375);
        $this->storeFlight($flight);
        $flight->changeSalesRules(new SalesRules(10, 90, 30), new DateTimeImmutable('2026-07-01 17:30:00 UTC'));
        self::repository()->save($flight);

        self::bootKernel();
        $reloaded = self::repository()->get($flight->id);
        self::assertSame(375, $reloaded->durationMinutes);
        self::assertSame('2026-08-01 00:15:00 UTC', $reloaded->arrival()->format('Y-m-d H:i:s e'));
        self::assertEquals(new SalesRules(10, 90, 30), $reloaded->rules);

        $this->expectException(DomainException::class);
        $this->changePrice($reloaded, 120, new DateTimeImmutable('2026-07-21 18:00:00 UTC'));
    }

    public function testUnknownFlight(): void
    {
        $this->expectException(OutOfBoundsException::class);
        self::repository()->get(Flights::july()->id);
    }

    private function storeFlight(AirFlight $flight, AircraftModel ...$otherModels): void
    {
        self::connection()->transactional(function () use ($flight, $otherModels): void {
            $this->storeCatalog($flight, $flight->aircraftModel, ...$otherModels);
            self::repository()->add($flight);
        });
    }

    private function storeCatalog(AirFlight $flight, AircraftModel ...$models): void
    {
        $loader = self::service(FixturesLoader::class);
        $cities = self::service(CityRepositoryInterface::class);
        $cities->add($flight->from);
        $cities->add($flight->to);
        $loader->addAirline($flight->airline);
        foreach ($models as $model) {
            $loader->addModel($model);
        }
        $loader->addSalesRules(new SalesRules(14, 150, 60));
    }

    private function changePrice(AirFlight $flight, int $usd, ?DateTimeImmutable $now = null): void
    {
        $flight->edit(
            $flight->departure,
            $flight->aircraftModel,
            ['economy' => new TicketPrice($usd)],
            $now ?? new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );
    }

    private static function repository(): AirFlightRepositoryInterface
    {
        return self::service(AirFlightRepositoryInterface::class);
    }
}
