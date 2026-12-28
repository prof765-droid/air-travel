<?php

declare(strict_types=1);

namespace App\FlightSchedule\UI\Http\Controller;

use App\FlightSchedule\Application\SearchFlights\SearchFlightsHandler;
use App\FlightSchedule\Domain\City\CityNotFound;
use App\FlightSchedule\UI\Http\Request\SearchFlightsRequest;
use App\FlightSchedule\UI\Http\Response\FlightResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/flights', name: 'search_flights', methods: ['GET'])]
final readonly class SearchFlightsController
{
    public function __construct(private SearchFlightsHandler $handler)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $filter = SearchFlightsRequest::fromRequest($request);
        if ($filter === null) {
            return self::invalidFilter();
        }

        try {
            $flights = $this->handler->handle($filter->from, $filter->to, $filter->date, $filter->seats);
        } catch (CityNotFound) {
            return self::invalidFilter();
        }

        return new JsonResponse(array_map(FlightResponse::fromFlight(...), $flights));
    }

    private static function invalidFilter(): JsonResponse
    {
        return new JsonResponse(['code' => 'invalid_filter'], 400);
    }
}
