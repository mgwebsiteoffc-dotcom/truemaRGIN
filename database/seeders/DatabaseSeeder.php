<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\Channel;
use App\Models\ChargeEntry;
use App\Models\DigestSubscription;
use App\Models\Inventory;
use App\Models\Payout;
use App\Models\Product;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('email', 'demo@truemargin.in')->exists()) {
            return;
        }

        // Superadmin - manages every brand from the admin panel.
        User::create([
            'id' => (string) Str::uuid(),
            'email' => 'admin@truemargin.in',
            'password_hash' => hash('sha256', 'admin123'),
            'name' => 'TrueMargin Admin',
            'is_admin' => 1,
        ]);

        $uid = (string) Str::uuid();
        $wid = (string) Str::uuid();

        User::create([
            'id' => $uid,
            'email' => 'demo@truemargin.in',
            'password_hash' => hash('sha256', 'demo123'),
            'name' => 'Aarav Sharma',
        ]);

        Workspace::create([
            'id' => $wid,
            'user_id' => $uid,
            'brand_name' => 'GlowPure Naturals',
            'plan' => 'pro',
            'plan_status' => 'active',
        ]);

        $platforms = ['Blinkit', 'Zepto', 'Swiggy Instamart', 'Flipkart Minutes'];
        $chanIds = [];
        foreach ($platforms as $p) {
            $id = (string) Str::uuid();
            $chanIds[$p] = $id;
            Channel::create(['id' => $id, 'workspace_id' => $wid, 'name' => $p, 'status' => 'connected', 'last_sync' => '12 minutes ago']);
        }

        $products = [
            ['GC-VC-30', 'Vitamin C Serum 30ml', 49900, 17500],
            ['GC-HY-50', 'Hyaluronic Serum 50ml', 69900, 24500],
            ['GC-CL-20', 'Cleanser 200ml', 34900, 12200],
            ['GC-SU-15', 'Sunscreen SPF 50', 44900, 15700],
            ['GC-FW-15', 'Face Wash 150ml', 29900, 10500],
            ['GC-MO-10', 'Moisturizer 100ml', 39900, 14000],
            ['GC-TN-10', 'Toner 100ml', 32900, 11500],
            ['GC-SC-20', 'Scrub 100g', 27900, 9800],
        ];
        $prodIds = [];
        $prodMap = [];
        foreach ($products as [$code, $name, $mrp, $cost]) {
            $id = (string) Str::uuid();
            $prodIds[$code] = $id;
            $prodMap[$code] = ['mrp' => $mrp, 'cost' => $cost];
            Product::create(['id' => $id, 'workspace_id' => $wid, 'code' => $code, 'name' => $name, 'mrp_paise' => $mrp, 'cost_paise' => $cost]);
        }

        $stores = [
            ['BS-101', 'Blinkit - Ghaziabad', 'Ghaziabad', 'Blinkit'],
            ['BS-102', 'Blinkit - Delhi', 'Delhi', 'Blinkit'],
            ['BS-103', 'Blinkit - Noida', 'Noida', 'Blinkit'],
            ['BS-104', 'Blinkit - Gurgaon', 'Gurgaon', 'Blinkit'],
            ['ZP-201', 'Zepto - Ghaziabad', 'Ghaziabad', 'Zepto'],
            ['ZP-202', 'Zepto - Noida', 'Noida', 'Zepto'],
            ['ZP-203', 'Zepto - Delhi', 'Delhi', 'Zepto'],
            ['ZP-204', 'Zepto - Gurgaon', 'Gurgaon', 'Zepto'],
            ['IM-301', 'Instamart - Delhi', 'Delhi', 'Swiggy Instamart'],
            ['IM-302', 'Instamart - Gurgaon', 'Gurgaon', 'Swiggy Instamart'],
            ['IM-303', 'Instamart - Noida', 'Noida', 'Swiggy Instamart'],
            ['FM-401', 'Flipkart Minutes - Ghaziabad', 'Ghaziabad', 'Flipkart Minutes'],
        ];
        $storeIds = [];
        foreach ($stores as [$code, $name, $city, $plat]) {
            $id = (string) Str::uuid();
            $storeIds[$code] = $id;
            Store::create(['id' => $id, 'workspace_id' => $wid, 'channel_id' => $chanIds[$plat], 'store_code' => $code, 'name' => $name, 'city' => $city]);
        }

        $rows = [
            ['GC-VC-30', 'Zepto', 'ZP-202', 96000000, 40, 18, 16, 0],
            ['GC-VC-30', 'Blinkit', 'BS-102', 84000000, 32, 8, 10, 0],
            ['GC-HY-50', 'Zepto', 'ZP-204', 78000000, 38, 12, 12, 0],
            ['GC-CL-20', 'Blinkit', 'BS-101', 52000000, 35, 10, 14, 4200000],
            ['GC-SU-15', 'Swiggy Instamart', 'IM-301', 62000000, 30, 8, 8, 0],
            ['GC-MO-10', 'Flipkart Minutes', 'FM-401', 41000000, 30, 8, 10, 0],
            ['GC-FW-15', 'Blinkit', 'BS-102', 39000000, 32, 8, 10, 0],
            ['GC-TN-10', 'Zepto', 'ZP-203', 31000000, 38, 15, 12, 0],
            ['GC-SC-20', 'Swiggy Instamart', 'IM-302', 28000000, 30, 10, 10, 0],
            ['GC-SU-15', 'Blinkit', 'BS-103', 45000000, 32, 8, 8, 0],
            ['GC-VC-30', 'Swiggy Instamart', 'IM-301', 38000000, 30, 8, 10, 0],
            ['GC-HY-50', 'Blinkit', 'BS-104', 36000000, 32, 10, 10, 0],
            ['GC-SU-15', 'Blinkit', 'BS-102', 420000000, 32, 8, 8, 0],
            ['GC-SU-15', 'Zepto', 'ZP-203', 280000000, 38, 14, 12, 0],
            ['GC-SU-15', 'Swiggy Instamart', 'IM-301', 260000000, 30, 8, 8, 0],
            ['GC-SU-15', 'Flipkart Minutes', 'FM-401', 160000000, 30, 8, 10, 0],
        ];
        foreach ($rows as [$code, $plat, $scode, $revenue, $commPct, $promoPct, $retPct, $writeoff]) {
            $units = max(1, (int) round($revenue / $prodMap[$code]['mrp']));
            $charges = [
                ['gross_sales', $revenue],
                ['commission', -(int) round($revenue * $commPct / 100)],
                ['promo_funding', -(int) round($revenue * $promoPct / 100)],
                ['returns', -(int) round($revenue * $retPct / 100)],
                ['cogs', -$units * $prodMap[$code]['cost']],
            ];
            if ($writeoff) {
                $charges[] = ['writeoff_expiry', -$writeoff];
            }
            foreach ($charges as [$ct, $amt]) {
                ChargeEntry::create([
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $wid,
                    'channel_id' => $chanIds[$plat],
                    'product_id' => $prodIds[$code],
                    'store_id' => $storeIds[$scode],
                    'charge_type' => $ct,
                    'amount_paise' => $amt,
                    'occurred_at' => '2025-12-10',
                    'source' => 'seed',
                    'external_ref' => $code . '-' . $plat . '-' . $ct,
                ]);
            }
        }

        $inv = [
            ['BS-101', 'GC-CL-20', 420, 142, 28, 14700000, 3.0],
            ['ZP-202', 'GC-VC-30', 280, 98, 38, 9800000, 2.9],
            ['BS-102', 'GC-HY-50', 190, 76, 120, 7600000, 2.5],
            ['IM-302', 'GC-SU-15', 150, 45, 200, 5250000, 3.3],
            ['BS-102', 'GC-VC-30', 320, 30, 180, 11200000, 10.7],
            ['IM-301', 'GC-SU-15', 400, 25, 210, 14000000, 16.0],
            ['FM-401', 'GC-MO-10', 220, 40, 150, 7700000, 5.5],
            ['BS-101', 'GC-MO-10', 0, 0, 999, 0, 0],
            ['ZP-202', 'GC-SU-15', 0, 0, 999, 0, 0],
            ['ZP-202', 'GC-FW-15', 0, 0, 999, 0, 0],
        ];
        foreach ($inv as [$scode, $code, $onhand, $age, $exp, $val, $vel]) {
            Inventory::create([
                'id' => (string) Str::uuid(),
                'workspace_id' => $wid,
                'store_id' => $storeIds[$scode],
                'product_id' => $prodIds[$code],
                'on_hand' => $onhand,
                'age_days' => $age,
                'expiry_in_days' => $exp,
                'value_paise' => $val,
                'velocity_per_day' => $vel,
            ]);
        }

        $payouts = [
            ['Blinkit', '1-17 Dec', 48000000, 48000000, 'Full payment received', '2025-12-19'],
            ['Zepto', '1-17 Dec', 24000000, 24000000, 'Full payment received', '2025-12-20'],
            ['Swiggy Instamart', '1-17 Dec', 16000000, 15200000, 'Short by Rs 8,000 - expiry charges for 22 pieces', '2025-12-21'],
            ['Flipkart Minutes', '1-17 Dec', 8000000, 8000000, 'Full payment received', '2025-12-21'],
        ];
        foreach ($payouts as [$plat, $period, $exp, $act, $reason, $due]) {
            Payout::create([
                'id' => (string) Str::uuid(),
                'workspace_id' => $wid,
                'channel_id' => $chanIds[$plat],
                'period_label' => $period,
                'expected_paise' => $exp,
                'actual_paise' => $act,
                'reason' => $reason,
                'due_date' => $due,
            ]);
        }

        $alerts = [
            ['problem', 'product', 'Vitamin C Serum is losing money on Zepto for 7 days', 'You sold Rs 9.6 Lakh but lost Rs 96,000. Reason: Platform takes 40% and you give 18% discount. What to do: Increase price to Rs 599 or reduce discount to 10%.', 'Fix price or discount', 'Priya'],
            ['problem', 'stock', 'Too much old stock in Blinkit Ghaziabad store', 'Rs 1.8 Lakh stock is more than 90 days old. 140 pieces will expire in 28 days. What to do: Stop ordering. Move 120 pieces to Delhi. Give discount to clear remaining.', 'Move stock to Delhi', 'Ops Team'],
            ['attention', 'store', '3 products out of stock in Zepto Noida for 5 days', 'Customers cannot buy Sunscreen, Face Wash and Moisturizer. You lost about Rs 48,000 sales this week. What to do: Send stock from Ghaziabad today.', 'Send stock today', 'Ops Team'],
            ['attention', 'product', 'Ad spending too high for Hyaluronic Serum on Zepto', 'You spend a lot on ads but profit is very low. What to do: Reduce ad spending by 30%.', 'Reduce ad spending', 'Marketing Team'],
            ['attention', 'stock', '340 pieces will expire in less than 45 days', 'Value at risk is Rs 85,000. Top product is Cleanser (140 pieces, 28 days left). What to do: Give discount this week to sell faster.', 'Give discount this week', 'Ops Team'],
            ['good', 'system', 'All 4 platforms are connected and working', 'Blinkit, Zepto, Instamart and Flipkart Minutes data is updated. No errors in last 7 days.', 'No action needed', 'System'],
        ];
        foreach ($alerts as [$sev, $cat, $title, $detail, $action, $owner]) {
            Alert::create([
                'id' => (string) Str::uuid(),
                'workspace_id' => $wid,
                'severity' => $sev,
                'category' => $cat,
                'title' => $title,
                'detail' => $detail,
                'action_text' => $action,
                'owner' => $owner,
                'state' => 'open',
            ]);
        }

        Subscription::create(['id' => (string) Str::uuid(), 'workspace_id' => $wid, 'plan' => 'pro', 'status' => 'active']);
        DigestSubscription::create([
            'id' => (string) Str::uuid(),
            'workspace_id' => $wid,
            'email_enabled' => 1,
            'email_to' => 'demo@truemargin.in',
            'send_day' => 'Monday 8 AM',
        ]);
    }
}
