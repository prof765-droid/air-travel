<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Serializer;

use App\FlightSchedule\Domain\AirFlight\AirFlight;
use App\FlightSchedule\Domain\AirFlight\Money;
use DateTimeImmutable;
use DateTimeZone;

final readonly class AirFlightSerializer
{
    public function __construct(
        private CitySerializer $cities,
        private AirlineSerializer $airlines,
        private AircraftModelSerializer $models,
        private SalesRulesSerializer $rules,
    ) {
    }

    /** @return array<string, string|int|null> */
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
        $row = $rows[0];
        $utc = new DateTimeZone('UTC');
        $departure = new DateTimeImmutable($row['departure_at'], $utc);
        $arrival = new DateTimeImmutable($row['arrival_at'], $utc);
        $prices = [];
        foreach (json_decode($row['prices'], true, flags: JSON_THROW_ON_ERROR) as $class => $usd) {
            $prices[$class] = new Money($usd);
        }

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
            prices: $prices,
            rules: $this->rules->deserialize($row),
        );
        $flight->recordPersistedVersion($row['version']);

        return $flight;
    }
}
