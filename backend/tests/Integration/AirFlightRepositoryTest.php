<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Money;
use App\FlightSchedule\Domain\AirFlight\SalesRules;
use App\FlightSchedule\Domain\City\City;
use App\FlightSchedule\Domain\Contract\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\Exception\AirFlightVersionConflict;
use App\FlightSchedule\Infrastructure\Persistence\Repository\CatalogRepository;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\Flights;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DomainException;
use LogicException;
use OutOfBoundsException;

final class AirFlightRepositoryTest extends DatabaseTestCase
{
    public function testRoundTrip(): void
    {
        $original = Flights::july();
        $newModel = Flights::twoClassModel();
        $this->storeFlight($original, $newModel);
        $db = self::connection();
        self::assertSame(1, $db->fetchOne('SELECT version FROM air_flight'));

        $db->transactional(function () use ($original, $newModel): void {
            $flight = self::repository()->get($original->id, 1);
            self::assertEquals($original, $flight);
            $flight->edit(
                departure: new DateTimeImmutable('2026-07-31 20:00:00 UTC'),
                model: $newModel,
                prices: ['economy' => new Money(120), 'business' => new Money(250)],
                now: new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
            );
            self::repository()->save($flight);
            self::assertSame(2, $flight->version);
        });

        self::bootKernel();
        $reloaded = self::repository()->get($original->id);
        self::assertSame($original->id, $reloaded->id);
        self::assertSame(2, $reloaded->version);
        self::assertEquals($original->from, $reloaded->from);
        self::assertEquals($original->to, $reloaded->to);
        self::assertSame('Белград', $reloaded->from->name);
        self::assertSame('Москва', $reloaded->to->name);
        self::assertEquals($original->airline, $reloaded->airline);
        self::assertEquals($original->rules, $reloaded->rules);
        self::assertSame('2026-07-31 20:00:00 UTC', $reloaded->departure->format('Y-m-d H:i:s e'));
        self::assertSame('2026-07-31 21:30:00 UTC', $reloaded->arrival()->format('Y-m-d H:i:s e'));
        self::assertEquals($newModel, $reloaded->model);
        self::assertEquals(['economy' => new Money(120), 'business' => new Money(250)], $reloaded->prices);
        self::assertSame(1, self::connection()->fetchOne('SELECT COUNT(*) FROM air_flight'));
        self::assertSame(2, self::connection()->fetchOne('SELECT version FROM air_flight'));
        self::assertSame(14, self::connection()->fetchOne('SELECT open_days FROM sales_policy WHERE id = 1'));
    }

    public function testCityRequiresAVersionFourUuid(): void
    {
        $city = new City('b0458817-2dc5-7eea-90db-f2b28eab4a44', 'Белград', 'Europe/Belgrade');

        try {
            self::catalog()->addCity($city);
            self::fail('The city table must reject a version 7 UUID.');
        } catch (DriverException $error) {
            self::assertSame('23514', $error->getSQLState());
        }
    }

