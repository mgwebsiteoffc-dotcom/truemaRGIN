<?php

namespace App\Support\Competitors;

use App\Models\CompetitorWatch;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Live prices from quickcommerceapi.com, a paid service that works on prepaid credits.
 * Written against https://quickcommerceapi.com/docs (December 2026).
 */
class QuickCommerceApiSource implements PriceSource
{
    private const URL = 'https://api.quickcommerceapi.com/v1/';

    /** Our platform names => theirs (case-sensitive). */
    private const PLATFORMS = [
        'Blinkit' => 'BlinkIt',
        'Zepto' => 'Zepto',
        'Swiggy Instamart' => 'Swiggy',
        'Flipkart Minutes' => 'Minutes',
    ];

    /** Products read per category check. The service charges 1 credit per 10. */
    private const CATEGORY_SIZE = 50;

    public function __construct(private string $key) {}

    public function name(): string
    {
        return 'quickcommerceapi';
    }

    public function cost(string $kind): int
    {
        return $kind === 'category' ? intdiv(self::CATEGORY_SIZE, 10) : 1;
    }

    public function fetch(CompetitorWatch $watch, string $platform, array $place): array
    {
        $isCategory = $watch->kind === 'category';
        $data = $isCategory
            ? $this->get('category', $platform, $place, ['category_id' => $watch->category_id, 'max' => self::CATEGORY_SIZE])
            : $this->get('search', $platform, $place, ['q' => $watch->title]);

        $products = (array) ($data['products'] ?? []);

        return [
            'items' => array_values(array_filter(array_map($this->item(...), $products))),
            'credits' => $isCategory ? (int) ceil(count($products) / 10) : 1,
        ];
    }

    public function categories(string $platform, array $place): array
    {
        $out = [];
        $walk = function (array $nodes, string $parent) use (&$walk, &$out) {
            foreach ($nodes as $node) {
                $name = ltrim($parent.' > '.($node['name'] ?? ''), ' >');
                if (! empty($node['listable']) && isset($node['id'])) {
                    $out[] = ['id' => (string) $node['id'], 'name' => $name];
                }
                $walk((array) ($node['subcategories'] ?? []), $name);
            }
        };
        $walk((array) ($this->get('categories', $platform, $place)['categories'] ?? []), '');

        return $out;
    }

    private function item(mixed $p): ?array
    {
        $price = is_array($p) ? ($p['offer_price'] ?? $p['mrp'] ?? null) : null;
        if (! is_numeric($price) || $price <= 0 || empty($p['id']) || empty($p['name'])) {
            return null;
        }

        return [
            'id' => mb_substr((string) $p['id'], 0, 100),
            'name' => (string) $p['name'],
            'brand' => $p['brand'] ?? null,
            'pack' => $p['quantity'] ?? null,
            'price_paise' => (int) round($price * 100),
            'mrp_paise' => is_numeric($p['mrp'] ?? null) ? (int) round($p['mrp'] * 100) : null,
            'in_stock' => (bool) ($p['available'] ?? true),
            'url' => $p['deeplink'] ?? null,
        ];
    }

    private function get(string $path, string $platform, array $place, array $query = []): array
    {
        try {
            $res = Http::withHeaders(['X-API-Key' => $this->key])
                ->acceptJson()
                ->connectTimeout(10)
                // Instamart categories can take 90 seconds. The scheduled run can wait; a web page cannot.
                ->timeout(app()->runningInConsole() ? 100 : 50)
                ->get(self::URL.$path, $query + [
                    'platform' => self::PLATFORMS[$platform],
                    'lat' => $place['lat'],
                    'lon' => $place['lon'],
                    'pincode' => $place['pincode'],
                ]);
        } catch (ConnectionException) {
            throw new PriceSourceException("{$platform} prices did not load in time. The check will run again later.");
        }

        if ($res->successful()) {
            return (array) $res->json('data');
        }

        $status = $res->status();
        Log::warning("Competitor prices: {$path} for {$platform} failed with HTTP {$status}", ['detail' => $res->json('detail')]);

        throw match (true) {
            in_array($status, [401, 402, 403], true) => new PriceSourceException('Live price checks are paused. Please contact TrueMargin support.', true),
            $status === 429 => new PriceSourceException('Too many price checks right now. Please try again in a few minutes.', true),
            $status === 404 => new PriceSourceException("{$platform} has nothing for this in {$place['label']}. It may not deliver there."),
            $status === 422 => new PriceSourceException('This watch cannot be checked. Please remove it and add it again.'),
            default => new PriceSourceException("{$platform} did not answer. The check will run again later."),
        };
    }
}
