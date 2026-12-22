<?php

namespace App\Support;

use App\Models\ChargeEntry;
use App\Models\DigestLog;
use App\Models\DigestSubscription;
use App\Models\ImportJob;
use App\Models\Product;
use App\Models\Payout;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Support\Competitors\CompetitorReport;
use Illuminate\Support\Facades\DB;

class TrueMargin
{
    public const PLATFORMS = ['Blinkit', 'Zepto', 'Swiggy Instamart', 'Flipkart Minutes'];

    public const PLANS = [
        'starter' => ['name' => 'Starter', 'price_paise' => 499900, 'platforms' => 2, 'imports_per_month' => 20, 'whatsapp' => false, 'slack' => false, 'stores_limit' => 6, 'price_checks' => 500, 'desc' => 'For new brands starting on quick commerce'],
        'pro' => ['name' => 'Pro', 'price_paise' => 1299900, 'platforms' => 4, 'imports_per_month' => 200, 'whatsapp' => false, 'slack' => true, 'stores_limit' => 20, 'price_checks' => 2000, 'desc' => 'Most popular - all 4 platforms, stores, stock, payments, alerts'],
        'scale' => ['name' => 'Scale', 'price_paise' => 2999900, 'platforms' => 4, 'imports_per_month' => 1000, 'whatsapp' => true, 'slack' => true, 'stores_limit' => 100, 'price_checks' => 8000, 'desc' => 'For growing brands - WhatsApp summary, priority support'],
    ];

    public static function currentWorkspace(string $uid): ?string
    {
        $ws = Workspace::where('user_id', $uid)->first();
        return $ws?->id;
    }

    public static function getPlan(string $wid): string
    {
        $sub = Subscription::where('workspace_id', $wid)->first();
        $plan = $sub?->plan;

        return array_key_exists($plan, self::PLANS) ? $plan : 'pro';
    }

    public static function allowedPlatforms(string $plan): array
    {
        return array_slice(self::PLATFORMS, 0, self::PLANS[$plan]['platforms']);
    }

    public static function planUsage(string $wid): array
    {
        $imports = ImportJob::where('workspace_id', $wid)
            ->where('status', 'loaded')
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
        $stores = Store::where('workspace_id', $wid)->count();

        return ['imports_used' => (int) $imports, 'stores' => (int) $stores];
    }

    public static function formatIndian($n): string
    {
        $n = (int) round(abs($n));
        $s = (string) $n;
        if (strlen($s) <= 3) {
            return (string) $n;
        }
        $last3 = substr($s, -3);
        $rest = substr($s, 0, -3);
        $parts = [];
        while (strlen($rest) > 2) {
            array_unshift($parts, substr($rest, -2));
            $rest = substr($rest, 0, -2);
        }
        if ($rest !== '') {
            array_unshift($parts, $rest);
        }

        return implode(',', $parts) . ',' . $last3;
    }

    public static function rsFmt($paise): string
    {
        return 'Rs ' . self::formatIndian(round($paise / 100));
    }

