<?php

namespace App\Support\Competitors;

use App\Models\Alert;
use App\Models\CompetitorPrice;
use App\Models\CompetitorProduct;
use App\Models\CompetitorWatch;
use App\Models\PriceCheck;
use App\Models\PriceCreditAccount;
use App\Models\Workspace;
use App\Support\ApiCreditLedger;
use App\Support\TrueMargin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Runs price checks: asks the price source, saves what changed, raises alerts.
 */
class PriceTracker
{
    /** A smaller price drop (in percent) than this is not worth an alert. */
    public const CUT_PERCENT = 5;

    /** This many rivals cutting prices in one category check is worth an alert. */
    private const MANY_CUTS = 3;

    /**
     * Ready-made areas. The apps show the price of the dark store that serves this point,
     * so any spot inside the area works.
     */
    public const PLACES = [
        ['label' => 'Indirapuram', 'city' => 'Ghaziabad', 'pincode' => '201014', 'lat' => 28.6460, 'lon' => 77.3695],
        ['label' => 'Sector 18', 'city' => 'Noida', 'pincode' => '201301', 'lat' => 28.5708, 'lon' => 77.3261],
        ['label' => 'Saket', 'city' => 'Delhi', 'pincode' => '110017', 'lat' => 28.5245, 'lon' => 77.2066],
        ['label' => 'Sikanderpur', 'city' => 'Gurgaon', 'pincode' => '122002', 'lat' => 28.4812, 'lon' => 77.0930],
        ['label' => 'Bandra West', 'city' => 'Mumbai', 'pincode' => '400050', 'lat' => 19.0596, 'lon' => 72.8295],
        ['label' => 'Powai', 'city' => 'Mumbai', 'pincode' => '400076', 'lat' => 19.1176, 'lon' => 72.9060],
        ['label' => 'Koramangala', 'city' => 'Bengaluru', 'pincode' => '560034', 'lat' => 12.9352, 'lon' => 77.6245],
        ['label' => 'Gachibowli', 'city' => 'Hyderabad', 'pincode' => '500032', 'lat' => 17.4401, 'lon' => 78.3489],
        ['label' => 'Viman Nagar', 'city' => 'Pune', 'pincode' => '411014', 'lat' => 18.5679, 'lon' => 73.9143],
    ];

    public function __construct(
        private PriceSources $sources,
        private CompetitorReport $report,
        private ApiCreditLedger $ledger,
    ) {}

    /** Checks used this month and the effective allowance, including an admin override. */
    public function usage(string $wid): array
    {
        $planLimit = TrueMargin::PLANS[TrueMargin::getPlan($wid)]['price_checks'];
        $customLimit = PriceCreditAccount::where('workspace_id', $wid)->value('credit_limit');

        return [
            'used' => (int) PriceCheck::where('workspace_id', $wid)->where('checked_at', '>=', now()->startOfMonth())->sum('credits_used'),
            'limit' => $customLimit === null ? $planLimit : (int) $customLimit,
            'plan_limit' => $planLimit,
            'custom_limit' => $customLimit !== null,
        ];
    }

    public function withinLimit(string $wid, string $kind): bool
    {
        $cost = $this->sources->for($wid)->cost($kind);
        if ($this->sources->usesApiCredits($wid)) {
            return $this->ledger->balance($wid) >= $cost;
        }

        $usage = $this->usage($wid);

        return $usage['limit'] >= $usage['used'] + $cost;
    }

    /** Checks a watch needs in 30 days at its present settings. */
    public function monthlyNeed(CompetitorWatch $watch): int
    {
        $cost = $this->sources->for($watch->workspace_id)->cost($watch->kind);

        return (int) ceil(count($this->pairs($watch)) * $cost * 30 * 24 / $watch->every_hours);
    }

    /** Every [platform, place] a watch covers, without platforms the plan does not include. */
    public function pairs(CompetitorWatch $watch): array
    {
        $allowed = TrueMargin::allowedPlatforms(TrueMargin::getPlan($watch->workspace_id));
        $pairs = [];
        foreach (array_intersect($watch->platforms, $allowed) as $platform) {
            foreach ($watch->places as $place) {
                $pairs[] = [$platform, $place];
            }
        }

        return $pairs;
    }

