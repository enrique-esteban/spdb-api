<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiRateLimitTest extends TestCase
{
    /**
     * Las peticiones inválidas también cuentan, así que no hace falta llamar a IGDB.
     */
    public function test_igdb_search_is_limited_to_twenty_requests_per_minute(): void
    {
        Http::preventStrayRequests();

        foreach (range(1, 20) as $request) {
            $this->getJson(route('games.search'))->assertUnprocessable();
        }

        $this->getJson(route('games.search'))->assertTooManyRequests();
    }

    public function test_visitors_behind_a_trusted_proxy_are_limited_by_their_own_ip(): void
    {
        Http::preventStrayRequests();
        config(['trustedproxy.proxies' => '*']);

        foreach (range(1, 20) as $request) {
            $this->getJson(route('games.search'), ['X-Forwarded-For' => '203.0.113.1']);
        }

        $this->getJson(route('games.search'), ['X-Forwarded-For' => '203.0.113.1'])->assertTooManyRequests();
        $this->getJson(route('games.search'), ['X-Forwarded-For' => '203.0.113.2'])->assertUnprocessable();
    }
}
