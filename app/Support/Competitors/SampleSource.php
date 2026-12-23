<?php

namespace App\Support\Competitors;

use App\Models\CompetitorWatch;
use App\Models\Product;
use App\Models\Workspace;

/**
 * Made-up rivals for brands without live prices. The same watch, place and day always
 * give the same prices, with a price cut or an empty shelf now and then, so the whole
 * page can be tried without paying for anything.
 */
class SampleSource implements PriceSource
{
    private const CATEGORIES = ['Face Serum', 'Sunscreen', 'Face Wash and Cleanser', 'Moisturiser', 'Toner and Mist', 'Body Scrub'];

    public function name(): string
    {
        return 'sample';
    }

    public function cost(string $kind): int
    {
        return $kind === 'category' ? 5 : 1;    // same as live, so plan limits look the same
    }

    public function fetch(CompetitorWatch $watch, string $platform, array $place): array
    {
        $product = $watch->product_id ? Product::find($watch->product_id) : null;
        $mrp = $product?->mrp_paise ?: 39900;
        $qty = $watch->pack_qty ?: 100;
        $unit = $watch->pack_unit ?: 'ml';
        $what = ucwords(PackSize::strip($watch->title));
        $day = intdiv(now()->timestamp, 86400);

        $item = fn (string $id, string $brand, string $name, float $pack, float $price, bool $inStock = true) => [
            'id' => 'sample-'.$id,
            'name' => $brand.' '.$name,
            'brand' => $brand,
            'pack' => PackSize::label($pack, $unit),
            'price_paise' => $this->endingIn9($price),
            'mrp_paise' => $this->endingIn9($price * 1.25),
            'in_stock' => $inStock,
            'url' => null,
        ];

        $items = [];
        if ($product) {
            $brand = Workspace::find($watch->workspace_id)?->brand_name ?? 'My Brand';
            $items[] = $item('own', $brand, $what, $qty, $mrp * 0.9);
        }

        foreach (['A' => 1, 'B' => 1, 'C' => 0.5, 'D' => 2, 'E' => 1] as $letter => $size) {
            // Rival B prices each area differently, the way dark stores sometimes do.
            $seed = crc32($watch->title.$platform.$letter.($letter === 'B' ? $place['pincode'] : ''));
            $price = $mrp * $size * (0.8 + $seed % 35 / 100);
            if (($day + $seed) % 9 < 3) {
                $price *= 0.85;
            }
            $items[] = $item($letter, 'Rival '.$letter, $what, $qty * $size, $price, ($day + $seed) % 11 !== 5);
        }

        // Searches also return things that are not real rivals.
        $items[] = $item('F', 'Rival F', 'Gift Box', $qty, $mrp * 1.6);

        return ['items' => $items, 'credits' => 0];
    }

    public function categories(string $platform, array $place): array
    {
        return array_map(fn ($name) => ['id' => 'sample-'.$name, 'name' => $name], self::CATEGORIES);
    }

    private function endingIn9(float $paise): int
    {
        return max(900, (int) round($paise / 1000) * 1000 - 100);
    }
}