    /** The latest check of one watch on one platform at one place. */
    public function lastCheck(CompetitorWatch $watch, string $platform, array $place): ?PriceCheck
    {
        return PriceCheck::where('watch_id', $watch->id)
            ->where('platform', $platform)
            ->where('pincode', $place['pincode'])
            ->where('source', $this->sources->for($watch->workspace_id)->name())
            ->latest('id')
            ->first();
    }

    public function isDue(CompetitorWatch $watch, string $platform, array $place): bool
    {
        $last = $this->lastCheck($watch, $platform, $place);
        if (! $last) {
            return true;
        }

        // A failed check that cost nothing is tried again soon. Everything else waits for its
        // turn, with half an hour of slack, or a daily check would slip by an hour every day.
        $freeFailure = $last->status === 'failed' && ! $last->credits_used;

        return $last->checked_at->lte(now()->subMinutes($freeFailure ? 180 : $watch->every_hours * 60 - 30));
    }

    /**
     * Check one watch on one platform at one place.
     *
     * @return array{items: int, cuts: int, sold_out: int}
     *
     * @throws PriceSourceException
     */
    public function check(CompetitorWatch $watch, string $platform, array $place): array
    {
        if ($this->sources->isAdminReview()) {
            throw new PriceSourceException('Admin review cannot run paid price checks. Ask the brand to run this check.');
        }

        if (! $this->withinLimit($watch->workspace_id, $watch->kind)) {
            throw $this->limitException($watch->workspace_id);
        }

        // The page and the scheduled run must not pay for the same check twice.
        $lock = Cache::lock("price-check:{$watch->id}:{$platform}:{$place['pincode']}", 150);
        if (! $lock->get()) {
            throw new PriceSourceException('This check is already running.');
        }

        $source = $this->sources->for($watch->workspace_id);
        $reserved = 0;
        $settled = false;
        $providerCalled = false;
        try {
            $reserved = $this->reserveApiCredits($watch->workspace_id, $watch->kind, $source);
            $providerCalled = true;
            $result = $source->fetch($watch, $platform, $place);
            $this->settleApiCredits($watch->workspace_id, $reserved, (int) $result['credits']);
            $settled = true;

            // Keep the last known prices. An empty page is usually a closed store or a wrong search.
            if (! $result['items']) {
                throw new PriceSourceException("{$platform} shows no products for this in {$place['label']}.", credits: $result['credits']);
            }

            // Paid for from here on, so count it even if saving fails. Otherwise a fault in
            // saving would make the hourly run buy the same check again and again.
            $this->log($source, $watch->workspace_id, $watch->id, $platform, $place, count($result['items']), $result['credits']);
            $changes = DB::transaction(fn () => $this->save($source, $watch, $platform, $place, $result['items']));
        } catch (PriceSourceException $e) {
            if (! $settled && $reserved > 0) {
                $this->settleApiCredits($watch->workspace_id, $reserved, $e->credits);
                $settled = true;
            }
            if ($providerCalled || $reserved > 0) {
                $this->log($source, $watch->workspace_id, $watch->id, $platform, $place, 0, $e->credits, $e->getMessage());
            }
            throw $e;
        } finally {
            $lock->release();
        }

        $this->raiseAlerts($watch, $platform, $place, $changes);

        return ['items' => count($result['items']), 'cuts' => count($changes['cuts']), 'sold_out' => count($changes['sold_out'])];
    }

