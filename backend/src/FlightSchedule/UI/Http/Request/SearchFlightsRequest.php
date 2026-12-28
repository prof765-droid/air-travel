<?php

declare(strict_types=1);

namespace App\FlightSchedule\UI\Http\Request;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\UuidV4;

final readonly class SearchFlightsRequest
{
    private function __construct(
        public string $from,
        public string $to,
        public string $date,
        public int $seats,
    ) {
    }

    public static function fromRequest(Request $request): ?self
    {
        $query = $request->query->all();
        $from = $query['from'] ?? null;
        $to = $query['to'] ?? null;
        $date = $query['date'] ?? null;
        $seats = self::seatCount($query['seats'] ?? null);

        if (!is_string($from) || !UuidV4::isValid($from)
            || !is_string($to) || !UuidV4::isValid($to)
            || strcasecmp($from, $to) === 0
            || !is_string($date) || !self::isValidDate($date)
            || $seats === null) {
            return null;
        }

        return new self(strtolower($from), strtolower($to), $date, $seats);
    }

    private static function isValidDate(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function seatCount(mixed $value): ?int
    {
        if (!is_string($value) || !ctype_digit($value)) {
            return null;
        }

        $seats = filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT);

        return is_int($seats) && $seats > 0 ? $seats : null;
    }
}
