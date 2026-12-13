<?php

namespace App\Services\Igdb;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cliente para la API de IGDB.
 *
 * Gestiona el token de aplicación de Twitch (client credentials):
 * lo guarda en caché hasta poco antes de que caduque y lo renueva
 * automáticamente si IGDB responde 401.
 */
class IgdbClient
{
    private const TOKEN_CACHE_KEY = 'igdb.access_token';

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $tokenUrl,
        private readonly string $baseUrl,
    ) {}

    /**
     * Ejecuta una consulta Apicalypse contra un endpoint de IGDB.
     *
     * @param  string  $endpoint  p. ej. "games", "platforms", "genres"
     * @param  string  $query  p. ej. 'search "zelda"; fields name; limit 10;'
     * @return array<int, array<string, mixed>>
     *
     * @throws RequestException
     */
    public function query(string $endpoint, string $query): array
    {
        $response = $this->request()->withBody($query, 'text/plain')
            ->post(ltrim($endpoint, '/'));

        if ($response->status() === 401) {
            // El token se ha invalidado antes de tiempo: renovamos y reintentamos una vez.
            Cache::forget(self::TOKEN_CACHE_KEY);
            $response = $this->request()->withBody($query, 'text/plain')
                ->post(ltrim($endpoint, '/'));
        }

        return $response->throw()->json();
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['Client-ID' => $this->clientId])
            ->withToken($this->accessToken())
            ->acceptJson()
            ->timeout(10);
    }

    private function accessToken(): string
    {
        if ($token = Cache::get(self::TOKEN_CACHE_KEY)) {
            return $token;
        }

        $data = Http::asForm()->post($this->tokenUrl, [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'grant_type' => 'client_credentials',
        ])->throw()->json();

        // Margen de seguridad de 1 hora antes de la caducidad real.
        $ttl = max(60, (int) $data['expires_in'] - 3600);
        Cache::put(self::TOKEN_CACHE_KEY, $data['access_token'], $ttl);

        return $data['access_token'];
    }
}
