<?php

namespace App\Services\Market;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Precio del arroz en COP por tonelada, solo a partir de observaciones reales.
 *
 * Nunca inventa un precio: si la fuente no está configurada o nunca respondió,
 * no hay precio. Si la fuente falla, se devuelve la última observación real con su
 * fecha original, para que la pantalla diga de cuándo es.
 */
class RicePriceService
{
    // v2: las claves anteriores podían contener precios y series inventadas.
    private const CURRENT = 'market.rice.v2.current';

    private const LAST = 'market.rice.v2.last';

    private const HISTORY = 'market.rice.v2.history';

    private const TTL_OK = 3600;          // 1 h tras una lectura correcta

    private const TTL_FAILED = 600;       // 10 min antes de reintentar una fuente caída

    private const HISTORY_DAYS = 365;

    /** Rango plausible en COP/ton para descartar números que no son precios. */
    private const MIN_PRICE = 200_000;

    private const MAX_PRICE = 10_000_000;

    /**
     * @return array{price: int, source: string, observed_at: string}|null
     */
    public function current(): ?array
    {
        $cached = Cache::get(self::CURRENT);
        if (is_array($cached)) {
            return $cached['observation'];
        }

        $fresh = $this->fetch();
        $observation = $fresh ?? Cache::get(self::LAST);

        Cache::put(self::CURRENT, ['observation' => $observation], $fresh ? self::TTL_OK : self::TTL_FAILED);

        return $observation;
    }

    /**
     * Observaciones reales, una por día, de la más antigua a la más reciente.
     *
     * @return list<array{date: string, price: int}>
     */
    public function history(int $days): array
    {
        $history = Cache::get(self::HISTORY, []);

        return array_values(array_slice($history, -max(1, $days)));
    }

    /**
     * @return array{price: int, source: string, observed_at: string}|null
     */
    private function fetch(): ?array
    {
        $url = config('services.rice_price.url');
        if (! $url) {
            return null;
        }

        try {
            $response = Http::timeout(10)->get($url);
        } catch (Throwable) {
            return null;
        }

        $price = $response->ok() ? self::extractPrice($response->body()) : null;
        if ($price === null) {
            return null;
        }

        $observation = [
            'price' => $price,
            'source' => (string) (parse_url($url, PHP_URL_HOST) ?: $url),
            'observed_at' => now()->toIso8601String(),
        ];

        Cache::forever(self::LAST, $observation);
        $this->record($price);

        return $observation;
    }

    private function record(int $price): void
    {
        $history = Cache::get(self::HISTORY, []);
        $today = now()->toDateString();

        $last = end($history);
        if ($last && $last['date'] === $today) {
            $history[array_key_last($history)]['price'] = $price; // última lectura del día
        } else {
            $history[] = ['date' => $today, 'price' => $price];
        }

        Cache::forever(self::HISTORY, array_slice($history, -self::HISTORY_DAYS));
    }

    /**
     * Busca en el HTML el número que más probablemente es el precio por tonelada.
     * Prefiere cifras cerca de "tonelada" y "arroz"; convierte kg y cargas (125 kg).
     */
    public static function extractPrice(string $html): ?int
    {
        if (! preg_match_all('/(\d{1,3}(?:[.,]\d{3}){1,3})(?![\d.,])/', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $best = null;
        $bestScore = -INF;

        foreach ($matches[1] as [$text, $offset]) {
            $value = (int) str_replace([',', '.'], '', $text);
            $context = strtolower(substr($html, max(0, $offset - 64), 128));

            $score = 0;
            $perTon = $value;
            if (str_contains($context, 'tonelad')) {
                $score += 3;
            }
            if (str_contains($context, 'kg')) {
                $perTon = $value * 1000;
            }
            if (str_contains($context, 'carga')) {
                $perTon = $value * 8;
            }
            if (str_contains($context, 'arroz')) {
                $score += 1;
            }

            if ($perTon < self::MIN_PRICE || $perTon > self::MAX_PRICE) {
                continue;
            }

            if ($score > $bestScore || ($score === $bestScore && $perTon > $best)) {
                $best = $perTon;
                $bestScore = $score;
            }
        }

        return $best;
    }
}
