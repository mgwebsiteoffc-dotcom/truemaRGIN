<?php

namespace App\Support\Competitors;

use App\Models\CompetitorWatch;

/**
 * Where competitor prices come from. TrueMargin never opens Blinkit, Zepto,
 * Instamart or Flipkart itself. To change the data provider, write another class
 * with these methods and use it in AppServiceProvider.
 */
interface PriceSource
{
    /** Saved with every row, so sample data never mixes with live data. */
    public function name(): string;

    /** The most credits one check of this kind of watch can use. */
    public function cost(string $kind): int;

    /**
     * Products one platform shows for a watch at one place.
     *
     * Each item has: id, name, brand, pack, price_paise, mrp_paise, in_stock, url.
     *
     * @return array{items: list<array<string, mixed>>, credits: int}
     *
     * @throws PriceSourceException
     */
    public function fetch(CompetitorWatch $watch, string $platform, array $place): array;

    /**
     * Categories a brand can watch on one platform.
     *
     * @return list<array{id: string, name: string}>
     *
     * @throws PriceSourceException
     */
    public function categories(string $platform, array $place): array;
}
