<?php

namespace App\Http\Controllers;

use App\Services\Market\RicePriceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketController extends Controller
{
    public function __construct(private RicePriceService $prices) {}

    /** Precio actual del arroz; available=false si no hay ningún dato real. */
    public function rice(): JsonResponse
    {
        $observation = $this->prices->current();

        return response()->json([
            'available' => $observation !== null,
            'price' => $observation['price'] ?? null,
            'unit' => 'COP/ton',
            'source' => $observation['source'] ?? null,
            'observed_at' => $observation['observed_at'] ?? null,
        ]);
    }

    /** Historial de observaciones reales (puede estar vacío). */
    public function riceHistory(Request $request): JsonResponse
    {
        $days = max(1, min(365, (int) $request->query('days', 60)));

        return response()->json([
            'history' => $this->prices->history($days),
            'days' => $days,
        ]);
    }
}
