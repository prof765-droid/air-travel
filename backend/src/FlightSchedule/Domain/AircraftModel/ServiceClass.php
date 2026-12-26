<?php

declare(strict_types=1);

namespace App\FlightSchedule\Domain\AircraftModel;

enum ServiceClass: string
{
    case Economy = 'economy';
    case Business = 'business';
}
