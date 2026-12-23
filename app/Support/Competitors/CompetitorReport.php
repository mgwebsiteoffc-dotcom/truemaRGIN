<?php

namespace App\Support\Competitors;

use App\Models\CompetitorWatch;
use App\Models\PriceCheck;
use App\Models\Product;
use App\Support\TrueMargin;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads the stored prices and turns them into answers for the dashboard.
 *
 * Never join these tables to the older ones in SQL. Databases created from
 * truemargin-mysql.sql can use another text collation, and MySQL then refuses the join.
 */
class CompetitorReport
{
    /** With fewer similar products than this, a place in the price order means nothing. */
    private const MIN_FOR_POSITION = 3;

    public function __construct(private PriceSources $sources) {}

    /** Everything the apps showed in the latest check of each watch, cheapest first. */
    public function current(string $wid, ?string $watchId = null): Collection
    {
        return $this->prices($wid)
            ->where('cp.is_current', 1)
            ->when($watchId, fn ($q) => $q->where('l.watch_id', $watchId))
            ->orderBy('cp.price_paise')
            ->get([
                'l.id', 'l.watch_id', 'l.platform', 'l.name', 'l.brand', 'l.pack_label', 'l.pack_qty', 'l.pack_unit', 'l.url', 'l.role',
                'cp.pincode', 'cp.price_paise', 'cp.mrp_paise', 'cp.in_stock', 'cp.previous_price_paise', 'cp.first_seen_at',
            ]);
    }

    /** One line per own product and app: the cheapest similar rival and what to do. */
    public function advice(string $wid, Collection $watches, Collection $current): array
    {
        $watches = $watches->where('kind', 'product');
        $products = Product::where('workspace_id', $wid)->whereIn('id', $watches->pluck('product_id')->filter())->get()->keyBy('id');
        if ($products->isEmpty()) {
            return [];
        }
        $margins = TrueMargin::marginRows($wid);

        $out = [];
        foreach ($watches as $watch) {
            $product = $products[$watch->product_id] ?? null;
            if (! $product) {
                continue;
            }
            foreach ($current->where('watch_id', $watch->id)->groupBy('platform') as $platform => $rows) {
                $rival = $this->similarRivals($watch, $rows)->first();
                $line = PriceAdvisor::advise(
                    $product,
                    PriceAdvisor::rates($margins, $product->code, $platform),
                    $this->ownListingPrice($watch, $rows),
                    $rival['same_size_paise'] ?? null,
                ) + [
                    'watch_id' => $watch->id,
                    'product_code' => $product->code,
                    'product_name' => $product->name,
                    'platform' => $platform,
                    'rival' => $rival ? [
                        'id' => $rival['row']->id,
                        'name' => $rival['row']->name,
                        // Some listings have the size only in their name.
                        'pack_label' => $rival['row']->pack_label ?? PackSize::label($rival['row']->pack_qty, $rival['row']->pack_unit),
                        'price_paise' => (int) $rival['row']->price_paise,
                        'place' => $this->placeLabel($watch, $rival['row']->pincode),
                    ] : null,
                ];

                // Two watches can cover the same product. Keep the tougher rival.
                $key = $product->id.'|'.$platform;
                if (! isset($out[$key]) || ($line['rival_price_paise'] ?? PHP_INT_MAX) < ($out[$key]['rival_price_paise'] ?? PHP_INT_MAX)) {
                    $out[$key] = $line;
                }
            }
        }

        $order = ['red' => 0, 'amber' => 1, 'green' => 2, 'grey' => 3];
        usort($out, fn ($a, $b) => $order[$a['key']] <=> $order[$b['key']]);

        return $out;
    }

    /** Where the brand's own product stands on each watched category page, keyed by watch id. */
    public function positions(string $wid, Collection $watches, Collection $current): array
    {
        $watches = $watches->filter(fn ($w) => $w->kind === 'category' && $w->product_id && $w->pack_qty);
        $products = Product::where('workspace_id', $wid)->whereIn('id', $watches->pluck('product_id'))->get()->keyBy('id');
        $margins = $products->isEmpty() ? [] : TrueMargin::marginRows($wid);

        $out = [];
        foreach ($watches as $watch) {
            $product = $products[$watch->product_id] ?? null;
            $rows = $current->where('watch_id', $watch->id);
            $prices = $this->similarRivals($watch, $rows)->unique(fn ($r) => $r['row']->id)->pluck('same_size_paise');
            if (! $product || $prices->count() < self::MIN_FOR_POSITION) {
                continue;
            }

            $rates = PriceAdvisor::rates($margins, $product->code, $watch->platforms[0]);
            $your = PriceAdvisor::advise($product, $rates, $this->ownListingPrice($watch, $rows), null)['your_price_paise'];
            $out[$watch->id] = [
                'rank' => $prices->filter(fn ($price) => $price < $your)->count() + 1,
                'of' => $prices->count() + 1,
                'your_price_paise' => $your,
                'middle_paise' => (int) round($prices->median()),
            ];
        }

        return $out;
    }

    /** Rival products that got clearly cheaper since a date. */
    public function priceCuts(string $wid, \DateTimeInterface $since): int
    {
        return $this->prices($wid)
            ->where('l.role', 'rival')
            ->where('cp.first_seen_at', '>=', $since)
            ->whereRaw('cp.price_paise * 100 <= cp.previous_price_paise * ?', [100 - PriceTracker::CUT_PERCENT])
            ->distinct()
            ->count('l.id');
    }

