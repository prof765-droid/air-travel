<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AirFlight\ValueObject;

use DateInterval;
use DateInvalidOperationException;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class SalesRules
{
    private const int MINUTES_PER_DAY = 24 * 60;
    private const int MIN_CLOSING_GAP_MINUTES = 30;

    public function __construct(
        public int $openDays,
        public int $closeMinutes,
        public int $seatMinutes,
    ) {
        if ($openDays * self::MINUTES_PER_DAY <= $closeMinutes) {
            throw new InvalidArgumentException('Продажи должны открываться раньше, чем закрываются.');
        }

        if ($closeMinutes - $seatMinutes < self::MIN_CLOSING_GAP_MINUTES) {
            throw new InvalidArgumentException(sprintf(
                'После закрытия продаж на выбор кресел должно оставаться минимум %d минут.',
                self::MIN_CLOSING_GAP_MINUTES,
            ));
        }

        if ($seatMinutes < 0) {
            throw new InvalidArgumentException('Платный выбор кресел не может заканчиваться после вылета.');
        }
    }

    /**
     * @throws DateInvalidOperationException
     */
    public function createSalesWindow(DateTimeImmutable $departure): SalesWindow
    {
        $departure = $departure->setTimezone(new DateTimeZone('UTC'));

        return new SalesWindow(
            opensAt: $departure->sub(new DateInterval("P{$this->openDays}D")),
            closesAt: $departure->sub(new DateInterval("PT{$this->closeMinutes}M")),
            seatClosesAt: $departure->sub(new DateInterval("PT{$this->seatMinutes}M")),
        );
    }
}
