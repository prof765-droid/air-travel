<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Repository;

use App\FlightSchedule\Domain\AircraftModel\ServiceClass;
use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Repository\AirFlightRepositoryInterface;
use App\FlightSchedule\Domain\City\City;
use App\FlightSchedule\Infrastructure\Persistence\Serializer\AirFlightSerializer;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use DomainException;
use OutOfBoundsException;
use UnexpectedValueException;

final readonly class AirFlightRepository implements AirFlightRepositoryInterface
{
    private const string SELECT_FLIGHT = <<<'SQL'
        SELECT f.*, origin.name AS from_name, origin.zone AS from_zone,
               destination.name AS to_name, destination.zone AS to_zone,
               a.name AS airline_name, m.name AS model_name, c.service_class, c.seats
        FROM air_flight f
        JOIN city origin ON origin.id = f.from_id
        JOIN city destination ON destination.id = f.to_id
        JOIN airline a ON a.id = f.airline_id
        JOIN aircraft_model m ON m.id = f.model_id
        JOIN capacity c ON c.model_id = f.model_id
        SQL;

    public function __construct(
        private Connection $db,
        private AirFlightSerializer $serializer,
    ) {
    }

    public function add(AirFlight $flight): void
    {
        $this->assertCatalogClassesHavePrices($flight);
        $this->db->insert('air_flight', $this->serializer->serialize($flight));
    }

    public function get(string $id): AirFlight
    {
        $rows = $this->db->fetchAllAssociative(self::SELECT_FLIGHT.' WHERE f.id = :id', ['id' => $id]);

        if ($rows === []) {
            throw new OutOfBoundsException(sprintf('Flight "%s" not found.', $id));
        }

        return $this->serializer->deserialize($rows);
    }

    public function findByRoute(City $from, City $to, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $utc = new DateTimeZone('UTC');
        $rows = $this->db->iterateAssociative(
            self::SELECT_FLIGHT.'
            WHERE f.from_id = :origin AND f.to_id = :destination
              AND f.departure_at >= :start AND f.departure_at < :end',
            [
                'origin' => $from->id,
                'destination' => $to->id,
                'start' => $start->setTimezone($utc)->format('Y-m-d H:i:s.u'),
                'end' => $end->setTimezone($utc)->format('Y-m-d H:i:s.u'),
            ],
        );

        $byFlight = [];
        foreach ($rows as $row) {
            if (!is_string($row['id'])) {
                throw new UnexpectedValueException('Expected a flight ID.');
            }
            $byFlight[$row['id']][] = $row;
        }

        return array_map($this->serializer->deserialize(...), array_values($byFlight));
    }

    public function save(AirFlight $flight): void
    {
        $this->assertCatalogClassesHavePrices($flight);

        $updated = $this->db->executeStatement(<<<'SQL'
            UPDATE air_flight
            SET model_id = :model_id,
                departure_at = :departure_at,
                arrival_at = CAST(:departure_at AS timestamp) + (arrival_at - departure_at),
                prices = :prices,
                open_days = :open_days,
                close_minutes = :close_minutes,
                seat_minutes = :seat_minutes
            WHERE id = :id
            SQL, $this->serializer->serialize($flight));

        if ((int) $updated === 0) {
            throw new OutOfBoundsException(sprintf('Flight "%s" not found.', $flight->id));
        }
    }

    private function assertCatalogClassesHavePrices(AirFlight $flight): void
    {
        if (count($flight->prices) === count(ServiceClass::cases())) {
            return;
        }

        // A caller may supply a model with the right ID but a different set of classes.
        $classes = $this->db->fetchFirstColumn(
            'SELECT service_class FROM capacity WHERE model_id = ?',
            [$flight->aircraftModel->id],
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