    /** Categories to choose from. They rarely change, so one paid lookup is reused for a week. */
    public function categories(string $wid, string $platform, array $place): array
    {
        $source = $this->sources->for($wid);
        $key = "price-categories:{$source->name()}:{$platform}:{$place['pincode']}";
        if ($cached = Cache::get($key)) {
            return $cached;
        }
        if ($this->sources->isAdminReview()) {
            throw new PriceSourceException('Admin review cannot fetch new categories. Ask the brand to run this lookup.');
        }
        if (! $this->withinLimit($wid, 'product')) {
            throw $this->limitException($wid);
        }

        if (! $this->sources->usesApiCredits($wid)) {
            $list = $source->categories($platform, $place);
            $this->log($source, $wid, null, $platform, $place, count($list), $this->sources->isLive($wid) ? 1 : 0);
            Cache::put($key, $list, now()->addWeek());

            return $list;
        }

        $reserved = $this->reserveApiCredits($wid, 'product', $source);
        try {
            $list = $source->categories($platform, $place);
            $this->settleApiCredits($wid, $reserved, 1);
        } catch (PriceSourceException $e) {
            $this->settleApiCredits($wid, $reserved, $e->credits);
            $this->log($source, $wid, null, $platform, $place, 0, $e->credits, $e->getMessage());

            throw $e;
        }
        $this->log($source, $wid, null, $platform, $place, count($list), 1);
        Cache::put($key, $list, now()->addWeek());

        return $list;
    }

    private function limitException(string $wid): PriceSourceException
    {
        if ($this->sources->usesApiCredits($wid)) {
            return new PriceSourceException('Your API credit balance is too low for this request.');
        }

        return new PriceSourceException('All price checks in your plan are used for this month.');
    }

    /** Reserve the maximum provider cost only for a valid API-paid workspace. */
    private function reserveApiCredits(string $wid, string $kind, PriceSource $source): int
    {
        if (! $this->sources->usesApiCredits($wid)) {
            return 0;
        }
        $cost = max(0, $source->cost($kind));
        if ($cost > 0) {
            $this->ledger->consume($wid, $cost, 'Reserved QuickCommerceAPI '.$kind.' check');
        }

        return $cost;
    }

    /** Settle a reserve to the actual provider credit cost, refunding any difference. */
    private function settleApiCredits(string $wid, int $reserved, int $actual): void
    {
        if ($reserved === 0) {
            return;
        }
        $difference = $reserved - max(0, $actual);
        if ($difference > 0) {
            $this->ledger->add($wid, $difference, null, 'Refund unused QuickCommerceAPI reserve');
        } elseif ($difference < 0) {
            $this->ledger->consume($wid, -$difference, 'Additional QuickCommerceAPI credits used');
        }
    }

    private function save(PriceSource $source, CompetitorWatch $watch, string $platform, array $place, array $items): array
    {
        $now = now();
        $known = CompetitorProduct::where('watch_id', $watch->id)
            ->where('platform', $platform)
            ->where('source', $source->name())
            ->get()->keyBy('external_id');
        $history = CompetitorPrice::whereIn('competitor_product_id', $known->pluck('id'))->where('pincode', $place['pincode']);
        $last = CompetitorPrice::whereIn('id', (clone $history)->selectRaw('MAX(id)')->groupBy('competitor_product_id'))
            ->get()->keyBy('competitor_product_id');

        // Whatever is not on the page any more stops being current.
        (clone $history)->where('is_current', true)->update(['is_current' => false]);

        $unchanged = [];
        $changes = ['cuts' => [], 'sold_out' => []];
        foreach (collect($items)->unique('id') as $item) {
            $listing = $this->saveListing($source, $watch, $platform, $item, $known[$item['id']] ?? null);
            $prev = $last[$listing->id] ?? null;

            if ($prev && $prev->price_paise === $item['price_paise'] && $prev->mrp_paise === $item['mrp_paise'] && $prev->in_stock === $item['in_stock']) {
                $unchanged[] = $prev->id;

                continue;
            }

            CompetitorPrice::create([
                'workspace_id' => $watch->workspace_id,
                'competitor_product_id' => $listing->id,
                'pincode' => $place['pincode'],
                'price_paise' => $item['price_paise'],
                'mrp_paise' => $item['mrp_paise'],
                'in_stock' => $item['in_stock'],
                'previous_price_paise' => $prev?->price_paise,
                'is_current' => true,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ]);

            if (! $prev || $listing->role !== 'rival') {
                continue;
            }
            if ($item['in_stock'] && $prev->price_paise * (100 - self::CUT_PERCENT) >= $item['price_paise'] * 100) {
                $changes['cuts'][] = ['id' => $listing->id, 'name' => $listing->name, 'from' => $prev->price_paise, 'to' => $item['price_paise']];
            } elseif (! $item['in_stock'] && $prev->in_stock) {
                $changes['sold_out'][] = ['id' => $listing->id];
            }
        }

        CompetitorPrice::whereIn('id', $unchanged)->update(['is_current' => true, 'last_seen_at' => $now]);

        return $changes;
    }

