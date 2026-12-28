<?php

declare(strict_types=1);

namespace App\Tests\Domain;

use App\FlightSchedule\Domain\AirFlight\ValueObject\SalesRules;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SalesRulesTest extends TestCase
{
    public function testWindow(): void
    {
        $rules = new SalesRules(30, 120, 90);
        $window = $rules->createSalesWindow(new DateTimeImmutable('2026-07-31 18:00:00 UTC'));

        self::assertSame('2026-07-01 18:00:00 UTC', $window->opensAt->format('Y-m-d H:i:s e'));
        self::assertSame('2026-07-31 16:00:00 UTC', $window->closesAt->format('Y-m-d H:i:s e'));
        self::assertSame('2026-07-31 16:30:00 UTC', $window->seatClosesAt->format('Y-m-d H:i:s e'));
    }

    public function testOneMinuteWindowWithSeatSelectionUntilDeparture(): void
    {
        $rules = new SalesRules(1, 1439, 0);
        $window = $rules->createSalesWindow(new DateTimeImmutable('2026-08-01 00:30:00+05:00'));

        self::assertSame('2026-07-30 19:30:00 UTC', $window->opensAt->format('Y-m-d H:i:s e'));
        self::assertSame('2026-07-30 19:31:00 UTC', $window->closesAt->format('Y-m-d H:i:s e'));
        self::assertSame('2026-07-31 19:30:00 UTC', $window->seatClosesAt->format('Y-m-d H:i:s e'));
    }

    /** @param array{bool, bool, bool} $expected */
    #[DataProvider('boundaries')]
    public function testBoundary(string $time, array $expected): void
    {
        $rules = new SalesRules(30, 120, 90);
        $window = $rules->createSalesWindow(new DateTimeImmutable('2026-07-31 18:00:00 UTC'));
        $now = new DateTimeImmutable($time);

        self::assertSame($expected, [
            $window->hasOpened($now),
            $window->isOpen($now),
            $window->hasClosed($now),
        ]);
    }

    /** @return iterable<string, array{string, array{bool, bool, bool}}> */
    public static function boundaries(): iterable
    {
        yield 'one second before opening' => ['2026-07-01 17:59:59 UTC', [false, false, false]];
        yield 'at opening' => ['2026-07-01 18:00:00 UTC', [true, true, false]];
        yield 'one second before closing' => ['2026-07-31 15:59:59 UTC', [true, true, false]];
        yield 'at closing' => ['2026-07-31 16:00:00 UTC', [true, false, true]];
    }

    #[DataProvider('invalidIntervals')]
    public function testRejectsInvalidIntervals(int $openDays, int $closeMinutes, int $seatMinutes): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SalesRules($openDays, $closeMinutes, $seatMinutes);
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function invalidIntervals(): iterable
    {
        yield 'seat selection ends a minute too early' => [30, 120, 91];
        yield 'sales close a minute too late' => [30, 119, 90];
        yield 'sales open and close together' => [1, 1440, 90];
        yield 'sales open after closing' => [1, 1441, 90];
        yield 'seat selection ends after departure' => [30, 120, -1];
    }
}
