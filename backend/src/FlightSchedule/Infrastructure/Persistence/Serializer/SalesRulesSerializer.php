<?php

declare(strict_types=1);

namespace App\FlightSchedule\Infrastructure\Persistence\Serializer;

use App\FlightSchedule\Domain\AirFlight\ValueObject\SalesRules;

final class SalesRulesSerializer
{
    /** @return array{open_days: int, close_minutes: int, seat_minutes: int} */
    public function serialize(SalesRules $rules): array
    {
        return [
            'open_days' => $rules->openDays,
            'close_minutes' => $rules->closeMinutes,
            'seat_minutes' => $rules->seatMinutes,
        ];
    }

    /** @param array{open_days: int, close_minutes: int, seat_minutes: int} $row */
    public function deserialize(array $row): SalesRules
    {
        return new SalesRules($row['open_days'], $row['close_minutes'], $row['seat_minutes']);
    }
}
