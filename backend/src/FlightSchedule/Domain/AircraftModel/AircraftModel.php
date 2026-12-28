<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AircraftModel;

use DomainException;

final readonly class AircraftModel
{
    /** @var non-empty-array<string, positive-int> */
    public array $capacities;

    /** @param array<array-key, mixed> $capacities Each service class must have a positive integer seat count. */
    public function __construct(
        public string $id,
        public string $name,
        array $capacities,
    ) {
        if ($capacities === []) {
            throw new DomainException('У модели самолёта должен быть хотя бы один класс обслуживания.');
        }

        $validated = [];
        foreach ($capacities as $class => $seats) {
            if (!is_string($class) || ServiceClass::tryFrom($class) === null) {
                throw new DomainException('Неизвестный класс обслуживания.');
            }

            if (!is_int($seats) || $seats <= 0) {
                throw new DomainException('Количество мест в каждом классе должно быть положительным целым числом.');
            }

            $validated[$class] = $seats;
        }

        $this->capacities = $validated;
    }

    public function totalCapacity(): int
    {
        return array_sum($this->capacities);
    }
}
