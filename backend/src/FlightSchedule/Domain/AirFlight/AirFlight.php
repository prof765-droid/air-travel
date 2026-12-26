<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AirFlight;

use App\FlightSchedule\Domain\AircraftModel\AircraftModel;
use App\FlightSchedule\Domain\Airline\Airline;
use App\FlightSchedule\Domain\City\City;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AirFlight
{
    public private(set) AircraftModel $model;
    public private(set) DateTimeImmutable $departure;

    /** @var array<string, Money> */
    public private(set) array $prices;

    /** @param array<string, Money> $prices */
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

        $this->applyChanges($departure, $model, $prices);
    }

    public function arrival(): DateTimeImmutable
    {
        return $this->departure->add(new DateInterval("PT{$this->durationMinutes}M"));
    }

    public function window(): SalesWindow
    {
        return $this->rules->createSalesWindow($this->departure);
    }

    /** @param array<string, Money> $prices */
    public function revise(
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

        $this->applyChanges($departure, $model, $prices);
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

    /** @param array<string, Money> $prices */
    private function applyChanges(DateTimeImmutable $departure, AircraftModel $model, array $prices): void
    {
        if (array_diff_key($prices, $model->capacities) !== []) {
            throw new DomainException('Указана цена для класса, которого нет у выбранной модели.');
        }

        // References in the input array could otherwise change prices after sales open.
        $validatedPrices = [];
        foreach (array_keys($model->capacities) as $class) {
            $price = $prices[$class] ?? null;
            if (!$price instanceof Money) {
                throw new DomainException(sprintf('Укажите цену для класса «%s».', $class));
            }

            $validatedPrices[$class] = $price;
        }

        $this->departure = $departure->setTimezone(new DateTimeZone('UTC'));
        $this->model = $model;
        $this->prices = $validatedPrices;
    }
}