    private function saveListing(PriceSource $source, CompetitorWatch $watch, string $platform, array $item, ?CompetitorProduct $listing): CompetitorProduct
    {
        $short = fn ($text) => mb_substr(trim((string) $text), 0, 255) ?: null;
        [$qty, $unit] = PackSize::parse($item['pack']) ?? PackSize::parse($item['name']) ?? [null, null];
        $facts = [
            'name' => $short($item['name']),
            'brand' => $short($item['brand']),
            'pack_label' => $short($item['pack']),
            'pack_qty' => $qty,
            'pack_unit' => $unit,
            'url' => str_starts_with((string) $item['url'], 'https://') ? $item['url'] : null,
        ];

        if ($listing) {
            $listing->update($facts);

            return $listing;
        }

        return CompetitorProduct::create($facts + [
            'id' => (string) Str::uuid(),
            'workspace_id' => $watch->workspace_id,
            'watch_id' => $watch->id,
            'source' => $source->name(),
            'platform' => $platform,
            'external_id' => $item['id'],
            'role' => $this->guessRole($watch, (string) $facts['name'], $facts['brand']),
        ]);
    }

    /**
     * Is this the brand's own product, a real rival, or something that only looks related?
     * A first guess: the brand can correct it on the page, and the correction is kept.
     */
    private function guessRole(CompetitorWatch $watch, string $name, ?string $brand): string
    {
        $squash = fn (?string $s) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
        $mine = $squash(Workspace::find($watch->workspace_id)?->brand_name);
        $theirs = $squash($brand);
        $sameBrand = strlen($theirs) >= 5 && (str_starts_with($mine, $theirs) || str_starts_with($theirs, $mine));
        if ($mine !== '' && ($mine === $theirs || $sameBrand || (strlen($mine) >= 5 && str_starts_with($squash($name), $mine)))) {
            return 'own';
        }

        if ($watch->kind === 'category') {
            return 'rival';
        }

        // A real rival has every search word in its name: "vitamin c serum" is not a vitamin C face wash.
        $title = self::plain($brand.' '.$name);
        foreach (explode(' ', trim(self::plain(PackSize::strip($watch->title)))) as $word) {
            $isSmallWord = in_array($word, ['for', 'with', 'and', 'of', 'the', 'in', 'a'], true);
            if (! $isSmallWord && ! str_contains($title, ' '.$word.(strlen($word) <= 2 ? ' ' : ''))) {
                return 'ignored';
            }
        }

        return 'rival';
    }

    /** " spf 50 moisturiser " for "SPF50+ Moisturizer", so different spellings still match. */
    private static function plain(string $text): string
    {
        $text = str_replace('iz', 'is', strtolower($text));
        $text = preg_replace('/(?<=[a-z])(?=\d)|(?<=\d)(?=[a-z])/', ' ', $text);

        return ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', $text)).' ';
    }

