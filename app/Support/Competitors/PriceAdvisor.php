<?php

namespace App\Support\Competitors;

use App\Models\Product;
use App\Support\TrueMargin;

/**
 * Says what to do about a rival's price, using the brand's own margins.
 *
 * Same model as the rest of the app: commission and returns are a share of MRP,
 * and the gap between MRP and the customer price is a discount the brand pays.
 * So at customer price P, money kept per piece = P - (commission + returns) x MRP - cost.
 */
class PriceAdvisor
{
    /** Prices this close together (in percent) count as the same. */
    private const SAME_PERCENT = 2;

    /** Being this much cheaper (in percent) than every rival means room to charge more. */
    private const ROOM_PERCENT = 10;

    /** The app calls a product "Good" from Rs 8 kept per Rs 100. */
    private const GOOD_PER_100 = 8;

    /**
     * The brand's own charges on this platform, as shares of sales. Uses this product's
     * sales, or the brand's average on the platform when this product has none there.
     */
    public static function rates(array $marginRows, string $productCode, string $platform): ?array
    {
        $onPlatform = array_filter($marginRows, fn ($r) => $r['platform'] === $platform);
        $rows = array_filter($onPlatform, fn ($r) => $r['product_code'] === $productCode) ?: $onPlatform;
        $sales = array_sum(array_column($rows, 'revenue_paise'));
        if ($sales <= 0) {
            return null;
        }
        $share = fn (string $key) => abs(array_sum(array_column($rows, $key))) / $sales;

        return [
            'fees' => $share('commission_paise') + $share('returns_paise'),
            'discount' => $share('promo_paise'),
        ];
    }

    /**
     * @param  int|null  $livePrice  the brand's own price in the app, when its listing was found
     * @param  int|null  $rivalPrice  cheapest similar rival in stock, for the same pack size
     */
    public static function advise(Product $product, ?array $rates, ?int $livePrice, ?int $rivalPrice): array
    {
        $mrp = (int) $product->mrp_paise;
        $your = $livePrice ?? (int) round($mrp * (1 - ($rates['discount'] ?? 0)));
        $kept = fn (int $price) => $rates ? (int) round($price - $rates['fees'] * $mrp - $product->cost_paise) : null;

        $out = [
            'your_price_paise' => $your,
            'your_price_from' => $livePrice !== null ? 'live' : ($rates ? 'average' : 'mrp'),
            'rival_price_paise' => $rivalPrice,
            'kept_now_paise' => $kept($your),
            'kept_if_match_paise' => $rivalPrice !== null ? $kept($rivalPrice) : null,
            'break_even_paise' => $rates ? $your - $kept($your) : null,
            'rival_is_cheaper' => $rivalPrice !== null && self::isCheaper($rivalPrice, $your),
        ];

        return $out + self::verdict($out, $mrp);
    }

    /** Clearly cheaper, not just by a rupee or two. */
    public static function isCheaper(int $rivalPrice, int $yourPrice): bool
    {
        return $yourPrice > 0 && ($yourPrice - $rivalPrice) / $yourPrice * 100 > self::SAME_PERCENT;
    }

    private static function verdict(array $a, int $mrp): array
    {
        $say = fn (string $key, string $headline, string $advice) => compact('key', 'headline', 'advice');
        $rs = fn (int $paise) => TrueMargin::rsFmt(abs($paise));
        $your = $a['your_price_paise'];
        $rival = $a['rival_price_paise'];
        $keptNow = $a['kept_now_paise'];
        $keptIfMatch = $a['kept_if_match_paise'];

        if ($your <= 0) {
            return $say('grey', 'Your price is missing', 'Add the MRP of this product first.');
        }

        if ($a['rival_is_cheaper']) {
            if ($keptIfMatch === null) {
                return $say('amber', 'Rival is cheaper', 'They are '.$rs($your - $rival).' cheaper. Upload your sales for this platform to see if you can match.');
            }
            if ($a['break_even_paise'] > $mrp) {
                return $say('red', 'Do not match', 'You lose money here even at full MRP. Reduce product cost, returns or platform charge first.');
            }
            if ($keptNow < 0) {
                return $say('red', 'Do not match', 'You already lose '.$rs($keptNow).' per piece. You need '.$rs($a['break_even_paise']).' to break even.');
            }
            if ($keptIfMatch < 0) {
                return $say('red', 'Do not match', 'At '.$rs($rival).' you lose '.$rs($keptIfMatch).' per piece. Do not go below '.$rs($a['break_even_paise']).'.');
            }
            if ($keptIfMatch / max(1, $mrp) * 100 < self::GOOD_PER_100) {
                return $say('amber', 'Match for a few days only', 'At '.$rs($rival).' you keep only '.$rs($keptIfMatch).' per piece.');
            }

            return $say('amber', 'You can match', 'At '.$rs($rival).' you still keep '.$rs($keptIfMatch).' per piece.');
        }

        $gapPercent = $rival === null ? null : ($your - $rival) / $your * 100;

        // Cheaper than everyone by a lot: suggest a price still 5% under the cheapest rival.
        // Selling above MRP is not allowed in India, so never suggest that.
        if ($rival !== null && $gapPercent <= -self::ROOM_PERCENT) {
            $raiseTo = min($mrp, intdiv((int) ($rival * 0.95), 100) * 100);
            if ($raiseTo > $your * 1.01) {
                return $say('green', 'You can charge more', 'At '.$rs($raiseTo).' you are still the cheapest and keep '.$rs($raiseTo - $your).' more per piece.');
            }
        }

        if ($keptNow !== null && $keptNow < 0) {
            return $say('red', 'You lose money at this price', 'You lose '.$rs($keptNow).' per piece. You need '.$rs($a['break_even_paise']).' to break even.');
        }

        if ($rival === null) {
            return $say('grey', 'Nothing to compare', 'No rival with a similar pack size is in stock. Keep your price.');
        }

        return $gapPercent >= -self::SAME_PERCENT
            ? $say('green', 'Same price', 'Hold your price. Compete on ads, ratings and stock.')
            : $say('green', 'You are the cheapest', 'Hold your price.');
    }
}
