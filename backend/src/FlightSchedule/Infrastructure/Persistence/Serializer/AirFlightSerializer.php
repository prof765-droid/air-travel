<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Serializer;

use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Money;
use DateTimeImmutable;
use DateTimeZone;
use stdClass;
use UnexpectedValueException;

final readonly class AirFlightSerializer
{
    public function __construct(
        private CitySerializer $cities,
        private AirlineSerializer $airlines,
        private AircraftModelSerializer $models,
        private SalesRulesSerializer $rules,
    ) {
    }

    /**
     * @return array{
     *     id: string, version: int|null, from_id: string, to_id: string, airline_id: string, model_id: string,
     *     departure_at: string, arrival_at: string, prices: string,
     *     open_days: int, close_minutes: int, seat_minutes: int
     * }
     */
    public function serialize(AirFlight $flight): array
    {
        // Keep every configured price so a later model change can restore the class.
        $prices = array_map(static fn (Money $price): int => $price->usd, $flight->prices);

        return [
            'id' => $flight->id,
            'version' => $flight->version,
            'from_id' => $flight->from->id,
            'to_id' => $flight->to->id,
            'airline_id' => $flight->airline->id,
            'model_id' => $flight->model->id,
            'departure_at' => $flight->departure->format('Y-m-d H:i:s'),
            'arrival_at' => $flight->arrival()->format('Y-m-d H:i:s'),
            'prices' => json_encode($prices, JSON_THROW_ON_ERROR),
            ...$this->rules->serialize($flight->rules),
        ];
    }

    /** @param non-empty-list<array<string, mixed>> $rows One row per service class of the same flight. */
    public function deserialize(array $rows): AirFlight
    {
        self::assertRowTypes($rows);
        $row = $rows[0];
        $utc = new DateTimeZone('UTC');
        $departure = new DateTimeImmutable($row['departure_at'], $utc);
        $arrival = new DateTimeImmutable($row['arrival_at'], $utc);

        $flight = new AirFlight(
            id: $row['id'],
            from: $this->cities->deserialize([
                'id' => $row['from_id'], 'name' => $row['from_name'], 'zone' => $row['from_zone'],
            ]),
            to: $this->cities->deserialize([
                'id' => $row['to_id'], 'name' => $row['to_name'], 'zone' => $row['to_zone'],
            ]),
            airline: $this->airlines->deserialize(['id' => $row['airline_id'], 'name' => $row['airline_name']]),
            model: $this->models->deserialize([
                'model' => ['id' => $row['model_id'], 'name' => $row['model_name']],
                'capacities' => $rows,
            ]),
            departure: $departure,
            durationMinutes: intdiv($arrival->getTimestamp() - $departure->getTimestamp(), 60),
            prices: self::deserializePrices($row['prices']),
            rules: $this->rules->deserialize($row),
        );
        $flight->recordPersistedVersion($row['version']);

        return $flight;
    }

    /**
     * @param non-empty-list<array<string, mixed>> $rows
     *
     * @phpstan-assert non-empty-list<array{
     *     id: string, version: int, from_id: string, from_name: string, from_zone: string,
     *     to_id: string, to_name: string, to_zone: string, airline_id: string, airline_name: string,
     *     model_id: string, model_name: string, service_class: string, seats: int,
     *     departure_at: string, arrival_at: string, prices: string,
     *     open_days: int, close_minutes: int, seat_minutes: int
     * }> $rows
     */
    private static function assertRowTypes(array $rows): void
    {
        foreach ($rows as $row) {
            foreach ([
                'id', 'from_id', 'from_name', 'from_zone', 'to_id', 'to_name', 'to_zone',
                'airline_id', 'airline_name', 'model_id', 'model_name', 'service_class',
                'departure_at', 'arrival_at', 'prices',
            ] as $field) {
                if (!is_string($row[$field] ?? null)) {
                    throw new UnexpectedValueException(sprintf('Expected a string in "%s".', $field));
                }
            }

            foreach (['version', 'seats', 'open_days', 'close_minutes', 'seat_minutes'] as $field) {
                if (!is_int($row[$field] ?? null)) {
                    throw new UnexpectedValueException(sprintf('Expected an integer in "%s".', $field));
                }
            }
        }
    }

    /** @return array<string, Money> */
    private static function deserializePrices(string $json): array
    {
        $amounts = json_decode($json, flags: JSON_THROW_ON_ERROR);
        if (!$amounts instanceof stdClass) {
            throw new UnexpectedValueException('Expected a JSON object in "prices".');
        }

        $prices = [];
        foreach ((array) $amounts as $class => $usd) {
            if (!is_string($class) || !is_int($usd)) {
                throw new UnexpectedValueException('Expected integer amounts keyed by service class in "prices".');
            }
            $prices[$class] = new Money($usd);
        }

        return $prices;
    }
}