    /**
     * Only news a brand can act on, or nobody reads the alerts: the lowest rival price went
     * below the brand's own, a rival that undercut the brand sold out, or many rivals in a
     * category cut prices at once.
     */
    private function raiseAlerts(CompetitorWatch $watch, string $platform, array $place, array $changes): void
    {
        if (! $changes['cuts'] && ! $changes['sold_out']) {
            return;
        }

        $wid = $watch->workspace_id;
        $where = $this->report->placeLabel($watch, $place['pincode']);
        $short = fn (string $name) => Str::limit($name, 60);
        $rs = TrueMargin::rsFmt(...);

        if ($watch->kind === 'category') {
            if (count($changes['cuts']) >= self::MANY_CUTS) {
                $list = array_map(fn ($c) => $short($c['name']).': '.$rs($c['from']).' to '.$rs($c['to']), array_slice($changes['cuts'], 0, self::MANY_CUTS));
                $this->alert(
                    $wid,
                    'attention',
                    count($changes['cuts']).' rivals cut prices on '.$platform.' in '.$short($watch->title),
                    implode('. ', $list).' ('.$where.').',
                    'See Competitor Prices. A sale may be running',
                );
            }

            return;
        }

        // The brand's price against the cheapest similar rival in this area, after the check.
        $here = $this->report->current($wid, $watch->id)->where('platform', $platform)->where('pincode', $place['pincode']);
        $now = $this->report->advice($wid, collect([$watch]), $here)[0] ?? null;
        if (! $now) {
            return;     // no own product chosen: the brand only wants to see prices
        }

        $cut = collect($changes['cuts'])->firstWhere('id', $now['rival']['id'] ?? null);
        if ($cut && $now['rival_is_cheaper']) {
            $sameSize = $cut['to'] === $now['rival_price_paise'] ? ''
                : ' for '.$now['rival']['pack_label'].', which is '.$rs($now['rival_price_paise']).' for '.PackSize::label($watch->pack_qty, $watch->pack_unit);
            $this->alert(
                $wid,
                'problem',
                $short($cut['name']).' cut its price on '.$platform,
                $rs($cut['from']).' to '.$rs($cut['to']).$sameSize.' ('.$where.'). For '.$now['product_name'].': '.$now['advice'],
                $now['headline'],
            );
        }

        $weAreOut = $this->report->ownIsOutOfStock($watch, $here);
        $next = $now['rival_price_paise'];
        $gone = $here->whereIn('id', array_column($changes['sold_out'], 'id'))
            ->map(fn ($row) => ['name' => $row->name, 'price' => $this->report->sameSizePrice($row, $watch)])
            ->filter(fn ($r) => $r['price'] !== null && $r['price'] < ($next ?? PHP_INT_MAX) && PriceAdvisor::isCheaper($r['price'], $now['your_price_paise']))
            ->sortBy('price')->first();
        if ($gone) {
            $this->alert(
                $wid,
                'good',
                $short($gone['name']).' is out of stock on '.$platform,
                'It was cheaper than '.$now['product_name'].'. Customers in '.$where.' cannot buy it right now. '.match (true) {
                    $weAreOut => 'But yours is out of stock there too.',
                    $next === null => 'No other similar product is in stock there.',
                    $now['rival_is_cheaper'] => 'The next cheapest costs '.$rs($next).', yours '.$rs($now['your_price_paise']).'.',
                    // A tiny gap is not a price cut, but it is still not the cheapest.
                    $next < $now['your_price_paise'] => 'The next cheapest costs '.$rs($next).', about the same as yours.',
                    default => 'You are now the cheapest at '.$rs($now['your_price_paise']).'.',
                },
                $weAreOut ? 'Send stock there today' : 'Show more ads for your product there today',
            );
        }
    }

    private function alert(string $wid, string $severity, string $title, string $detail, string $action): void
    {
        $title = ($this->sources->isLive($wid) ? '' : 'Sample: ').$title;
        $same = Alert::where('workspace_id', $wid)->where('title', $title)->where('state', 'open');

        // The same news from a second area is not a second alert. Less than a day, because
        // tomorrow's check can start a little early and may bring real news.
        if ((clone $same)->where('created_at', '>', now()->subHours(20))->exists()) {
            return;
        }

        $same->update(['state' => 'done']);     // old news about the same product
        Alert::create([
            'id' => (string) Str::uuid(),
            'workspace_id' => $wid,
            'severity' => $severity,
            'category' => 'competitor',
            'title' => $title,
            'detail' => $detail,
            'action_text' => $action,
            'owner' => 'Marketing Team',
            'state' => 'open',
        ]);
    }

    private function log(PriceSource $source, string $wid, ?string $watchId, string $platform, array $place, int $items, int $credits, ?string $error = null): void
    {
        PriceCheck::create([
            'workspace_id' => $wid,
            'watch_id' => $watchId,
            'platform' => $platform,
            'pincode' => $place['pincode'],
            'source' => $source->name(),
            'status' => $error === null ? 'ok' : 'failed',
            'items_found' => $items,
            'credits_used' => $credits,
            'error' => $error,
            'checked_at' => now(),
        ]);
    }
}
