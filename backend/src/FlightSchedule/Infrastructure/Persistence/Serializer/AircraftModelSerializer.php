<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Serializer;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;

final class AircraftModelSerializer
{
    /**
     * @return array{
     *     model: array{id: string, name: string},
     *     capacities: list<array{model_id: string, service_class: string, seats: int}>
     * }
     */
    public function serialize(AircraftModel $model): array
    {
        $capacities = [];
        foreach ($model->capacities as $class => $seats) {
            $capacities[] = ['model_id' => $model->id, 'service_class' => $class, 'seats' => $seats];
        }

        return [
            'model' => ['id' => $model->id, 'name' => $model->name],
            'capacities' => $capacities,
        ];
    }

    /**
     * @param array{
     *     model: array{id: string, name: string},
     *     capacities: list<array{service_class: string, seats: int}>
     * } $data
     */
    public function deserialize(array $data): AircraftModel
    {
        return new AircraftModel(
            id: $data['model']['id'],
            name: $data['model']['name'],
            capacities: array_column($data['capacities'], 'seats', 'service_class'),
        );
    }
}
