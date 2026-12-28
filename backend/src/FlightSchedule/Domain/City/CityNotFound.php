<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\City;

use OutOfBoundsException;

final class CityNotFound extends OutOfBoundsException
{
    public function __construct(string $id)
    {
        parent::__construct(sprintf('City "%s" not found.', $id));
    }
}
