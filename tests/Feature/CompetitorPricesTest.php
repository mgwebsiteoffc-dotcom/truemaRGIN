<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\Alert;
use App\Models\Channel;
use App\Models\ChargeEntry;
use App\Models\CompetitorPrice;
use App\Models\CompetitorProduct;
use App\Models\DigestLog;
use App\Models\PriceCheck;
use App\Models\PriceCreditAccount;
use App\Models\PriceCreditAdjustment;
use App\Models\Product;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Support\TrueMargin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Live answers below follow https://quickcommerceapi.com/docs. Nothing here goes online.
 */
class CompetitorPricesTest extends TestCase
{
    use RefreshDatabase;

    private const AREA = ['label' => 'Indirapuram', 'city' => 'Ghaziabad', 'pincode' => '201014', 'lat' => 28.646, 'lon' => 77.3695];

    private const NOIDA = ['label' => 'Sector 18', 'city' => 'Noida', 'pincode' => '201301', 'lat' => 28.5708, 'lon' => 77.3261];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'services.quickcommerce.key' => 'test-key']);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    // ---- live or sample -------------------------------------------------

    public function test_a_paid_brand_gets_live_prices_and_advice(): void
    {
        $brand = $this->brand();
        Http::fake(['*' => Http::response($this->found([
            ['id' => '1', 'name' => 'GlowPure Vitamin C Serum', 'brand' => 'GlowPure', 'quantity' => '30 ml', 'mrp' => 499, 'offer_price' => 459],
            ['id' => '2', 'name' => 'Rival Vitamin C Serum', 'brand' => 'Rival', 'quantity' => '30 ml', 'mrp' => 450, 'offer_price' => 379],
            ['id' => '3', 'name' => 'Vitamin C Face Wash', 'brand' => 'Rival', 'quantity' => '30 ml', 'mrp' => 200, 'offer_price' => 99],
            ['id' => '4', 'name' => 'Tiny Vitamin C Serum', 'brand' => 'Tiny', 'quantity' => '5 ml', 'mrp' => 60, 'offer_price' => 49],
        ]))]);

        $this->check($brand, $this->watch($brand))->assertJson(['ok' => true, 'items' => 4]);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.quickcommerceapi.com/v1/search?q=Vitamin%20C%20Serum&platform=BlinkIt&lat=28.646&lon=77.3695&pincode=201014'
            && $r->hasHeader('X-API-Key', 'test-key'));
        $page = $this->as($brand)->getJson('/api/competitors')->assertOk()->assertJson(['live' => true, 'cheaper_count' => 1, 'usage' => ['used' => 1, 'limit' => 2000, 'needed' => 30]]);
        $advice = $page->json('advice.0');
        // The face wash is not a serum, and 5 ml cannot be compared with 30 ml fairly.
        $this->assertSame('Rival Vitamin C Serum', $advice['rival']['name']);
        $this->assertSame([45900, 'live', 37900], [$advice['your_price_paise'], $advice['your_price_from'], $advice['rival_price_paise']]);
        $this->assertSame('Do not match', $advice['headline']);
        $this->assertSame(['own', 'rival', 'ignored', 'rival'], CompetitorProduct::orderBy('external_id')->pluck('role')->all());
    }

    public function test_brands_that_have_not_paid_never_use_live_credits(): void
    {
        $unpaid = $this->brand(['payment' => null]);
        $demoPayment = $this->brand(['payment' => 'pay_demo_abc']);
        $demoAccount = $this->brand(['email' => 'demo@truemargin.in']);

        foreach ([$unpaid, $demoPayment, $demoAccount] as $brand) {
            $this->check($brand, $this->watch($brand))->assertJson(['ok' => true]);
            $this->as($brand)->getJson('/api/competitors')->assertJson(['live' => false, 'live_available' => true, 'usage' => ['used' => 0]]);
        }
        Http::assertNothingSent();
    }

    public function test_superadmin_review_needs_no_purchase_but_cannot_run_paid_checks(): void
    {
        $brand = $this->brand(['payment' => null]);
        $watch = $this->watch($brand);
        $admin = User::create(['id' => (string) Str::uuid(), 'email' => 'review@x.in', 'password_hash' => 'x', 'name' => 'Review Admin', 'is_admin' => 1]);
        $brandToken = app(AuthController::class)->makeToken($brand->user_id);
        $adminToken = app(AuthController::class)->makeToken($admin->id);

        // The brand's own token still has the normal payment gate.
        $this->as($brand)->getJson('/api/competitors')
            ->assertOk()
            ->assertJson(['admin_review' => false, 'live' => false, 'live_available' => true]);
        $this->withHeader('X-Admin-Token', 'not-a-valid-admin-token')->getJson('/api/competitors')
            ->assertJson(['admin_review' => false, 'live' => false]);

        $headers = ['Authorization' => 'Bearer '.$brandToken, 'X-Admin-Token' => $adminToken];
        $this->withHeaders($headers)->getJson('/api/competitors')
            ->assertOk()
            ->assertJson(['admin_review' => true, 'live' => false, 'live_available' => true]);

        // Review may read existing data, but it cannot make a provider call or
        // change any brand record through the impersonated token.
        $this->withHeaders($headers)->postJson("/api/competitors/watches/{$watch['id']}/check", $watch['pairs'][0])
            ->assertForbidden();
        $this->withHeaders($headers)->postJson('/api/billing/checkout', ['plan' => 'scale'])
            ->assertForbidden();
        $this->withHeaders($headers)->postJson('/api/billing/verify', ['plan' => 'scale'])
            ->assertForbidden();
        $this->withHeaders($headers)->getJson('/api/competitors/categories', array_merge(self::AREA, [
            'pincode' => '201099', 'platform' => 'Blinkit',
        ]))->assertStatus(400);
        $this->withHeaders($headers)->postJson('/api/integration/resolve', ['url' => 'https://example.com/product'])
            ->assertForbidden();
        $this->assertSame('pro', Subscription::where('workspace_id', $brand->id)->value('plan'));
        $this->assertNull(Subscription::where('workspace_id', $brand->id)->value('razorpay_order_id'));
        Http::assertNothingSent();

        // The administrator's own platform endpoints and return-to-admin flow
        // are not read-only.
        $this->withToken($adminToken)->getJson('/api/admin/stats')->assertOk();
        $this->withHeaders(['Authorization' => 'Bearer '.$brandToken, 'X-Admin-Token' => $adminToken])
            ->postJson('/api/admin/leave')
            ->assertOk()
            ->assertJson(['is_admin' => true]);

        $this->withHeaders(['Authorization' => 'Bearer '.$brandToken, 'X-Admin-Token' => ''])->getJson('/api/competitors')
            ->assertJson(['admin_review' => false, 'live' => false]);
    }

    public function test_without_a_key_everyone_sees_sample_prices(): void
    {
        config(['services.quickcommerce.key' => null]);
        $brand = $this->brand();

        $this->check($brand, $this->watch($brand))->assertJson(['ok' => true]);

        $page = $this->as($brand)->getJson('/api/competitors')->assertJson(['live' => false, 'live_available' => false]);
        $this->assertNotEmpty($page->json('advice'));
        $this->assertStringNotContainsString('Competitor prices', TrueMargin::buildDigestText($brand->id));
        Http::assertNothingSent();
    }

    public function test_a_plan_given_by_the_admin_counts_as_paid(): void
    {
        $brand = $this->brand(['payment' => null]);
        $admin = User::create(['id' => (string) Str::uuid(), 'email' => 'boss@x.in', 'password_hash' => 'x', 'name' => 'Boss', 'is_admin' => 1]);

        $this->withToken(app(AuthController::class)->makeToken($admin->id))->postJson("/api/admin/brand/{$brand->id}/plan", ['plan' => 'scale'])->assertOk();

        $this->as($brand)->getJson('/api/competitors')->assertJson(['live' => true, 'usage' => ['limit' => 8000]]);
    }

    public function test_a_demo_payment_cannot_pretend_to_be_real(): void
    {
        $brand = $this->brand(['payment' => null]);

        $this->as($brand)->postJson('/api/billing/verify', ['plan' => 'scale', 'payment_id' => 'pay_RealLooking1'])->assertOk();

        $this->as($brand)->getJson('/api/competitors')->assertJson(['live' => false]);
    }

    public function test_superadmin_can_add_and_deduct_a_brands_price_credit_allowance(): void
    {
        $brand = $this->brand();
        $admin = User::create(['id' => (string) Str::uuid(), 'email' => 'credits@x.in', 'password_hash' => 'x', 'name' => 'Credits', 'is_admin' => 1]);
        $token = app(AuthController::class)->makeToken($admin->id);

        $this->withToken($token)->postJson("/api/admin/brand/{$brand->id}/credits", ['amount' => 100, 'reason' => 'Bank transfer'])->assertOk()->assertJson([
            'usage' => ['used' => 0, 'limit' => 2100, 'plan_limit' => 2000, 'custom_limit' => true],
        ]);
        $this->assertSame(2100, PriceCreditAccount::where('workspace_id', $brand->id)->value('credit_limit'));

        $this->withToken($token)->postJson("/api/admin/brand/{$brand->id}/credits", ['amount' => -50, 'reason' => 'Correction'])->assertOk()->assertJson([
            'usage' => ['limit' => 2050],
        ]);

        $adjustment = PriceCreditAdjustment::where('reason', 'Correction')->first();
        $this->assertSame(-50, $adjustment->amount);
        $this->assertSame(2100, $adjustment->previous_limit);
        $this->assertSame(2050, $adjustment->new_limit);
        $this->assertSame($admin->id, $adjustment->admin_user_id);
    }

    public function test_admin_credit_allowance_is_enforced_by_price_checks(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand);
        PriceCreditAccount::create(['workspace_id' => $brand->id, 'credit_limit' => 0]);

        $this->check($brand, $watch)->assertJson(['ok' => false, 'error' => 'All price checks in your plan are used for this month.']);
        Http::assertNothingSent();

        $admin = User::create(['id' => (string) Str::uuid(), 'email' => 'credits2@x.in', 'password_hash' => 'x', 'name' => 'Credits', 'is_admin' => 1]);
        $this->withToken(app(AuthController::class)->makeToken($admin->id))->postJson("/api/admin/brand/{$brand->id}/credits", ['amount' => 1, 'reason' => 'One check'])->assertOk();
        Http::fake(['*' => Http::response($this->found([$this->rival(429)]))]);
        $this->check($brand, $watch)->assertJson(['ok' => true]);
        $this->assertSame(1, (int) PriceCheck::where('workspace_id', $brand->id)->sum('credits_used'));
    }

    public function test_credit_adjustments_are_validated_and_admin_only(): void
    {
        $brand = $this->brand();
        PriceCheck::create([
            'workspace_id' => $brand->id, 'platform' => 'Blinkit', 'pincode' => '201014', 'source' => 'quickcommerceapi',
            'status' => 'ok', 'credits_used' => 5, 'checked_at' => now(),
        ]);
        PriceCreditAccount::create(['workspace_id' => $brand->id, 'credit_limit' => 10]);
        $admin = User::create(['id' => (string) Str::uuid(), 'email' => 'credits3@x.in', 'password_hash' => 'x', 'name' => 'Credits', 'is_admin' => 1]);
        $token = app(AuthController::class)->makeToken($admin->id);

        $this->withToken($token)->postJson("/api/admin/brand/{$brand->id}/credits", ['amount' => -6, 'reason' => 'Too much'])->assertStatus(400);
        $this->assertSame(10, PriceCreditAccount::where('workspace_id', $brand->id)->value('credit_limit'));
        $this->assertSame(0, PriceCreditAdjustment::count());

        $this->withToken($token)->postJson("/api/admin/brand/{$brand->id}/credits", ['amount' => 0, 'reason' => 'No change'])->assertStatus(400);
        $this->as($brand)->postJson("/api/admin/brand/{$brand->id}/credits", ['amount' => 10, 'reason' => 'Not admin'])->assertForbidden();
    }

    // ---- history and alerts ----------------------------------------------

    public function test_only_changes_are_saved_and_undercutting_raises_an_alert(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand);
        $other = $this->rival(499, ['id' => '9', 'name' => 'Other Vitamin C Serum']);
        Http::fakeSequence()
            ->push($this->found([$this->rival(429), $other]))
            ->push($this->found([$this->rival(429), $other]))
            ->push($this->found([$this->rival(379), $other]));

        $this->check($brand, $watch);
        $this->travel(1)->days();
        $this->check($brand, $watch);
        $this->assertSame(2, CompetitorPrice::count());
        $this->assertSame(0, Alert::count());

        $this->travel(1)->days();
        $this->check($brand, $watch)->assertJson(['cuts' => 1]);

        $this->assertSame(3, CompetitorPrice::count());
        $this->assertSame(2, CompetitorPrice::where('is_current', true)->count());
        $alert = Alert::sole();
        $this->assertSame(['problem', 'Rival Vitamin C Serum cut its price on Blinkit', 'Do not match'], [$alert->severity, $alert->title, $alert->action_text]);
        $this->assertSame('Rs 429 to Rs 379 (Indirapuram, Ghaziabad). For Vitamin C Serum 30ml: At Rs 379 you lose Rs 6 per piece. Do not go below Rs 385.', $alert->detail);
        $this->as($brand)->getJson('/api/competitors')->assertJson(['cuts_7_days' => 1]);
        $this->assertStringContainsString("Competitor prices:\n- Vitamin C Serum 30ml on Blinkit: Rival Vitamin C Serum sells at Rs 379, you sell at Rs 459. Do not match.", TrueMargin::buildDigestText($brand->id));
    }

    /** The brand sells at about Rs 459. */
    #[DataProvider('news')]
    public function test_alerts_are_only_about_things_to_act_on(array $before, array $after, ?string $title, string $detail = ''): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand);
        $page = fn (array $rivals) => $this->found(array_map(
            fn ($id, $r) => $this->rival($r[0], ['id' => $id, 'name' => $id.' Vitamin C Serum', 'quantity' => $r[2] ?? '30 ml', 'available' => $r[1] ?? true] + ($r[3] ?? [])),
            array_keys($rivals),
            $rivals,
        ));
        Http::fakeSequence()->push($page($before))->push($page($after));

        $this->check($brand, $watch);
        $this->travel(1)->days();
        $this->check($brand, $watch)->assertJson(['ok' => true]);

        $this->assertSame($title, Alert::first()?->title);
        $this->assertStringContainsString($detail, (string) Alert::first()?->detail);
        $this->assertSame(str_contains($detail, 'yours is out of stock'), Alert::first()?->action_text === 'Send stock there today');
        $this->assertLessThanOrEqual(1, Alert::count());
    }

    public static function news(): array
    {
        return [
            'still dearer than us after the cut' => [['A' => [599]], ['A' => [499]], null],
            'cheaper, but someone else is the cheapest' => [['A' => [450], 'B' => [399]], ['A' => [420], 'B' => [399]], null],
            'too small a cut' => [['A' => [399]], ['A' => [385]], null],
            'sold out, but it was dearer than us' => [['A' => [599]], ['A' => [599, false]], null],
            'sold out, but a cheaper one is still there' => [['A' => [429], 'B' => [399]], ['A' => [429, false], 'B' => [399]], null],
            'another pack size undercuts us' => [
                ['A' => [899, true, '60 ml']], ['A' => [759, true, '60 ml']],
                'A Vitamin C Serum cut its price on Blinkit', 'Rs 899 to Rs 759 for 60 ml, which is Rs 380 for 30 ml (Indirapuram, Ghaziabad). For Vitamin C Serum 30ml: At Rs 380 you lose Rs 5',
            ],
            'the cheapest sold out, we are the cheapest now' => [
                ['A' => [399], 'B' => [499]], ['A' => [399, false], 'B' => [499]],
                'A Vitamin C Serum is out of stock on Blinkit', 'It was cheaper than Vitamin C Serum 30ml. Customers in Indirapuram, Ghaziabad cannot buy it right now. You are now the cheapest at Rs 459.',
            ],
            'the cheapest sold out, the next is still cheaper' => [
                ['A' => [399], 'B' => [429]], ['A' => [399, false], 'B' => [429]],
                'A Vitamin C Serum is out of stock on Blinkit', 'The next cheapest costs Rs 429, yours Rs 459.',
            ],
            'the next rival is only a little cheaper' => [
                ['A' => [399], 'B' => [455]], ['A' => [399, false], 'B' => [455]],
                'A Vitamin C Serum is out of stock on Blinkit', 'The next cheapest costs Rs 455, about the same as yours.',
            ],
            'nobody else is left' => [['A' => [399]], ['A' => [399, false]], 'A Vitamin C Serum is out of stock on Blinkit', 'No other similar product is in stock there.'],
            'they sold out, but so did we' => [
                ['A' => [399], 'Our' => [459, true, '30 ml', ['brand' => 'GlowPure']]], ['A' => [399, false], 'Our' => [459, false, '30 ml', ['brand' => 'GlowPure']]],
                'A Vitamin C Serum is out of stock on Blinkit', 'But yours is out of stock there too.',
            ],
            'the size is only in the name' => [
                ['60ml' => [899, true, '']], ['60ml' => [759, true, '']],
                '60ml Vitamin C Serum cut its price on Blinkit', 'Rs 899 to Rs 759 for 60 ml, which is Rs 380 for 30 ml',
            ],
        ];
    }

    public function test_a_watch_without_an_own_product_raises_no_alerts(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand, ['product_id' => null]);
        Http::fakeSequence()->push($this->found([$this->rival(429)]))->push($this->found([$this->rival(299)]));

        $this->check($brand, $watch);
        $this->travel(1)->days();
        $this->check($brand, $watch)->assertJson(['cuts' => 1]);

        $this->assertSame(0, Alert::count());
    }

    public function test_a_category_alert_needs_several_cuts_at_once(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand, ['kind' => 'category', 'title' => 'Face Serum', 'category_id' => '14:923']);
        $page = fn (int ...$prices) => $this->found(array_map(fn ($i, $p) => $this->rival($p, ['id' => "r$i", 'name' => "Serum $i"]), array_keys($prices), $prices));
        Http::fakeSequence()->push($page(400, 500, 600, 700))->push($page(300, 400, 600, 700))->push($page(200, 300, 450, 700));

        foreach ([0, 0, 1] as $alerts) {
            $this->check($brand, $watch)->assertJson(['ok' => true]);
            $this->assertSame($alerts, Alert::count());
            $this->travel(1)->days();
        }

        $this->assertSame('3 rivals cut prices on Blinkit in Face Serum', Alert::sole()->title);
        $this->assertSame('Serum 0: Rs 300 to Rs 200. Serum 1: Rs 400 to Rs 300. Serum 2: Rs 600 to Rs 450 (Indirapuram, Ghaziabad).', Alert::sole()->detail);
    }

    public function test_news_about_the_same_rival_replaces_the_old_alert(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand, ['places' => [self::AREA, self::NOIDA]]);
        Http::fakeSequence()
            ->push($this->found([$this->rival(450)]))->push($this->found([$this->rival(450)]))
            ->push($this->found([$this->rival(420)]))->push($this->found([$this->rival(420)]))
            ->push($this->found([$this->rival(379)]))->push($this->found([$this->rival(379)]));

        foreach ([1, 2, 3] as $day) {
            $this->check($brand, $watch);
            $this->as($brand)->postJson("/api/competitors/watches/{$watch['id']}/check", $watch['pairs'][1])->assertJson(['ok' => true]);
            $this->travel(23)->hours();     // a daily check can start a little early
        }

        $this->assertSame(['done', 'open'], Alert::orderBy('created_at')->pluck('state')->all());   // one a day, not one per area
        $this->assertStringStartsWith('Rs 420 to Rs 379', Alert::where('state', 'open')->sole()->detail);
    }

    public function test_an_empty_page_keeps_the_last_prices_and_is_not_paid_for_again_and_again(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand);
        Http::fakeSequence()->push($this->found([$this->rival(429)]))->push($this->found([]))->whenEmpty(Http::response($this->found([$this->rival(429)])));

        $this->check($brand, $watch);
        $this->travel(1)->days();
        $this->check($brand, $watch)->assertJson(['ok' => false, 'error' => 'Blinkit shows no products for this in Indirapuram.', 'stop' => false]);

        $this->assertSame(1, CompetitorPrice::where('is_current', true)->count());
        $this->assertSame(2, (int) PriceCheck::sum('credits_used'));
        $this->travel(4)->hours();
        $this->artisan('competitors:check')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_the_weekly_summary_never_cuts_a_letter_in_half(): void
    {
        $brand = $this->brand();
        Http::fakeSequence()
            ->push($this->found([$this->rival(379, ['name' => 'Vitamin C Serum '.str_repeat('क', 230)])]))
            ->push($this->found([$this->rival(379, ['name' => 'Vitamin C Serum x'.str_repeat('क', 230)])]));

        // One extra letter in the second name, so a cut by bytes would split a letter in one of the two.
        foreach ([1, 2] as $day) {
            $this->check($brand, $this->watch($brand))->assertJson(['ok' => true]);
            $sent = $this->as($brand)->postJson('/api/digest/send', ['channel' => 'email'])->assertOk();

            $this->assertStringContainsString('कक', $sent->json('preview'));
            $this->assertTrue(mb_check_encoding(DigestLog::latest('id')->pluck('message_preview')->implode(''), 'UTF-8'));
            CompetitorProduct::query()->update(['role' => 'ignored']);
        }
    }

    public function test_the_brand_can_correct_what_counts_as_a_rival(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand);
        Http::fake(['*' => Http::response($this->found([$this->rival(379)]))]);
        $this->check($brand, $watch);

        $id = CompetitorProduct::sole()->id;
        $this->as($brand)->postJson("/api/competitors/products/$id/role", ['role' => 'ignored'])->assertOk();
        $this->as($brand)->postJson("/api/competitors/products/$id/role", ['role' => 'ignored'])->assertOk();
        $this->travel(1)->days();
        $this->check($brand, $watch);

        $this->assertSame('ignored', CompetitorProduct::sole()->role);
        $this->as($brand)->getJson('/api/competitors')->assertJson(['cheaper_count' => 0, 'advice' => [['headline' => 'Nothing to compare']]]);
    }

    // ---- limits and failures ---------------------------------------------

    public function test_checks_stop_at_the_plan_limit_and_removing_a_watch_does_not_reset_it(): void
    {
        $brand = $this->brand(['plan' => 'starter']);
        $watch = $this->watch($brand);
        Http::fake(['*' => Http::response($this->found([$this->rival(429)]))]);
        $this->check($brand, $watch)->assertJson(['ok' => true]);
        PriceCheck::query()->update(['credits_used' => 500]);

        $this->as($brand)->postJson("/api/competitors/watches/{$watch['id']}/remove")->assertOk();
        $this->assertSame([0, 0], [CompetitorProduct::count(), CompetitorPrice::count()]);
        $again = $this->watch($brand);
        $this->check($brand, $again)->assertJson(['ok' => false, 'error' => 'All price checks in your plan are used for this month.']);
        $this->artisan('competitors:check')->expectsOutputToContain('monthly checks are used up')->assertSuccessful();
        Http::assertSentCount(1);

        $this->travelTo(now()->addMonth()->startOfMonth()->addHour());
        $this->check($brand, $again)->assertJson(['ok' => true]);
    }

    public function test_provider_errors_are_shown_in_simple_words_and_cost_nothing(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand);
        $cases = [
            [402, 'Live price checks are paused. Please contact TrueMargin support.', true],
            [401, 'Live price checks are paused. Please contact TrueMargin support.', true],
            [429, 'Too many price checks right now. Please try again in a few minutes.', true],
            [404, 'Blinkit has nothing for this in Indirapuram. It may not deliver there.', false],
            [502, 'Blinkit did not answer. The check will run again later.', false],
        ];
        $answers = Http::fakeSequence();
        foreach ($cases as [$status]) {
            $answers->push(['detail' => 'secret provider text'], $status);
        }
        foreach ($cases as [, $message, $stop]) {
            $this->check($brand, $watch)->assertOk()->assertJson(['ok' => false, 'error' => $message, 'stop' => $stop]);
        }

        $this->assertSame(0, (int) PriceCheck::sum('credits_used'));
        $this->as($brand)->getJson('/api/competitors')->assertJson(['watches' => [['problem' => 'Blinkit did not answer. The check will run again later.']]]);
    }

    public function test_a_slow_provider_does_not_break_the_page(): void
    {
        $brand = $this->brand();
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->check($brand, $this->watch($brand))->assertOk()->assertJson(['ok' => false, 'error' => 'Blinkit prices did not load in time. The check will run again later.']);
    }

    public function test_pressing_check_now_twice_pays_once(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand);
        Http::fake(['*' => Http::response($this->found([$this->rival(429)]))]);

        $this->check($brand, $watch)->assertJson(['fresh' => false]);
        $this->check($brand, $watch)->assertJson(['ok' => true, 'fresh' => true, 'items' => 1]);

        Http::assertSentCount(1);
    }

    // ---- scheduled run ----------------------------------------------------

    public function test_the_scheduled_run_checks_only_what_is_due(): void
    {
        $brand = $this->brand();
        $this->watch($brand, ['platforms' => ['Blinkit', 'Zepto'], 'places' => [self::AREA, self::NOIDA]]);
        $onHold = $this->brand(['email' => 'hold@x.in']);
        $this->watch($onHold);
        Workspace::where('id', $onHold->id)->update(['plan_status' => 'suspended']);
        Http::fake(['*' => Http::response($this->found([$this->rival(429)]))]);

        $this->artisan('competitors:check')->expectsOutputToContain('4 check(s) done')->assertSuccessful();
        $this->artisan('competitors:check')->expectsOutputToContain('0 check(s) done')->assertSuccessful();
        $this->travel(24)->hours();
        $this->artisan('competitors:check')->expectsOutputToContain('4 check(s) done')->assertSuccessful();

        Http::assertSentCount(8);
        $this->assertSame(0, PriceCheck::where('workspace_id', $onHold->id)->count());
    }

    public function test_the_scheduled_run_stops_at_once_when_credits_are_finished(): void
    {
        $brand = $this->brand();
        $this->watch($brand, ['platforms' => ['Blinkit', 'Zepto', 'Swiggy Instamart']]);
        Http::fake(['*' => Http::response(['detail' => 'No credits'], 402)]);

        $this->artisan('competitors:check')->assertFailed();

        Http::assertSentCount(1);
    }

    public function test_one_app_that_is_down_does_not_stop_the_others(): void
    {
        $brand = $this->brand();
        $places = array_map(fn ($i) => ['pincode' => '20101'.$i] + self::AREA, range(1, 5));
        $this->watch($brand, ['platforms' => ['Blinkit', 'Zepto'], 'places' => $places]);
        Http::fake(fn (Request $r) => str_contains($r->url(), 'platform=BlinkIt') ? Http::response([], 502) : Http::response($this->found([$this->rival(429)])));

        $this->artisan('competitors:check')->expectsOutputToContain('5 check(s) done')->assertSuccessful();

        Http::assertSentCount(8);   // Blinkit is left alone after 3 failures
    }

    // ---- categories --------------------------------------------------------

    public function test_a_category_shows_where_the_brand_stands(): void
    {
        $brand = $this->brand();
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => ['platform' => 'BlinkIt', 'category_id' => '14:923', 'complete' => true, 'products' => [
            $this->rival(299, ['id' => '1']), $this->rival(399, ['id' => '2']), $this->rival(499, ['id' => '3']), $this->rival(599, ['id' => '4']),
            $this->rival(99, ['id' => '5', 'quantity' => '5 ml']),
        ]]])]);
        $watch = $this->watch($brand, ['kind' => 'category', 'title' => 'Face Serum', 'category_id' => '14:923']);

        $this->check($brand, $watch)->assertJson(['ok' => true, 'items' => 5]);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/category?category_id=14%3A923&max=50&platform=BlinkIt'));
        $this->as($brand)->getJson('/api/competitors')->assertJson([
            'usage' => ['used' => 1, 'needed' => 150],
            'watches' => [['position' => ['rank' => 3, 'of' => 5, 'your_price_paise' => 45908, 'middle_paise' => 44900]]],
        ]);
    }

    public function test_the_category_list_is_flattened_and_bought_once_a_week(): void
    {
        $brand = $this->brand();
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => ['categories' => [
            ['id' => '14', 'name' => 'Dairy, Bread & Eggs', 'listable' => false, 'subcategories' => [
                ['id' => '14:923', 'name' => 'Paneer & Tofu', 'listable' => true, 'subcategories' => []],
            ]],
            ['id' => '20', 'name' => 'Beauty', 'listable' => true, 'subcategories' => []],
        ]]])]);
        $ask = fn () => $this->as($brand)->getJson('/api/competitors/categories?'.http_build_query(self::AREA + ['platform' => 'Blinkit']));

        $ask()->assertExactJson(['data' => [['id' => '14:923', 'name' => 'Dairy, Bread & Eggs > Paneer & Tofu'], ['id' => '20', 'name' => 'Beauty']]]);
        $ask()->assertOk();

        Http::assertSentCount(1);
        $this->as($brand)->getJson('/api/competitors')->assertJson(['usage' => ['used' => 1]]);
    }

    // ---- access and input ---------------------------------------------------

    public function test_a_brand_cannot_touch_the_watches_of_another_brand(): void
    {
        $owner = $this->brand();
        $watch = $this->watch($owner);
        Http::fake(['*' => Http::response($this->found([$this->rival(429)]))]);
        $this->check($owner, $watch);
        $stranger = $this->brand(['email' => 'other@x.in']);
        $product = CompetitorProduct::sole();

        $this->as($stranger)->getJson("/api/competitors/watches/{$watch['id']}")->assertNotFound();
        $this->check($stranger, $watch)->assertNotFound();
        $this->as($stranger)->postJson("/api/competitors/watches/{$watch['id']}/remove")->assertNotFound();
        $this->as($stranger)->postJson("/api/competitors/products/{$product->id}/role", ['role' => 'own'])->assertNotFound();
        $this->as($stranger)->getJson('/api/competitors')->assertJson(['watches' => [], 'advice' => []]);
        $this->add($stranger, ['product_id' => Product::where('workspace_id', $owner->id)->value('id')])->assertStatus(400);
        $this->assertSame('rival', $product->refresh()->role);
    }

    public function test_a_new_signup_starts_with_an_empty_starter_trial_and_requires_direct_login(): void
    {
        $customer = $this->brand();
        $demo = $this->brand(['email' => 'demo@truemargin.in']);
        foreach ([$customer, $demo] as $brand) {
            Product::where('workspace_id', $brand->id)->update(['name' => $brand->is($demo) ? 'Demo Serum' : 'Private Serum']);
            foreach (['competitor', 'stock'] as $category) {
                Alert::create(['id' => (string) Str::uuid(), 'workspace_id' => $brand->id, 'severity' => 'problem', 'category' => $category, 'title' => $category, 'detail' => 'Do not go below Rs 385.', 'action_text' => 'x', 'owner' => 'x', 'state' => 'open']);
            }
        }

        $response = $this->postJson('/api/auth/signup', ['email' => 'new@x.in', 'password' => 'secret123', 'name' => 'New', 'brand' => 'New'])
            ->assertCreated()
            ->assertJson(['requires_login' => true, 'workspace' => ['plan' => 'starter', 'status' => 'trial']]);
        $this->assertArrayNotHasKey('token', $response->json());

        $user = User::where('email', 'new@x.in')->sole();
        $wid = Workspace::where('user_id', $user->id)->sole()->id;
        $workspace = Workspace::find($wid);
        $this->assertSame('starter', $workspace->plan);
        $this->assertSame('trial', $workspace->plan_status);
        $this->assertSame(0, Product::where('workspace_id', $wid)->count());
        $this->assertSame(0, Alert::where('workspace_id', $wid)->count());
        $this->assertSame(0, Channel::where('workspace_id', $wid)->count());
        $this->assertSame('trial', Subscription::where('workspace_id', $wid)->sole()->status);
        $this->getJson('/api/auth/me')->assertJson(['logged_in' => false]);

        $this->postJson('/api/auth/login', ['email' => 'new@x.in', 'password' => 'secret123'])
            ->assertOk()
            ->assertJson(['plan' => 'starter', 'plan_status' => 'trial', 'suspended' => false])
            ->assertJsonStructure(['token']);
    }

    public function test_a_new_signup_starts_empty_when_there_is_no_demo_brand(): void
    {
        $this->brand();

        $this->postJson('/api/auth/signup', ['email' => 'new@x.in', 'password' => 'secret123', 'name' => 'New', 'brand' => 'New'])->assertCreated();

        $wid = Workspace::where('user_id', User::where('email', 'new@x.in')->value('id'))->value('id');
        $this->assertSame(0, Product::where('workspace_id', $wid)->count());
        $this->assertSame(0, ChargeEntry::where('workspace_id', $wid)->count());
        $this->assertSame(0, Channel::where('workspace_id', $wid)->count());
    }

    public function test_it_needs_a_login(): void
    {
        $this->getJson('/api/competitors')->assertUnauthorized();
        $this->postJson('/api/competitors/watches')->assertUnauthorized();
    }

    public function test_a_suspended_brand_cannot_start_checks(): void
    {
        $brand = $this->brand();
        $watch = $this->watch($brand);
        Workspace::where('id', $brand->id)->update(['plan_status' => 'suspended']);

        $this->check($brand, $watch)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_wrong_input_gets_a_simple_message(): void
    {
        $brand = $this->brand(['plan' => 'starter']);
        $cases = [
            [['title' => ''], 'Write what to search for, for example Vitamin C Serum'],
            [['platforms' => []], 'Choose at least one app'],
            [['platforms' => ['Swiggy Instamart']], 'This app is not included in your plan. Upgrade to Pro to see all 4 platforms.'],
            [['places' => []], 'Choose at least one area'],
            [['places' => [['pincode' => '12'] + self::AREA]], 'Write a 6 digit pincode'],
            [['places' => [['lat' => 128.6] + self::AREA]], 'Copy the map location from Google Maps, like 28.6460, 77.3695'],
            [['pack' => 'big'], 'Write the pack size like 30 ml, 100 g or 6 pcs'],
            [['kind' => 'category'], 'Choose a category'],
        ];
        foreach ($cases as [$change, $message]) {
            // No JSON header: the dashboard does not send one either.
            $this->add($brand, $change)->assertStatus(400)->assertExactJson(['error' => $message]);
        }
    }

    // ---- helpers -------------------------------------------------------------

    /** A brand selling one serum on Blinkit: MRP Rs 499, cost Rs 175, 32% charge, 10% returns, 8% discount. */
    private function brand(array $with = []): Workspace
    {
        $with += ['email' => Str::random(8).'@x.in', 'plan' => 'pro', 'payment' => 'pay_Real123'];
        $id = fn () => (string) Str::uuid();
        $user = User::create(['id' => $id(), 'email' => $with['email'], 'password_hash' => 'x', 'name' => 'Owner']);
        $brand = Workspace::create(['id' => $id(), 'user_id' => $user->id, 'brand_name' => 'GlowPure Naturals', 'plan' => $with['plan'], 'plan_status' => 'active']);
        Subscription::create(['id' => $id(), 'workspace_id' => $brand->id, 'plan' => $with['plan'], 'status' => 'active', 'razorpay_payment_id' => $with['payment']]);
        $channel = Channel::create(['id' => $id(), 'workspace_id' => $brand->id, 'name' => 'Blinkit']);
        $store = Store::create(['id' => $id(), 'workspace_id' => $brand->id, 'channel_id' => $channel->id, 'store_code' => 'B1', 'name' => 'Blinkit - Delhi', 'city' => 'Delhi']);
        $product = Product::create(['id' => $id(), 'workspace_id' => $brand->id, 'code' => 'VC', 'name' => 'Vitamin C Serum 30ml', 'mrp_paise' => 49900, 'cost_paise' => 17500]);
        foreach (['gross_sales' => 4990000, 'commission' => -1596800, 'returns' => -499000, 'promo_funding' => -399200, 'cogs' => -1750000] as $type => $amount) {
            ChargeEntry::create(['id' => $id(), 'workspace_id' => $brand->id, 'channel_id' => $channel->id, 'product_id' => $product->id, 'store_id' => $store->id, 'charge_type' => $type, 'amount_paise' => $amount, 'occurred_at' => '2026-12-10', 'source' => 'test']);
        }

        return $brand;
    }

    private function as(Workspace $brand): static
    {
        return $this->withToken(app(AuthController::class)->makeToken($brand->user_id));
    }

    private function add(Workspace $brand, array $change = [])
    {
        return $this->as($brand)->post('/api/competitors/watches', $change + [
            'kind' => 'product',
            'title' => 'Vitamin C Serum',
            'product_id' => Product::where('workspace_id', $brand->id)->value('id'),
            'platforms' => ['Blinkit'],
            'places' => [self::AREA],
            'pack' => '30 ml',
            'every_hours' => 24,
        ]);
    }

    private function watch(Workspace $brand, array $change = []): array
    {
        return $this->add($brand, $change)->assertOk()->json();
    }

    private function check(Workspace $brand, array $watch)
    {
        return $this->as($brand)->postJson("/api/competitors/watches/{$watch['id']}/check", $watch['pairs'][0]);
    }

    private function rival(int $price, array $change = []): array
    {
        return $change + ['id' => '2', 'name' => 'Rival Vitamin C Serum', 'brand' => 'Rival', 'quantity' => '30 ml', 'mrp' => 650, 'offer_price' => $price];
    }

    /** A search answer as the provider documents it. */
    private function found(array $products): array
    {
        return ['status' => 'success', 'request_id' => 'a1b2c3d4', 'credits_remaining' => 49, 'data' => [
            'query' => 'x', 'platform' => 'BlinkIt', 'lat' => 28.646, 'lon' => 77.3695, 'page' => 1, 'next_page' => 2, 'total_results' => count($products),
            'products' => array_map(fn ($p) => $p + [
                'available' => true, 'images' => ['https://cdn.grofers.com/x.png'], 'deeplink' => 'https://blinkit.com/prn/x/prid/'.$p['id'], 'rating' => 4.06,
                'rating_count' => 1891, 'inventory' => 6, 'max_order_quantity' => null, 'platform' => ['name' => 'BlinkIt', 'sla' => '8 mins', 'open' => true, 'icon' => ''],
            ], $products),
        ]];
    }
}
