<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AirFlight;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\AircraftModel\ServiceClass;
use App\FlightSchedule\Domain\Airline\Airline;
use App\FlightSchedule\Domain\City\City;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AirFlight
{
    public private(set) ?int $version = null;
    public private(set) AircraftModel $model;
    public private(set) DateTimeImmutable $departure;

    /** @var array<string, Money> Includes prices for classes absent from the current model. */
    public private(set) array $prices;

    /** @param array<array-key, mixed> $prices Each service class must have a Money value. */
    public function __construct(
        public readonly string $id,
        public readonly City $from,
        public readonly City $to,
        public readonly Airline $airline,
        AircraftModel $model,
        DateTimeImmutable $departure,
        public readonly int $durationMinutes,
        array $prices,
        public private(set) SalesRules $rules,
    ) {
        if ($from->id === $to->id) {
            throw new DomainException('Города вылета и прилёта должны различаться.');
        }

        if ($durationMinutes <= 0) {
            throw new DomainException('Длительность перелёта должна быть больше нуля.');
        }

        $this->validateAndApplyChanges($departure, $model, $prices);
    }

    /** @internal Only the persistence layer can confirm the version of a stored flight. */
    public function recordPersistedVersion(int $version): void
    {
        if ($version < 1) {
            throw new DomainException('Версия рейса должна быть положительной.');
        }

        $this->version = $version;
    }

    public function arrival(): DateTimeImmutable
    {
        return $this->departure->add(new DateInterval("PT{$this->durationMinutes}M"));
    }

    public function window(): SalesWindow
    {
        return $this->rules->createSalesWindow($this->departure);
    }

    /** @return array<string, Money> */
    public function pricesForCurrentAircraftModel(): array
    {
        return array_intersect_key($this->prices, $this->model->capacities);
    }

    /** @param array<array-key, mixed> $prices Money per service class. Omitted classes keep their previous prices. */
    public function edit(
        DateTimeImmutable $departure,
        AircraftModel $model,
        array $prices,
        DateTimeImmutable $now,
    ): void {
        $this->assertEditable($now);

        $newWindow = $this->rules->createSalesWindow($departure);
        if ($newWindow->hasClosed($now)) {
            throw new DomainException('По новому времени вылета продажи уже закрыты.');
        }

        $this->validateAndApplyChanges($departure, $model, $prices + $this->prices);
    }

    public function changeSalesRules(SalesRules $rules, DateTimeImmutable $now): void
    {
        $this->assertEditable($now);

        $this->rules = $rules;
    }

    private function assertEditable(DateTimeImmutable $now): void
    {
        if ($this->window()->hasOpened($now)) {
            throw new DomainException('С момента открытия продаж изменять рейс нельзя.');
        }
    }

    /** @param array<array-key, mixed> $prices */
    private function validateAndApplyChanges(DateTimeImmutable $departure, AircraftModel $model, array $prices): void
    {
        // References in the input array could otherwise change prices after sales open.
        $validatedPrices = [];
        foreach ($prices as $class => $price) {
            if (!is_string($class) || ServiceClass::tryFrom($class) === null) {
                throw new DomainException('Неизвестный класс обслуживания.');
            }

            if (!$price instanceof Money) {
                throw new DomainException(sprintf('Укажите цену для класса «%s».', $class));
            }

            $validatedPrices[$class] = $price;
        }

        $missingClass = array_key_first(array_diff_key($model->capacities, $validatedPrices));
        if ($missingClass !== null) {
            throw new DomainException(sprintf('Укажите цену для класса «%s».', $missingClass));
        }

        $this->departure = $departure->setTimezone(new DateTimeZone('UTC'));
        $this->model = $model;
        $this->prices = $validatedPrices;
    }
}
