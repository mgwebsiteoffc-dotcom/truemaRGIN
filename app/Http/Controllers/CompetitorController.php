<?php

namespace App\Http\Controllers;

use App\Models\CompetitorPrice;
use App\Models\CompetitorProduct;
use App\Models\CompetitorWatch;
use App\Models\Product;
use App\Models\Workspace;
use App\Support\Competitors\CompetitorReport;
use App\Support\Competitors\PackSize;
use App\Support\Competitors\PriceSourceException;
use App\Support\Competitors\PriceSources;
use App\Support\Competitors\PriceTracker;
use App\Support\TrueMargin;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CompetitorController extends Controller
{
    /** Pressing "Check now" again within this many minutes does not pay for a second check. */
    private const FRESH_MINUTES = 15;

    private const PLACE_RULES = [
        'label' => 'required|string|max:60',
        'city' => 'nullable|string|max:60',
        'pincode' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
        'lat' => 'required|numeric|between:6,38',
        'lon' => 'required|numeric|between:68,98',
    ];

    public function __construct(
        private PriceTracker $tracker,
        private CompetitorReport $report,
        private PriceSources $sources,
    ) {}

    private function wid(Request $request): string
    {
        $wid = $this->requireWorkspace($request);

        // Checks can cost money, so a brand on hold must not start them.
        if (Workspace::where('id', $wid)->value('plan_status') === 'suspended') {
            throw new HttpResponseException(response()->json(['error' => 'Your account is suspended'], 403));
        }

        return $wid;
    }

    public function index(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $watches = CompetitorWatch::where('workspace_id', $wid)->orderBy('created_at')->get();
        $current = $this->report->current($wid);
        $advice = $this->report->advice($wid, $watches, $current);
        $positions = $this->report->positions($wid, $watches, $current);
        $checks = $this->report->lastChecks($wid);
        $products = Product::where('workspace_id', $wid)->orderBy('name')->get();

        $rows = $watches->map(fn ($w) => $this->watchRow($w, $products, $current, $checks[$w->id] ?? collect()) + [
            'position' => $positions[$w->id] ?? null,
        ]);

        return response()->json([
            'live' => $this->sources->isLive($wid),
            'live_available' => $this->sources->hasLive(),
            'admin_review' => $this->sources->isAdminReview(),
            'usage' => $this->tracker->usage($wid) + ['needed' => $rows->sum('checks_a_month')],
            'cheaper_count' => count(array_filter($advice, fn ($a) => $a['rival_is_cheaper'])),
            'cuts_7_days' => $this->report->priceCuts($wid, now()->subDays(7)),
            'advice' => $advice,
            'watches' => $rows,
            'form' => [
                'platforms' => TrueMargin::allowedPlatforms(TrueMargin::getPlan($wid)),
                'places' => $this->knownPlaces($watches),
                'products' => $products->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'words' => PackSize::strip($p->name),
                    'pack' => PackSize::label(...(PackSize::parse($p->name) ?? [null, null])),
                ]),
                'cost' => [
                    'product' => $this->sources->for($wid)->cost('product'),
                    'category' => $this->sources->for($wid)->cost('category'),
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $in = $this->input($request, [
            'kind' => 'required|in:product,category',
            'title' => 'required|string|min:2|max:100',
            'product_id' => ['nullable', 'string', Rule::exists('products', 'id')->where('workspace_id', $wid)],
            'category_id' => 'required_if:kind,category|nullable|string|max:100',
            'platforms' => ['required', 'array', 'min:1', Rule::when($request->input('kind') === 'category', 'max:1')],
            'platforms.*' => ['distinct', Rule::in(TrueMargin::allowedPlatforms(TrueMargin::getPlan($wid)))],
            'places' => 'required|array|min:1|max:10',
            'pack' => 'nullable|string|max:30',
            'every_hours' => ['required', Rule::in([3, 6, 12, 24])],
        ] + collect(self::PLACE_RULES)->mapWithKeys(fn ($rule, $field) => ["places.*.$field" => $rule])->all());

        $pack = null;
        if (! empty($in['pack'])) {
            $pack = PackSize::parse($in['pack']) ?? $this->fail('Write the pack size like 30 ml, 100 g or 6 pcs');
        }

        $watch = CompetitorWatch::create([
            'id' => (string) Str::uuid(),
            'workspace_id' => $wid,
            'product_id' => $in['product_id'] ?? null,
            'kind' => $in['kind'],
            'title' => trim($in['title']),
            'category_id' => $in['kind'] === 'category' ? $in['category_id'] : null,
            'platforms' => array_values($in['platforms']),
            'places' => collect($in['places'])->unique('pincode')->map(fn ($p) => [
                'label' => trim($p['label']),
                'city' => trim($p['city'] ?? ''),
                'pincode' => (string) $p['pincode'],
                'lat' => (float) $p['lat'],
                'lon' => (float) $p['lon'],
            ])->values()->all(),
            'pack_qty' => $pack[0] ?? null,
            'pack_unit' => $pack[1] ?? null,
            'every_hours' => (int) $in['every_hours'],
        ]);

        return response()->json(['ok' => true, 'id' => $watch->id, 'pairs' => $this->pairList($watch)]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $watch = $this->findWatch($request, $id);
        $current = $this->report->current($watch->workspace_id, $watch->id);

        return response()->json([
            'id' => $watch->id,
            'title' => $watch->title,
            'pack' => PackSize::label($watch->pack_qty, $watch->pack_unit),
            'products' => $this->report->listings($watch, $current),
        ]);
    }

    /** One app in one area per call, so no request runs long. */
    public function check(Request $request, string $id): JsonResponse
    {
        $watch = $this->findWatch($request, $id);

        foreach ($this->tracker->pairs($watch) as [$platform, $place]) {
            if ($platform !== $request->input('platform') || $place['pincode'] !== (string) $request->input('pincode')) {
                continue;
            }

            $last = $this->tracker->lastCheck($watch, $platform, $place);
            if ($last?->status === 'ok' && $last->checked_at->gt(now()->subMinutes(self::FRESH_MINUTES))) {
                return response()->json(['ok' => true, 'fresh' => true, 'items' => (int) $last->items_found]);
            }

            try {
                return response()->json(['ok' => true, 'fresh' => false] + $this->tracker->check($watch, $platform, $place));
            } catch (PriceSourceException $e) {
                return response()->json(['ok' => false, 'error' => $e->getMessage(), 'stop' => $e->stopAll]);
            }
        }

        return response()->json(['error' => 'This app or area is not part of this watch'], 404);
    }

    public function remove(Request $request, string $id): JsonResponse
    {
        $watch = $this->findWatch($request, $id);

        // Rows in price_checks stay: they are what the monthly limit is counted from.
        DB::transaction(function () use ($watch) {
            CompetitorPrice::whereIn('competitor_product_id', CompetitorProduct::where('watch_id', $watch->id)->select('id'))->delete();
            CompetitorProduct::where('watch_id', $watch->id)->delete();
            $watch->delete();
        });

        return response()->json(['ok' => true, 'message' => 'Stopped watching '.$watch->title]);
    }

    /** The brand corrects our guess: a real rival, its own product, or not related. */
    public function role(Request $request, string $id): JsonResponse
    {
        $wid = $this->wid($request);
        $in = $this->input($request, ['role' => 'required|in:rival,own,ignored']);

        $product = CompetitorProduct::where('workspace_id', $wid)->find($id) ?? $this->fail('Product not found', 404);
        $product->update(['role' => $in['role']]);

        return response()->json(['ok' => true]);
    }

    public function categories(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $in = $this->input($request, self::PLACE_RULES + [
            'platform' => ['required', Rule::in(TrueMargin::allowedPlatforms(TrueMargin::getPlan($wid)))],
        ]);

        try {
            return response()->json(['data' => $this->tracker->categories($wid, $in['platform'], $in)]);
        } catch (PriceSourceException $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    private function watchRow(CompetitorWatch $watch, Collection $products, Collection $current, Collection $checks): array
    {
        $pairs = $this->pairList($watch);
        $active = $checks->filter(fn ($c) => in_array([$c->platform, $c->pincode], array_map(fn ($p) => [$p['platform'], $p['pincode']], $pairs), true));

        return [
            'id' => $watch->id,
            'kind' => $watch->kind,
            'title' => $watch->title,
            'product_name' => $products->firstWhere('id', $watch->product_id)?->name,
            'pack' => PackSize::label($watch->pack_qty, $watch->pack_unit),
            'platforms' => $watch->platforms,
            'places' => array_map(fn ($p) => $this->report->placeLabel($watch, $p['pincode']), $watch->places),
            'pairs' => $pairs,
            'every_hours' => $watch->every_hours,
            'checks_a_month' => $this->tracker->monthlyNeed($watch),
            'rivals' => $current->where('watch_id', $watch->id)->where('role', 'rival')->unique('id')->count(),
            'last_check' => $active->where('status', 'ok')->max('checked_at')?->toIso8601String(),
            'problem' => $active->firstWhere('status', 'failed')?->error,
        ];
    }

    private function pairList(CompetitorWatch $watch): array
    {
        return array_map(fn ($pair) => [
            'platform' => $pair[0],
            'pincode' => $pair[1]['pincode'],
            'place' => $pair[1]['label'],
        ], $this->tracker->pairs($watch));
    }

    /** The ready-made areas plus any the brand added itself. */
    private function knownPlaces(Collection $watches): array
    {
        return collect(PriceTracker::PLACES)->concat($watches->pluck('places')->flatten(1))->unique('pincode')->values()->all();
    }

    private function findWatch(Request $request, string $id): CompetitorWatch
    {
        return CompetitorWatch::where('workspace_id', $this->wid($request))->find($id) ?? $this->fail('This watch was not found', 404);
    }

    private function input(Request $request, array $rules): array
    {
        $check = Validator::make($request->all(), $rules, [
            'title.*' => 'Write what to search for, for example Vitamin C Serum',
            'category_id.*' => 'Choose a category',
            'platforms.required' => 'Choose at least one app',
            'platforms.max' => 'A category belongs to one app. Choose one app',
            'platforms.*.in' => 'This app is not included in your plan. Upgrade to Pro to see all 4 platforms.',
            'places.required' => 'Choose at least one area',
            'places.max' => 'Choose 10 areas or fewer',
            'places.*.label.*' => 'Write the area name',
            'places.*.pincode.*' => 'Write a 6 digit pincode',
            'places.*.lat.*' => 'Copy the map location from Google Maps, like 28.6460, 77.3695',
            'places.*.lon.*' => 'Copy the map location from Google Maps, like 28.6460, 77.3695',
            'product_id.exists' => 'This product was not found in your product list',
        ]);

        return $check->fails() ? $this->fail($check->errors()->first()) : $check->validated();
    }

    private function fail(string $message, int $status = 400): never
    {
        throw new HttpResponseException(response()->json(['error' => $message], $status));
    }
}
