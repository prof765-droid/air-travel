<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Repository;

use App\FlightSchedule\Domain\AircraftModel\ServiceClass;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\Contract\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\Exception\AirFlightVersionConflict;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AirFlightSerializer;
use Doctrine\DBAL\Connection;
use DomainException;
use LogicException;
use OutOfBoundsException;
use UnexpectedValueException;

final readonly class AirFlightRepository implements AirFlightRepositoryInterface
{
    public function __construct(
        private Connection $db,
        private AirFlightSerializer $serializer,
    ) {
    }

    public function add(AirFlight $flight): void
    {
        $this->assertCatalogClassesHavePrices($flight);
        $version = $this->db->fetchOne(<<<'SQL'
            INSERT INTO air_flight (id, from_id, to_id, airline_id, model_id, departure_at, arrival_at,
                                    prices, open_days, close_minutes, seat_minutes)
            VALUES (:id, :from_id, :to_id, :airline_id, :model_id, :departure_at, :arrival_at,
                    :prices, :open_days, :close_minutes, :seat_minutes)
            RETURNING version
            SQL, $this->serializer->serialize($flight));

        $flight->recordPersistedVersion(self::readVersion($version));
    }

    public function get(string $id, ?int $expectedVersion = null): AirFlight
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT f.*, origin.name AS from_name, origin.zone AS from_zone,
                   destination.name AS to_name, destination.zone AS to_zone,
                   a.name AS airline_name, m.name AS model_name, c.service_class, c.seats
            FROM air_flight f
            JOIN city origin ON origin.id = f.from_id
            JOIN city destination ON destination.id = f.to_id
            JOIN airline a ON a.id = f.airline_id
            JOIN aircraft_model m ON m.id = f.model_id
            JOIN capacity c ON c.model_id = f.model_id
            WHERE f.id = :id
            SQL, ['id' => $id]);

        if ($rows === []) {
            throw new OutOfBoundsException(sprintf('Flight "%s" not found.', $id));
        }
        if ($expectedVersion !== null && self::readVersion($rows[0]['version']) !== $expectedVersion) {
            throw new AirFlightVersionConflict($id, $expectedVersion);
        }

        return $this->serializer->deserialize($rows);
    }

    public function save(AirFlight $flight): void
    {
        $expectedVersion = $flight->version;
        if ($expectedVersion === null) {
            throw new LogicException('Use add() to store a new flight.');
        }

        $this->assertCatalogClassesHavePrices($flight);

        // Compare JSONB in PostgreSQL so a different key order keeps the same version.
        $version = $this->db->fetchOne(<<<'SQL'
            UPDATE air_flight
            SET model_id = :model_id,
                departure_at = :departure_at,
                arrival_at = CAST(:departure_at AS timestamp) + (arrival_at - departure_at),
                prices = :prices,
                open_days = :open_days,
                close_minutes = :close_minutes,
                seat_minutes = :seat_minutes,
                version = CASE WHEN
                    (model_id, departure_at, prices, open_days, close_minutes, seat_minutes)
                    IS DISTINCT FROM
                    (:model_id, :departure_at, :prices, :open_days, :close_minutes, :seat_minutes)
                    THEN version + 1 ELSE version END
            WHERE id = :id AND version = :version
            RETURNING version
            SQL, $this->serializer->serialize($flight));

        if ($version === false) {
            throw new AirFlightVersionConflict($flight->id, $expectedVersion);
        }

        $flight->recordPersistedVersion(self::readVersion($version));
    }

    private static function readVersion(mixed $version): int
    {
        if (!is_int($version)) {
            throw new UnexpectedValueException('Expected an integer flight version.');
        }

        return $version;
    }

    private function assertCatalogClassesHavePrices(AirFlight $flight): void
    {
        if (count($flight->prices) === count(ServiceClass::cases())) {
            return;
        }

        // A caller may supply a model with the right ID but a different set of classes.
        $classes = $this->db->fetchFirstColumn(
            'SELECT service_class FROM capacity WHERE model_id = ?',
            [$flight->model->id],
        );
        foreach ($classes as $class) {
            if (!is_string($class)) {
                throw new UnexpectedValueException('Expected a string service class.');
            }
            if (!isset($flight->prices[$class])) {
                throw new DomainException(sprintf('Укажите цену для класса «%s».', $class));
            }
        }
    }
}
