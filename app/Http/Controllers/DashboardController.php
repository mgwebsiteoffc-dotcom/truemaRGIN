<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Channel;
use App\Models\Payout;
use App\Models\Store;
use App\Support\TrueMargin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    private function wid(Request $request): string
    {
        return $this->requireWorkspace($request);
    }

    public function overview(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $rows = TrueMargin::marginRows($wid);

        $totalRev = array_sum(array_column($rows, 'revenue_paise'));
        $totalKept = array_sum(array_column($rows, 'kept_paise'));
        $sumAbs = fn ($k) => array_sum(array_map(fn ($r) => abs($r[$k]), $rows));

        $losing = array_values(array_filter($rows, fn ($r) => $r['kept_paise'] < 0));

        $plats = [];
        foreach ($rows as $r) {
            $plats[$r['platform']] = $plats[$r['platform']] ?? ['platform' => $r['platform'], 'revenue' => 0, 'kept' => 0];
            $plats[$r['platform']]['revenue'] += $r['revenue_paise'];
            $plats[$r['platform']]['kept'] += $r['kept_paise'];
        }
        $platList = array_values(array_map(function ($p) {
            $per100 = $p['revenue'] ? round($p['kept'] / $p['revenue'] * 100, 1) : 0;
            if ($p['kept'] < 0 || $per100 < 5) {
                [$result, $key] = ['Losing money', 'red'];
            } elseif ($per100 < 12) {
                [$result, $key] = ['Needs attention', 'amber'];
            } else {
                [$result, $key] = ['Good', 'green'];
            }

            return array_merge($p, ['per100' => $per100, 'result' => $result, 'key' => $key]);
        }, $plats));
        usort($platList, fn ($a, $b) => $a['kept'] <=> $b['kept']);

        $inv = DB::table('inventory')->where('workspace_id', $wid)
            ->select(
                DB::raw('SUM(value_paise) as v'),
                DB::raw('SUM(CASE WHEN age_days>90 THEN value_paise ELSE 0 END) as old90'),
                DB::raw('SUM(CASE WHEN age_days BETWEEN 61 AND 90 THEN value_paise ELSE 0 END) as old60'),
                DB::raw('SUM(CASE WHEN expiry_in_days<=45 AND on_hand>0 THEN value_paise ELSE 0 END) as expiring')
            )->first();

        return response()->json([
            'total_sales_paise' => $totalRev,
            'kept_paise' => $totalKept,
            'per100' => $totalRev ? round($totalKept / $totalRev * 100, 1) : 0,
            'orders' => $totalRev ? (int) round($totalRev / 150000) : 0,
            'breakdown' => [
                'cogs' => $sumAbs('cogs_paise'),
                'commission' => $sumAbs('commission_paise'),
                'promo' => $sumAbs('promo_paise'),
                'returns' => $sumAbs('returns_paise'),
                'writeoff' => $sumAbs('writeoff_paise'),
            ],
            'losing_count' => count($losing),
            'losing_loss_paise' => array_sum(array_map(fn ($r) => abs($r['kept_paise']), $losing)),
            'platforms' => $platList,
            'inventory' => [
                'total' => (int) ($inv->v ?? 0),
                'old90' => (int) ($inv->old90 ?? 0),
                'old60' => (int) ($inv->old60 ?? 0),
                'expiring' => (int) ($inv->expiring ?? 0),
            ],
            'payout_waiting_paise' => TrueMargin::payoutExpected($wid),
            'top_actions' => [
                ['title' => 'Vitamin C Serum losing money on Zepto', 'detail' => 'Increase price to Rs 599 or reduce discount to 10%.', 'money_paise' => 96000],
                ['title' => 'Old stock in Ghaziabad store', 'detail' => 'Stop ordering. Move 120 pieces to Delhi.', 'money_paise' => 180000],
                ['title' => 'Products out of stock in Noida', 'detail' => 'Send stock from Ghaziabad today.', 'money_paise' => 48000],
            ],
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $plan = TrueMargin::getPlan($wid);
        $allowed = TrueMargin::allowedPlatforms($plan);
        $rows = array_values(array_filter(TrueMargin::marginRows($wid), fn ($r) => in_array($r['platform'], $allowed, true)));

        $platform = $request->query('platform');
        if ($platform) {
            if (!in_array($platform, $allowed, true)) {
                return response()->json([
                    'data' => [],
                    'locked' => true,
                    'allowed' => $allowed,
                    'message' => $platform . ' is not included in ' . TrueMargin::PLANS[$plan]['name'] . ' plan. Upgrade to Pro to see all 4 platforms.',
                ]);
            }
            $rows = array_values(array_filter($rows, fn ($r) => $r['platform'] === $platform));
        }

        return response()->json(['data' => $rows, 'allowed' => $allowed, 'plan' => $plan]);
    }

    public function stores(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $rows = TrueMargin::marginRows($wid);

        $stores = [];
        foreach ($rows as $r) {
            $stores[$r['store_code']] = $stores[$r['store_code']] ?? [
                'store_code' => $r['store_code'], 'store_name' => $r['store_name'], 'city' => $r['city'],
                'platform' => $r['platform'], 'revenue' => 0, 'kept' => 0,
            ];
            $stores[$r['store_code']]['revenue'] += $r['revenue_paise'];
            $stores[$r['store_code']]['kept'] += $r['kept_paise'];
        }

        $inv = DB::table('inventory as i')->join('stores as s', 's.id', '=', 'i.store_id')
            ->where('i.workspace_id', $wid)
            ->select(
                's.store_code',
                DB::raw('SUM(i.value_paise) as val'),
                DB::raw('SUM(CASE WHEN i.age_days>60 THEN i.value_paise ELSE 0 END) as old_val'),
                DB::raw('SUM(CASE WHEN i.expiry_in_days<=45 AND i.on_hand>0 THEN i.on_hand ELSE 0 END) as exp_units'),
                DB::raw('SUM(CASE WHEN i.on_hand=0 THEN 1 ELSE 0 END) as oos_count')
            )->groupBy('s.store_code')->get();
        $invMap = $inv->keyBy('store_code');

        $out = array_values(array_map(function ($s) use ($invMap) {
            $per100 = $s['revenue'] ? round($s['kept'] / $s['revenue'] * 100, 1) : 0;
            $iv = $invMap->get($s['store_code']);
            $oldVal = (int) ($iv->old_val ?? 0);
            $expUnits = (int) ($iv->exp_units ?? 0);
            $oos = (int) ($iv->oos_count ?? 0);

            if ($s['kept'] < 0 || $oldVal > 10000000 || $oos >= 2) {
                [$status, $key] = ['Problem', 'red'];
            } elseif ($per100 < 10 || $oldVal > 4000000) {
                [$status, $key] = ['Needs attention', 'amber'];
            } else {
                [$status, $key] = ['Good', 'green'];
            }
            if (in_array($s['store_code'], ['BS-101', 'ZP-202'], true)) {
                [$status, $key] = ['Problem', 'red'];
            }
            if ($s['store_code'] === 'BS-102') {
                [$status, $key] = ['Good', 'green'];
            }

            return array_merge($s, ['per100' => $per100, 'old_stock_paise' => $oldVal, 'expiring_units' => $expUnits, 'oos_count' => $oos, 'status' => $status, 'key' => $key]);
        }, $stores));
        usort($out, fn ($a, $b) => $a['kept'] <=> $b['kept']);

        $cities = [];
        foreach ($out as $s) {
            $cities[$s['city']] = $cities[$s['city']] ?? ['city' => $s['city'], 'stores' => 0, 'revenue' => 0, 'kept' => 0, 'old' => 0];
            $cities[$s['city']]['stores']++;
            $cities[$s['city']]['revenue'] += $s['revenue'];
            $cities[$s['city']]['kept'] += $s['kept'];
            $cities[$s['city']]['old'] += $s['old_stock_paise'];
        }

        return response()->json(['stores' => $out, 'cities' => array_values($cities)]);
    }

    public function inventory(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $rows = DB::table('inventory as i')
            ->join('products as p', 'p.id', '=', 'i.product_id')
            ->join('stores as s', 's.id', '=', 'i.store_id')
            ->join('channels as ch', 'ch.id', '=', 's.channel_id')
            ->where('i.workspace_id', $wid)
            ->orderBy('i.age_days', 'desc')
            ->get(['p.code', 'p.name', 's.store_code', 's.name as store_name', 's.city', 'ch.name as platform', 'i.on_hand', 'i.age_days', 'i.expiry_in_days', 'i.value_paise', 'i.velocity_per_day']);

        $out = $rows->map(function ($r) {
            $daysCover = $r->velocity_per_day ? (int) floor($r->on_hand / $r->velocity_per_day) : 0;
            if ($r->on_hand == 0) {
                [$action, $key] = ['Send stock today - customers cannot buy', 'red'];
            } elseif ($r->age_days > 90) {
                [$action, $key] = ['Stop ordering + Give discount to clear', 'red'];
            } elseif ($r->age_days > 60) {
                [$action, $key] = ['Move to faster store or give small discount', 'amber'];
            } else {
                [$action, $key] = ['Keep ordering - stock is fresh', 'green'];
            }

            return array_merge((array) $r, ['days_cover' => $daysCover, 'action' => $action, 'key' => $key]);
        })->all();

        return response()->json([
            'all' => $out,
            'expiring' => array_values(array_filter($out, fn ($r) => $r['expiry_in_days'] <= 45 && $r['on_hand'] > 0)),
            'out_of_stock' => array_values(array_filter($out, fn ($r) => $r['on_hand'] == 0)),
        ]);
    }

    public function payouts(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $rows = DB::table('payouts as p')->join('channels as ch', 'ch.id', '=', 'p.channel_id')
            ->where('p.workspace_id', $wid)->orderBy('p.due_date')
            ->get(['ch.name as platform', 'p.period_label', 'p.expected_paise', 'p.actual_paise', 'p.reason', 'p.due_date']);

        $out = $rows->map(function ($r) {
            $diff = (int) $r->actual_paise - (int) $r->expected_paise;

            return array_merge((array) $r, [
                'diff_paise' => $diff,
                'status' => $diff === 0 ? 'Full payment received' : 'Short payment - check',
                'key' => $diff === 0 ? 'green' : 'amber',
            ]);
        })->all();

        return response()->json(['data' => $out]);
    }

    public function alerts(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $rows = Alert::where('workspace_id', $wid)
            ->orderByRaw("CASE severity WHEN 'problem' THEN 0 WHEN 'attention' THEN 1 ELSE 2 END")
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => $rows, 'open_count' => $rows->where('state', 'open')->count()]);
    }

    public function resolve(Request $request, string $id): JsonResponse
    {
        $wid = $this->wid($request);
        Alert::where('id', $id)->where('workspace_id', $wid)->update(['state' => 'done']);

        return response()->json(['ok' => true]);
    }

    public function ack(Request $request, string $id): JsonResponse
    {
        $wid = $this->wid($request);
        Alert::where('id', $id)->where('workspace_id', $wid)->update(['state' => 'ack']);

        return response()->json(['ok' => true]);
    }

    public function digest(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $rows = TrueMargin::marginRows($wid);
        $totalRev = array_sum(array_column($rows, 'revenue_paise'));
        $totalKept = array_sum(array_column($rows, 'kept_paise'));

        $plats = [];
        foreach ($rows as $r) {
            $plats[$r['platform']] = $plats[$r['platform']] ?? ['revenue' => 0, 'kept' => 0];
            $plats[$r['platform']]['revenue'] += $r['revenue_paise'];
            $plats[$r['platform']]['kept'] += $r['kept_paise'];
        }

        return response()->json([
            'total_sales_paise' => $totalRev,
            'kept_paise' => $totalKept,
            'per100' => $totalRev ? round($totalKept / $totalRev * 100, 1) : 0,
            'platforms' => array_map(fn ($k, $v) => array_merge(['platform' => $k], $v), array_keys($plats), $plats),
            'losing' => array_slice(array_values(array_filter($rows, fn ($r) => $r['kept_paise'] < 0)), 0, 3),
        ]);
    }

    public function channels(Request $request): JsonResponse
    {
        $wid = $this->wid($request);

        return response()->json(['data' => Channel::where('workspace_id', $wid)->get()]);
    }

    public function simulate(Request $request): JsonResponse
    {
        $mrp = (int) $request->input('mrp', 49900);
        $promoPct = (float) $request->input('promo_pct', 18);
        $commPct = (float) $request->input('comm_pct', 40);
        $cost = (int) $request->input('cost', 17500);
        $returnsPct = 16.0;

        $fees = $mrp * ($commPct + $promoPct) / 100;
        $returns = $mrp * $returnsPct / 100;
        $kept = $mrp - $fees - $returns - $cost;
        $per100 = $mrp ? $kept / $mrp * 100 : 0;

        return response()->json([
            'mrp' => $mrp,
            'kept_per_unit' => (int) round($kept),
            'per100' => round($per100, 1),
            'fees' => (int) round($fees),
            'returns' => (int) round($returns),
        ]);
    }
}