    /**
     * Aggregate charges into product x platform x store rows.
     */
    public static function marginRows(string $wid): array
    {
        $rows = DB::table('charge_entries as ce')
            ->join('products as p', 'p.id', '=', 'ce.product_id')
            ->join('channels as ch', 'ch.id', '=', 'ce.channel_id')
            ->join('stores as s', 's.id', '=', 'ce.store_id')
            ->where('ce.workspace_id', $wid)
            ->select([
                'p.code as product_code', 'p.name as product_name', 'p.mrp_paise', 'p.cost_paise',
                'ch.name as platform', 's.store_code', 's.name as store_name', 's.city',
                DB::raw("SUM(CASE WHEN ce.charge_type='gross_sales' THEN ce.amount_paise ELSE 0 END) as revenue"),
                DB::raw("SUM(CASE WHEN ce.charge_type='commission' THEN ce.amount_paise ELSE 0 END) as commission"),
                DB::raw("SUM(CASE WHEN ce.charge_type='promo_funding' THEN ce.amount_paise ELSE 0 END) as promo"),
                DB::raw("SUM(CASE WHEN ce.charge_type='returns' THEN ce.amount_paise ELSE 0 END) as returns"),
                DB::raw("SUM(CASE WHEN ce.charge_type='cogs' THEN ce.amount_paise ELSE 0 END) as cogs"),
                DB::raw("SUM(CASE WHEN ce.charge_type='writeoff_expiry' THEN ce.amount_paise ELSE 0 END) as writeoff"),
                DB::raw('SUM(ce.amount_paise) as kept'),
            ])
            ->groupBy(['p.id', 'p.code', 'p.name', 'p.mrp_paise', 'p.cost_paise', 'ch.id', 'ch.name', 's.id', 's.store_code', 's.name', 's.city'])
            ->orderBy('kept')
            ->get();

        return $rows->map(function ($r) {
            $kept = (int) ($r->kept ?? 0);
            $rev = (int) ($r->revenue ?? 0);
            $per100 = $rev ? round($kept / $rev * 100, 1) : 0;
            if ($kept < 0) {
                $status = 'Losing money';
                $key = 'red';
            } elseif ($per100 < 8) {
                $status = 'Barely making';
                $key = 'amber';
            } else {
                $status = 'Good';
                $key = 'green';
            }
            $comm = abs((int) ($r->commission ?? 0));
            $promo = abs((int) ($r->promo ?? 0));
            $commPct = $rev ? $comm / $rev * 100 : 0;
            $promoPct = $rev ? $promo / $rev * 100 : 0;
            $writeoff = abs((int) ($r->writeoff ?? 0));

            if ($kept < 0) {
                $reason = 'Platform takes ' . round($commPct) . '% + discount ' . round($promoPct) . '%. Total ' . round($commPct + $promoPct) . '% goes away. Nothing left after product cost.';
            } elseif ($writeoff != 0) {
                $reason = 'Selling slow. Expired stock loss ' . self::rsFmt($writeoff) . '. Clear old stock faster.';
            } elseif ($per100 < 8) {
                $reason = 'Profit is very low. Platform ' . round($commPct) . '% + discount ' . round($promoPct) . '% is high.';
            } else {
                $reason = 'Good sales, discount is low. Keep ordering.';
            }

            return [
                'product_code' => $r->product_code, 'product_name' => $r->product_name,
                'platform' => $r->platform, 'store_code' => $r->store_code, 'store_name' => $r->store_name, 'city' => $r->city,
                'revenue_paise' => $rev, 'kept_paise' => $kept, 'per100' => $per100,
                'commission_paise' => (int) ($r->commission ?? 0), 'promo_paise' => (int) ($r->promo ?? 0),
                'returns_paise' => (int) ($r->returns ?? 0), 'cogs_paise' => (int) ($r->cogs ?? 0),
                'writeoff_paise' => (int) ($r->writeoff ?? 0),
                'status' => $status, 'status_key' => $key, 'reason' => $reason,
            ];
        })->all();
    }

    public static function buildDigestText(string $wid): string
    {
        $rows = self::marginRows($wid);
        $totalRev = array_sum(array_column($rows, 'revenue_paise'));
        $totalKept = array_sum(array_column($rows, 'kept_paise'));
        $per100 = $totalRev ? round($totalKept / $totalRev * 100, 1) : 0;
        $losing = array_values(array_filter($rows, fn ($r) => $r['kept_paise'] < 0));

        $lines = [];
        $lines[] = 'TrueMargin Weekly Summary - Quick Commerce';
        $lines[] = 'Total Sales: ' . self::rsFmt($totalRev);
        $lines[] = 'Money You Kept: ' . self::rsFmt($totalKept) . ' (Rs ' . $per100 . ' out of Rs 100)';
        $lines[] = '';
        $lines[] = 'Things to fix:';
        if ($losing) {
            foreach (array_slice($losing, 0, 3) as $r) {
                $lines[] = '- ' . $r['product_name'] . ' losing money on ' . $r['platform'] . '. Lost ' . self::rsFmt(abs($r['kept_paise'])) . '. Increase price or reduce discount.';
            }
        } else {
            $lines[] = '- No products losing money. Good work.';
        }
        $lines[] = '';
        $lines[] = 'Platform result:';
        $plats = [];
        foreach ($rows as $r) {
            $plats[$r['platform']] = $plats[$r['platform']] ?? ['revenue' => 0, 'kept' => 0];
            $plats[$r['platform']]['revenue'] += $r['revenue_paise'];
            $plats[$r['platform']]['kept'] += $r['kept_paise'];
        }
        foreach ($plats as $name => $v) {
            $p100 = $v['revenue'] ? round($v['kept'] / $v['revenue'] * 100, 1) : 0;
            $lines[] = '- ' . $name . ': Sales ' . self::rsFmt($v['revenue']) . ', Kept ' . self::rsFmt($v['kept']) . ' (Rs ' . $p100 . ' per Rs 100)';
        }
        array_push($lines, ...app(CompetitorReport::class)->digestLines($wid));
        $lines[] = '';
        $lines[] = 'Open TrueMargin dashboard for full details.';

        return implode("\n", $lines);
    }

