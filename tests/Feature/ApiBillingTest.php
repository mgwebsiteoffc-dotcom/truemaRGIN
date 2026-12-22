<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\ApiCreditAccount;
use App\Models\ApiCreditTransaction;
use App\Models\ApiPlan;
use App\Models\ApiPurchase;
use App\Models\ApiSetting;
use App\Models\ApiSubscription;
use App\Models\ContactMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ApiPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'services.quickcommerce.key' => 'test-provider-key',
            'services.razorpay.key_id' => null,
            'services.razorpay.key_secret' => null,
        ]);
        Http::preventStrayRequests();
    }

    public function test_public_site_and_contact_are_separate_from_the_dashboard(): void
    {
        $this->get('/')->assertOk()->assertSee('Know the price.')->assertDontSee('Quick Commerce Dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('Quick Commerce Dashboard');
        $this->get('/site')->assertOk()->assertSee('From price changes to a clearer next step');
        $this->get('/site/pricing')->assertOk()->assertSee('One-time API credit packs');
        $this->get('/site/admin')->assertOk()->assertSee('Super-admin sign in');
        $this->get('/site/not-a-page')->assertNotFound();

        $plans = $this->getJson('/api/site/plans')->assertOk()->json();
        $this->assertSame(2500, $plans['credit_packs'][0]['credits']);
        $this->assertArrayNotHasKey('provider_price_paise', $plans['credit_packs'][0]);
        $this->assertArrayNotHasKey('markup_paise_per_credit', $plans['credit_packs'][0]);
        $this->assertTrue($plans['monthly_plans'][0]['is_estimate']);

        $this->postJson('/api/site/contact', [
            'name' => 'Asha', 'email' => 'ASHA@EXAMPLE.IN', 'message' => 'Please help with an API plan.',
        ])->assertCreated()->assertJson(['ok' => true]);
        $message = ContactMessage::sole();
        $this->assertSame('asha@example.in', $message->email);
        $this->assertSame('new', $message->status);
    }

    public function test_fixed_and_percentage_markup_preserve_provider_volume_prices_and_gst_mode(): void
    {
        $pricing = app(ApiPricing::class);
        $pack = ApiPlan::where('kind', 'credit_pack')->firstOrFail();
        $pack->provider_price_paise = 50000;
        $pack->markup_type = 'fixed';
        $pack->markup_paise_per_credit = 10;

        $fixed = $pricing->calculate($pack);
        $this->assertSame(50000, $fixed['provider_price_paise']);
        $this->assertSame(25000, $fixed['markup_paise']);
        $this->assertSame(75000, $fixed['price_paise']);
        $this->assertSame(0, $fixed['gst_paise']);
        $this->assertSame(11441, $fixed['gst_included_paise']);

        $pack->provider_price_paise = 180000;
        $pack->markup_type = 'percent';
        $pack->markup_percent = 12.5;
        $this->assertSame(202500, $pricing->calculate($pack)['price_paise']);

        ApiSetting::where('id', 1)->update(['prices_include_gst' => false]);
        $pack->markup_type = 'fixed';
        $pack->markup_paise_per_credit = 10;
        $pack->provider_price_paise = 50000;
        $exclusive = $pricing->calculate($pack);
        $this->assertSame(13500, $exclusive['gst_paise']);
        $this->assertSame(88500, $exclusive['price_paise']);
        $this->assertSame(0, $exclusive['gst_included_paise']);
    }

    public function test_demo_pack_checkout_is_idempotent_and_does_not_touch_dashboard_subscription(): void
    {
        $brand = $this->brand();
        $plan = ApiPlan::where('kind', 'credit_pack')->firstOrFail();
        $dashboardPayment = Subscription::where('workspace_id', $brand->id)->value('razorpay_payment_id');

        $checkout = $this->as($brand)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])->assertOk()->json();
        $this->assertTrue($checkout['demo_mode']);
        $purchase = ApiPurchase::findOrFail($checkout['purchase_id']);
        $this->assertSame('pending', $purchase->status);
        $this->assertSame(30, $purchase->validity_days);

        $this->as($brand)->postJson('/api/api-billing/verify', [
            'purchase_id' => $purchase->id, 'razorpay_order_id' => $checkout['order_id'],
        ])->assertStatus(400);
        $this->assertSame(0, ApiCreditTransaction::count());

        $payload = ['purchase_id' => $purchase->id, 'razorpay_order_id' => $checkout['order_id'], 'demo_confirmation' => true];
        $this->as($brand)->postJson('/api/api-billing/verify', $payload)->assertOk();
        $this->assertSame(2500, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame(1, ApiCreditTransaction::count());
        $this->assertSame($dashboardPayment, Subscription::where('workspace_id', $brand->id)->value('razorpay_payment_id'));
        $this->assertSame(0, ApiSubscription::count());

        $this->as($brand)->postJson('/api/api-billing/verify', $payload)->assertOk();
        $this->assertSame(2500, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame(1, ApiCreditTransaction::count());
    }

    public function test_monthly_estimate_requires_review_and_creates_a_separate_subscription(): void
    {
        $brand = $this->brand();
        $plan = ApiPlan::where('kind', 'monthly')->firstOrFail();
        $this->as($brand)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])->assertStatus(409);

        $plan->update(['is_estimate' => false]);
        $checkout = $this->as($brand)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])->assertOk()->json();
        $this->as($brand)->postJson('/api/api-billing/verify', [
            'purchase_id' => $checkout['purchase_id'], 'razorpay_order_id' => $checkout['order_id'], 'demo_confirmation' => true,
        ])->assertOk();

        $subscription = ApiSubscription::sole();
        $this->assertSame('active', $subscription->status);
        $this->assertSame($plan->id, $subscription->api_plan_id);
        $this->assertSame(2500, $subscription->credits_per_month);
        $this->assertSame(2500, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertNull(Subscription::where('workspace_id', $brand->id)->value('razorpay_payment_id'));
        $this->as($brand)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])->assertStatus(409);
    }

    public function test_superadmin_impersonation_is_read_only_for_api_billing(): void
    {
        $brand = $this->brand();
        $admin = $this->admin();
        $brandToken = app(AuthController::class)->makeToken($brand->user_id);
        $adminToken = app(AuthController::class)->makeToken($admin->id);
        $plan = ApiPlan::where('kind', 'credit_pack')->firstOrFail();

        $reviewHeaders = ['Authorization' => 'Bearer '.$brandToken, 'X-Admin-Token' => $adminToken];
        $this->withHeaders($reviewHeaders)->getJson('/api/api-billing')
            ->assertOk()
            ->assertJson(['admin_review' => true, 'brand_name' => $brand->brand_name]);

        // A forged role header cannot grant review or hide the brand payment gate.
        $this->as($brand)->withHeader('X-Admin-Token', 'invalid')->getJson('/api/api-billing')
            ->assertJson(['admin_review' => false]);

        $this->withHeaders($reviewHeaders)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])
            ->assertStatus(403)
            ->assertJson(['error' => 'Admin review cannot create API purchases. Use the brand account for checkout.']);
        $this->withHeaders($reviewHeaders)->postJson('/api/api-billing/verify', [])
            ->assertStatus(403);
        $this->assertSame(0, ApiPurchase::count());
    }

    public function test_admin_manages_provider_and_plans_without_exposing_the_key(): void
    {
        $brand = $this->brand();
        $this->as($brand)->getJson('/api/admin/api')->assertForbidden();
        $admin = $this->admin();
        $token = app(AuthController::class)->makeToken($admin->id);

        $this->withToken($token)->putJson('/api/admin/api/settings', [
            'api_key' => 'secret-provider-key', 'provider_cost_paise_per_credit' => 20,
            'markup_paise_per_credit' => 10, 'gst_percent' => 18, 'prices_include_gst' => true, 'enabled' => true,
        ])->assertOk()->assertJson(['settings' => ['api_key_configured' => true]]);
        $this->assertNotSame('secret-provider-key', ApiSetting::find(1)->api_key);
        $this->assertTrue(Crypt::decryptString(ApiSetting::find(1)->api_key) === 'secret-provider-key');
        $this->assertSame('secret-provider-key', app(ApiPricing::class)->apiKey(false));

        $created = $this->withToken($token)->postJson('/api/admin/api/plans', [
            'kind' => 'credit_pack', 'name' => 'Custom percent pack', 'credits' => 1000,
            'provider_price_paise' => 20000, 'validity_days' => 30, 'markup_type' => 'percent',
            'markup_percent' => 10, 'is_estimate' => false, 'active' => true,
        ])->assertCreated()->json('plan');
        $this->assertSame(22000, $created['price_paise']);
        $public = $this->getJson('/api/site/plans')->json();
        $custom = collect($public['credit_packs'])->firstWhere('id', $created['id']);
        $this->assertArrayNotHasKey('provider_price_paise', $custom);
        $this->assertArrayNotHasKey('markup_percent', $custom);
    }

    public function test_real_checkout_verifies_signature_and_grants_credits_once(): void
    {
        config(['services.razorpay.key_id' => 'rzp_test_123', 'services.razorpay.key_secret' => 'test-secret']);
        Http::fake(['https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_real_123'], 200)]);
        $brand = $this->brand();
        $plan = ApiPlan::where('kind', 'credit_pack')->firstOrFail();
        $checkout = $this->as($brand)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])->assertOk()->json();
        $this->assertFalse($checkout['demo_mode']);
        $payment = 'pay_real_123';
        $signature = hash_hmac('sha256', 'order_real_123|'.$payment, 'test-secret');

        $this->as($brand)->postJson('/api/api-billing/verify', [
            'purchase_id' => $checkout['purchase_id'], 'razorpay_order_id' => 'order_real_123',
            'razorpay_payment_id' => $payment, 'razorpay_signature' => $signature,
        ])->assertOk();
        $this->assertSame('paid', ApiPurchase::find($checkout['purchase_id'])->status);
        $this->assertSame(2500, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
    }

    private function brand(): Workspace
    {
        $id = fn () => (string) Str::uuid();
        $user = User::create(['id' => $id(), 'email' => Str::random(8).'@x.in', 'password_hash' => 'x', 'name' => 'Owner']);
        $brand = Workspace::create(['id' => $id(), 'user_id' => $user->id, 'brand_name' => 'API Test Brand', 'plan' => 'pro', 'plan_status' => 'active']);
        Subscription::create(['id' => $id(), 'workspace_id' => $brand->id, 'plan' => 'pro', 'status' => 'active', 'razorpay_payment_id' => null]);

        return $brand;
    }

    private function admin(): User
    {
        return User::create(['id' => (string) Str::uuid(), 'email' => 'api-admin@x.in', 'password_hash' => 'x', 'name' => 'API Admin', 'is_admin' => 1]);
    }

    private function as(Workspace $brand): static
    {
        return $this->withToken(app(AuthController::class)->makeToken($brand->user_id));
    }
}
