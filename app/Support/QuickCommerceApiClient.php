<?php

namespace App\Support;

use App\Support\Competitors\PriceSourceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin client for the official QuickCommerceAPI v1 documentation.
 * It only calls api.quickcommerceapi.com; a submitted product URL is data for
 * the provider's resolver, never a URL for TrueMargin to crawl.
 */
class QuickCommerceApiClient
{
    private const BASE_URL = 'https://api.quickcommerceapi.com/v1/';

    private const PLATFORMS = [
        'Blinkit' => 'BlinkIt',
        'Zepto' => 'Zepto',
        'Swiggy Instamart' => 'Swiggy',
        'Flipkart Minutes' => 'Minutes',
    ];

    public function __construct(private string $key) {}

    public static function platformName(string $platform): ?string
    {
        return self::PLATFORMS[$platform] ?? null;
    }

    public function resolveUrl(string $url): array
    {
        return $this->get('item/resolve', ['url' => $url]);
    }

    public function item(string $platform, string $itemId, array $place): array
    {
        return $this->get('item', [
            'item_id' => $itemId,
            'platform' => self::platformName($platform) ?? $platform,
            'lat' => $place['lat'],
            'lon' => $place['lon'],
            'pincode' => $place['pincode'],
        ]);
    }

    public function groupSearch(string $query, array $platforms, array $place): array
    {
        return $this->get('groupsearch', [
            'q' => $query,
            'platforms' => implode(',', array_map(fn ($p) => self::platformName($p) ?? $p, $platforms)),
            'lat' => $place['lat'],
            'lon' => $place['lon'],
            'pincode' => $place['pincode'],
        ]);
    }

    public function eta(string $platform, array $place): array
    {
        return $this->get('eta', [
            'platform' => self::platformName($platform) ?? $platform,
            'lat' => $place['lat'],
            'lon' => $place['lon'],
            'pincode' => $place['pincode'],
        ]);
    }

    public function groupEta(array $platforms, array $place): array
    {
        return $this->get('groupeta', [
            'platforms' => implode(',', array_map(fn ($p) => self::platformName($p) ?? $p, $platforms)),
            'lat' => $place['lat'],
            'lon' => $place['lon'],
            'pincode' => $place['pincode'],
        ]);
    }

    public function credits(): array
    {
        return $this->get('credits');
    }

    /** This endpoint is free and does not require authentication at the provider. */
    public function supportedPlatforms(): array
    {
        return $this->request('GET', 'supported-platforms', [], false);
    }

    public function screenshot(array $params): array
    {
        return $this->get('screenshot', $params);
    }

    public function screenshotStatus(string $jobId): array
    {
        return $this->get('screenshot/status', ['job_id' => $jobId]);
    }

    public function listingsRun(array $params, bool $wait = false): array
    {
        return $this->post('listings/run', $wait ? ['wait' => 'true'] : [], ['params' => $params]);
    }

    public function job(string $jobId): array
    {
        return $this->get('jobs/'.rawurlencode($jobId));
    }

    public function jobResults(string $jobId, array $query = []): array
    {
        return $this->get('jobs/'.rawurlencode($jobId).'/results', $query);
    }

    public function jobDownload(string $jobId, string $format = 'csv'): Response
    {
        return $this->response('GET', 'jobs/'.rawurlencode($jobId).'/download', ['format' => $format]);
    }

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    public function post(string $path, array $query = [], array $body = []): array
    {
        return $this->request('POST', $path, $query, true, $body);
    }

    private function request(string $method, string $path, array $query = [], bool $authenticated = true, array $body = []): array
    {
        $response = $this->response($method, $path, $query, $authenticated, $body);
        if (! $response->successful()) {
            $this->throwForResponse($response, $path);
        }

        return (array) $response->json();
    }

    private function response(string $method, string $path, array $query = [], bool $authenticated = true, array $body = []): Response
    {
        if ($authenticated && $this->key === '') {
            throw new PriceSourceException('Live API access is not configured. Please contact TrueMargin support.', true);
        }

        try {
            $http = Http::acceptJson()->connectTimeout(10)->timeout(50);
            if ($authenticated) {
                $http = $http->withHeaders(['X-API-Key' => $this->key]);
            }
            $url = self::BASE_URL.ltrim($path, '/');

            return $method === 'POST'
                ? $http->withQueryParameters($query)->post($url, $body)
                : $http->get($url, $query);
        } catch (ConnectionException) {
            throw new PriceSourceException('QuickCommerceAPI did not answer in time. Please try again later.', true);
        }
    }

    private function throwForResponse(Response $response, string $path): never
    {
        $status = $response->status();
        Log::warning('QuickCommerceAPI request failed', ['path' => $path, 'status' => $status, 'detail' => $response->json('detail')]);

        throw match (true) {
            in_array($status, [401, 402, 403], true) => new PriceSourceException('Live API access is paused. Please contact TrueMargin support.', true),
            $status === 429 => new PriceSourceException('Too many API requests right now. Please try again shortly.', true),
            $status === 404 => new PriceSourceException('The requested item or job was not found.', false, $path === 'item' || $path === 'item/resolve' ? 1 : 0),
            $status === 422 => new PriceSourceException('The API request parameters are invalid. Please check them and try again.'),
            default => new PriceSourceException('QuickCommerceAPI could not complete this request. Please try again later.'),
        };
    }
}