    public function testModelReplacementsKeepBothPricesAcrossReloads(): void
    {
        $flight = Flights::july();
        $economyOnly = $flight->model;
        $businessOnly = Flights::businessOnlyModel();
        $both = Flights::twoClassModel();
        $prices = ['economy' => new Money(120), 'business' => new Money(250)];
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
            $flight = self::repository()->get($flight->id, $flight->version);
            self::assertEquals($model, $flight->model);
            self::assertEquals($prices, $flight->prices);
            self::assertEquals($available, $flight->pricesForCurrentAircraftModel());
        }
    }

    public function testCatalogLayoutLimitsAvailablePricesWithoutLosingTheOtherPrice(): void
    {
        $flight = Flights::july();
        $catalogModel = $flight->model;
        $this->storeCatalog($flight, $catalogModel);
        $flight->edit(
            $flight->departure,
            new AircraftModel($catalogModel->id, $catalogModel->name, Flights::twoClassModel()->capacities),
            ['business' => new Money(250)],
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );

        self::repository()->add($flight);
        self::bootKernel();
        $reloaded = self::repository()->get($flight->id, 1);

        self::assertEquals($catalogModel, $reloaded->model);
        self::assertEquals(['economy' => new Money(100)], $reloaded->pricesForCurrentAircraftModel());
        self::assertSame(250, $reloaded->prices['business']->usd);
    }

    public function testAddRequiresPricesForTheClassesInTheCatalog(): void
    {
        $flight = Flights::july();
        $model = new AircraftModel($flight->model->id, $flight->model->name, Flights::twoClassModel()->capacities);
        $this->storeCatalog($flight, $model);

        try {
            self::repository()->add($flight);
            self::fail('A missing business price must prevent the insert.');
        } catch (DomainException) {
            self::assertNull($flight->version);
            self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM air_flight'));
        }
    }

    public function testSaveKeepsThePreviousVersionIfACatalogClassHasNoPrice(): void
    {
        $flight = Flights::july();
        $both = Flights::twoClassModel();
        $this->storeFlight($flight, $both);
        $original = self::repository()->get($flight->id, 1);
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
            self::assertSame(1, $flight->version);
            self::assertEquals($original, self::repository()->get($flight->id, 1));
        }
    }

    public function testChangingOnlyTheOrderOfClassesKeepsTheVersion(): void
    {
        $flight = Flights::july();
        $model = Flights::twoClassModel();
        $flight->edit(
            $flight->departure,
            $model,
            ['economy' => new Money(120), 'business' => new Money(250)],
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

        self::assertSame(1, $flight->version);
        self::assertSame(1, self::connection()->fetchOne('SELECT version FROM air_flight'));
        self::assertEquals($model, self::repository()->get($flight->id, 1)->model);
    }

    public function testTheSameFlightCanBeSavedAgainWithoutReloading(): void
    {
        $flight = Flights::july();
        self::assertNull($flight->version);
        $this->storeFlight($flight);
        self::assertSame(1, $flight->version);

        $this->changePrice($flight, 120);
        self::assertSame(1, $flight->version);
        self::repository()->save($flight);
        self::assertSame(2, $flight->version);

        self::repository()->save($flight);
        self::assertSame(2, $flight->version);

        $this->changePrice($flight, 130);
        self::repository()->save($flight);
        self::assertSame(3, $flight->version);
        self::assertEquals($flight, self::repository()->get($flight->id));
    }

    public function testANewObjectWithTheSameIdCannotOverwriteAFlight(): void
    {
        $original = Flights::july();
        $this->storeFlight($original);
        $other = Flights::july(durationMinutes: 135);

        try {
            self::repository()->save($other);
            self::fail('A new object cannot update an existing flight.');
        } catch (LogicException) {
            self::assertNull($other->version);
            self::assertEquals($original, self::repository()->get($original->id));
        }
    }

    public function testDifferencesInReadOnlyFieldsDoNotChangeTheStoredFlightOrItsVersion(): void
    {
        $original = Flights::july();
        $this->storeFlight($original);
        $other = Flights::july(
            to: new City('87f9c149-d5a9-4d38-847c-3a36b599e2af', 'Алматы', 'Asia/Almaty'),
            durationMinutes: 135,
        );
        self::assertNotNull($original->version);
        $other->recordPersistedVersion($original->version);

        self::repository()->save($other);

        self::assertEquals($original, self::repository()->get($original->id));
        self::assertSame($original->version, $other->version);
    }

    public function testMovingDepartureUsesTheDurationStoredInTheDatabase(): void
    {
        $original = Flights::july(durationMinutes: 90);
        $this->storeFlight($original);
        $other = Flights::july(durationMinutes: 135);
        self::assertNotNull($original->version);
        $other->recordPersistedVersion($original->version);
        $other->edit(
            new DateTimeImmutable('2026-07-31 23:00:00 UTC'),
            $other->model,
            [],
            new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );

        self::repository()->save($other);

        $stored = self::repository()->get($original->id);
        self::assertSame(90, $stored->durationMinutes);
        self::assertSame('2026-08-01 00:30:00 UTC', $stored->arrival()->format('Y-m-d H:i:s e'));
        self::assertSame(2, $stored->version);
    }

    public function testPriceChangeInvalidatesThePreviousVersion(): void
    {
        $flight = Flights::july();
        $this->storeFlight($flight);
        $this->changePrice($flight, 120);
        self::repository()->save($flight);

        self::assertSame(120, self::repository()->get($flight->id, 2)->prices['economy']->usd);
        $this->expectException(AirFlightVersionConflict::class);
        self::repository()->get($flight->id, 1);
    }

    public function testSaveChecksTheVersionEvenAfterASuccessfulRead(): void
    {
        $original = Flights::july();
        $this->storeFlight($original);
        $first = self::repository()->get($original->id, 1);
        $second = self::repository()->get($original->id, 1);
        $this->changePrice($first, 120);
        $this->changePrice($second, 130);
        self::repository()->save($first);

        try {
            self::repository()->save($second);
            self::fail('A stale update must fail.');
        } catch (AirFlightVersionConflict) {
            self::assertSame(2, $first->version);
            self::assertSame(1, $second->version);
            self::assertSame(120, self::repository()->get($original->id, 2)->prices['economy']->usd);
        }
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
                self::assertSame(120, self::repository()->get($flight->id, 2)->prices['economy']->usd);
                self::repository()->add($duplicate);
            });
            self::fail('A duplicate flight ID must fail.');
        } catch (UniqueConstraintViolationException) {
            self::assertNull($duplicate->version);
            self::bootKernel();
            self::assertSame(100, self::repository()->get($flight->id, 1)->prices['economy']->usd);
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
        self::assertSame([$flight->model->id], $db->fetchFirstColumn('SELECT model_id FROM capacity'));
    }

    public function testDeletingAModelUsedByAFlightIsBlockedAndKeepsItsCapacities(): void
    {
        $flight = Flights::july();
        $this->storeFlight($flight);

        try {
            self::connection()->delete('aircraft_model', ['id' => $flight->model->id]);
            self::fail('A flight must prevent deletion of its aircraft model.');
        } catch (ForeignKeyConstraintViolationException) {
            self::assertEquals($flight, self::repository()->get($flight->id));
        }
    }

    public function testCapacityFailureRollsBackTheWholeModel(): void
    {
        $model = Flights::twoClassModel();
        // The second capacity exceeds the range of PostgreSQL INTEGER.
        $oversized = new AircraftModel($model->id, $model->name, ['economy' => 150, 'business' => 2_147_483_648]);

        try {
            self::catalog()->addModel($oversized);
            self::fail('The database must reject the second capacity.');
        } catch (DriverException $error) {
            self::assertSame('22003', $error->getSQLState());
        }

        self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM aircraft_model'));
        self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM capacity'));
    }

    public function testReloadedFlightKeepsItsOwnSalesWindowAndOvernightDuration(): void
    {
        $flight = Flights::july(durationMinutes: 375);
        $this->storeFlight($flight);
        $flight->changeSalesRules(new SalesRules(10, 90, 30), new DateTimeImmutable('2026-07-01 17:30:00 UTC'));
        self::repository()->save($flight);

        self::bootKernel();
        $reloaded = self::repository()->get($flight->id, 2);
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
            $this->storeCatalog($flight, $flight->model, ...$otherModels);
            self::repository()->add($flight);
        });
    }

    private function storeCatalog(AirFlight $flight, AircraftModel ...$models): void
    {
        $catalog = self::catalog();
        $catalog->addCity($flight->from);
        $catalog->addCity($flight->to);
        $catalog->addAirline($flight->airline);
        foreach ($models as $model) {
            $catalog->addModel($model);
        }
        $catalog->addSalesRules(new SalesRules(14, 150, 60));
    }

    private function changePrice(AirFlight $flight, int $usd, ?DateTimeImmutable $now = null): void
    {
        $flight->edit(
            $flight->departure,
            $flight->model,
            ['economy' => new Money($usd)],
            $now ?? new DateTimeImmutable('2026-07-01 17:30:00 UTC'),
        );
    }

    private static function catalog(): CatalogRepository
    {
        return self::service(CatalogRepository::class);
    }

    private static function repository(): AirFlightRepositoryInterface
    {
        return self::service(AirFlightRepositoryInterface::class);
    }
}