    /** Every product seen for one watch, with its price in each area. Cheapest for the same pack size first. */
    public function listings(CompetitorWatch $watch, Collection $rows): array
    {
        $out = [];
        foreach ($rows->where('watch_id', $watch->id)->groupBy('id') as $id => $prices) {
            $first = $prices->first();
            $out[] = [
                'id' => $id,
                'platform' => $first->platform,
                'name' => $first->name,
                'brand' => $first->brand,
                'pack_label' => $first->pack_label,
                'url' => $first->url,
                'role' => $first->role,
                'same_size_paise' => $watch->pack_qty ? $this->sameSizePrice($first, $watch) : null,
                'prices' => $prices->map(fn ($r) => [
                    'place' => $this->placeLabel($watch, $r->pincode),
                    'price_paise' => (int) $r->price_paise,
                    'mrp_paise' => $r->mrp_paise === null ? null : (int) $r->mrp_paise,
                    'in_stock' => (bool) $r->in_stock,
                    'previous_price_paise' => $r->previous_price_paise === null ? null : (int) $r->previous_price_paise,
                    'since' => Carbon::parse($r->first_seen_at)->toIso8601String(),
                ])->values()->all(),
            ];
        }
        usort($out, fn ($a, $b) => ($a['same_size_paise'] ?? PHP_INT_MAX) <=> ($b['same_size_paise'] ?? PHP_INT_MAX));

        return $out;
    }

    /** The latest check of every watch, app and area, grouped by watch id. */
    public function lastChecks(string $wid): Collection
    {
        $latest = PriceCheck::where('workspace_id', $wid)
            ->where('source', $this->sources->for($wid)->name())
            ->whereNotNull('watch_id')
            ->selectRaw('MAX(id)')
            ->groupBy('watch_id', 'platform', 'pincode');

        return PriceCheck::whereIn('id', $latest)->get()->groupBy('watch_id');
    }

    /** Lines for the weekly summary. Sample prices are never sent out. */
    public function digestLines(string $wid): array
    {
        $watches = $this->sources->isLive($wid) ? CompetitorWatch::where('workspace_id', $wid)->get() : collect();
        $advice = $watches->isEmpty() ? [] : $this->advice($wid, $watches, $this->current($wid));
        if (! $advice) {
            return [];
        }

        $lines = ['', 'Competitor prices:'];
        $cheaper = array_filter($advice, fn ($a) => $a['rival_is_cheaper']);
        foreach (array_slice($cheaper, 0, 3) as $a) {
            $lines[] = '- '.$a['product_name'].' on '.$a['platform'].': '.$a['rival']['name'].' sells at '.TrueMargin::rsFmt($a['rival_price_paise'])
                .', you sell at '.TrueMargin::rsFmt($a['your_price_paise']).'. '.$a['headline'].'. '.$a['advice'];
        }
        if (! $cheaper) {
            $lines[] = '- No similar rival is cheaper than you.';
        }

        return $lines;
    }

    public function placeLabel(CompetitorWatch $watch, string $pincode): string
    {
        $place = collect($watch->places)->firstWhere('pincode', $pincode);

        return $place ? trim($place['label'].', '.$place['city'], ', ') : $pincode;
    }

    /** Rivals in stock whose pack can be compared with the brand's own, cheapest first. */
    private function similarRivals(CompetitorWatch $watch, Collection $rows): Collection
    {
        return $rows->where('role', 'rival')->where('in_stock', 1)
            ->map(fn ($row) => ['row' => $row, 'same_size_paise' => $this->sameSizePrice($row, $watch)])
            ->whereNotNull('same_size_paise')
            ->sortBy('same_size_paise')
            ->values();
    }

    /** The brand's own price as shown in the app, for the exact pack being compared. */
    private function ownListingPrice(CompetitorWatch $watch, Collection $rows): ?int
    {
        $price = $this->ownListings($watch, $rows)->where('in_stock', 1)->min('price_paise');

        return $price === null ? null : (int) $price;
    }

    /** True only when the apps show the brand's own product and none of it is in stock. */
    public function ownIsOutOfStock(CompetitorWatch $watch, Collection $rows): bool
    {
        $own = $this->ownListings($watch, $rows);

        return $own->isNotEmpty() && $own->where('in_stock', 1)->isEmpty();
    }

    private function ownListings(CompetitorWatch $watch, Collection $rows): Collection
    {
        return $rows->where('role', 'own')->filter(fn ($row) => $this->sameSizePrice($row, $watch) === (int) $row->price_paise);
    }

    /**
     * A product's price for the brand's own pack size, or null when the packs cannot be
     * compared fairly: size unknown, another unit, or less than half / more than double.
     */
    public function sameSizePrice(object $row, CompetitorWatch $watch): ?int
    {
        if (! $watch->pack_qty) {
            return (int) $row->price_paise;
        }
        if (! $row->pack_qty || $row->pack_unit !== $watch->pack_unit) {
            return null;
        }
        $ratio = $row->pack_qty / $watch->pack_qty;

        return $ratio >= 0.5 && $ratio <= 2 ? (int) round($row->price_paise / $ratio) : null;
    }

    private function prices(string $wid): Builder
    {
        return DB::table('competitor_prices as cp')
            ->join('competitor_products as l', 'l.id', '=', 'cp.competitor_product_id')
            ->where('cp.workspace_id', $wid)
            ->where('l.source', $this->sources->for($wid)->name());
    }
}