    public static function sendDigestChannel(string $channel, string $destination, string $text): array
    {
        try {
            if ($channel === 'slack') {
                $url = $destination ?: (string) env('SLACK_WEBHOOK_URL', '');
                if ($url) {
                    $res = @file_get_contents($url, false, stream_context_create([
                        'http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode(['text' => $text]), 'timeout' => 10],
                    ]));
                    return $res !== false ? ['sent', 'Slack delivered'] : ['failed', 'Slack send failed'];
                }
                return ['demo', 'Demo mode: Slack webhook not configured. Message logged. Set SLACK_WEBHOOK_URL to go live.'];
            }
            if ($channel === 'whatsapp') {
                $url = (string) env('WHATSAPP_API_URL', '');
                $token = (string) env('WHATSAPP_API_TOKEN', '');
                if ($url && $token && $destination) {
                    $res = @file_get_contents($url, false, stream_context_create([
                        'http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nAuthorization: Bearer $token", 'content' => json_encode(['to' => $destination, 'message' => $text]), 'timeout' => 10],
                    ]));
                    return $res !== false ? ['sent', 'WhatsApp delivered'] : ['failed', 'WhatsApp send failed'];
                }
                return ['demo', 'Demo mode: WhatsApp API not configured. Message logged. Set WHATSAPP_API_URL + WHATSAPP_API_TOKEN to go live.'];
            }
            if ($channel === 'email') {
                if (!$destination) {
                    return ['failed', 'No email address set. Add one in Digest settings.'];
                }
                $mailer = (string) config('mail.default');
                $username = (string) config('mail.mailers.smtp.username', '');
                $password = (string) config('mail.mailers.smtp.password', '');

                $placeholder = str_contains($username, 'yourdomain') || str_contains($username, 'example.com');

                if ($mailer === 'log' || $username === '' || $password === '' || $placeholder) {
                    return ['demo', 'Demo mode: Email logged. Set real SMTP details (MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD) to send real emails.'];
                }
                \Illuminate\Support\Facades\Mail::raw($text, function ($m) use ($destination) {
                    $m->to($destination)->subject('TrueMargin Weekly Summary - Quick Commerce');
                });

                return ['sent', 'Email sent to ' . $destination];
            }

            return ['failed', 'Unknown channel'];
        } catch (\Throwable $e) {
            return ['failed', $channel . ' send failed: ' . $e->getMessage()];
        }
    }

    public static function logDigest(string $wid, string $channel, string $destination, string $status, string $text): void
    {
        DigestLog::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'workspace_id' => $wid,
            'channel' => $channel,
            'destination' => $destination,
            'status' => $status,
            'message_preview' => mb_substr($text, 0, 500),
        ]);
    }

    public static function digestSub(string $wid): ?DigestSubscription
    {
        return DigestSubscription::where('workspace_id', $wid)->first();
    }

    public static function productById(string $id): ?Product
    {
        return Product::find($id);
    }

    public static function payoutExpected(string $wid): int
    {
        return (int) Payout::where('workspace_id', $wid)->sum('expected_paise');
    }
}
