<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AirFlight\ValueObject;

use DateTimeImmutable;

final readonly class SalesWindow
{
    public function __construct(
        public DateTimeImmutable $opensAt,
        public DateTimeImmutable $closesAt,
        public DateTimeImmutable $seatClosesAt,
    ) {
    }

    public function hasOpened(DateTimeImmutable $now): bool
    {
        return $now >= $this->opensAt;
    }

    public function isOpen(DateTimeImmutable $now): bool
    {
        return $this->hasOpened($now) && !$this->hasClosed($now);
    }

    public function hasClosed(DateTimeImmutable $now): bool
    {
        return $now >= $this->closesAt;
    }
}
