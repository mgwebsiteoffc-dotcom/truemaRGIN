<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\ApiCreditAccount;
use App\Models\ApiPlan;
use App\Models\PriceCheck;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const AREA = ['label' => 'Indirapuram', 'city' => 'Ghaziabad', 'pincode' => '201014', 'lat' => 28.646, 'lon' => 77.3695];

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

    public function test_api_purchase_enables_live_checks_and_consumes_only_api_ledger(): void
    {
        $brand = $this->brand();
        $this->buyStarterPack($brand);
        $watch = $this->watch($brand);
        Http::fake(['*' => Http::response($this->found())]);

        $this->as($brand)->postJson("/api/competitors/watches/{$watch['id']}/check", $watch['pairs'][0])
            ->assertOk()->assertJson(['ok' => true]);

        $this->assertSame(2499, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame(1, (int) PriceCheck::where('workspace_id', $brand->id)->sum('credits_used'));
        $this->assertNull(Subscription::where('workspace_id', $brand->id)->value('razorpay_payment_id'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.quickcommerceapi.com/v1/search') && $r->hasHeader('X-API-Key', 'test-provider-key'));
    }

    public function test_free_provider_failure_refunds_api_reserve(): void
    {
        $brand = $this->brand();
        $this->buyStarterPack($brand);
        $watch = $this->watch($brand);
        Http::fake(['*' => Http::response(['detail' => 'temporary'], 502)]);

        $this->as($brand)->postJson("/api/competitors/watches/{$watch['id']}/check", $watch['pairs'][0])
            ->assertOk()->assertJson(['ok' => false]);

        $this->assertSame(2500, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame(0, (int) PriceCheck::where('workspace_id', $brand->id)->sum('credits_used'));
    }

    public function test_empty_api_balance_prevents_provider_request(): void
    {
        $brand = $this->brand();
        $this->buyStarterPack($brand);
        ApiCreditAccount::where('workspace_id', $brand->id)->update(['balance' => 0]);
        $watch = $this->watch($brand);

        $this->as($brand)->postJson("/api/competitors/watches/{$watch['id']}/check", $watch['pairs'][0])
            ->assertOk()->assertJson(['ok' => false, 'error' => 'Your API credit balance is too low for this request.']);
        Http::assertNothingSent();
    }

    public function test_submitted_url_is_resolved_only_by_authorized_provider(): void
    {
        $brand = $this->brand();
        $this->buyStarterPack($brand);
        $url = 'https://blinkit.com/prn/example/prid/123?share=1';
        Http::fake(['https://api.quickcommerceapi.com/v1/item/resolve*' => Http::response(['data' => ['platform' => 'BlinkIt', 'item_id' => '123']])]);

        $this->as($brand)->postJson('/api/integration/resolve', ['url' => $url])
            ->assertOk()->assertJsonPath('resolution.data.item_id', '123');
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://api.quickcommerceapi.com/v1/item/resolve?')
            && str_contains($r->url(), rawurlencode($url)) && $r->hasHeader('X-API-Key', 'test-provider-key'));
        $this->assertSame(2500, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
    }

    public function test_unpaid_brand_cannot_use_live_resolver(): void
    {
        $brand = $this->brand();
        $this->as($brand)->postJson('/api/integration/resolve', ['url' => 'https://blinkit.com/prn/example/prid/123'])
            ->assertForbidden();
        Http::assertNothingSent();
    }

    private function buyStarterPack(Workspace $brand): void
    {
        $plan = ApiPlan::where('kind', 'credit_pack')->firstOrFail();
        $checkout = $this->as($brand)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])->assertOk()->json();
        $this->as($brand)->postJson('/api/api-billing/verify', [
            'purchase_id' => $checkout['purchase_id'], 'razorpay_order_id' => $checkout['order_id'], 'demo_confirmation' => true,
        ])->assertOk();
    }

    private function watch(Workspace $brand): array
    {
        return $this->as($brand)->postJson('/api/competitors/watches', [
            'kind' => 'product', 'title' => 'Vitamin C Serum', 'platforms' => ['Blinkit'],
            'places' => [self::AREA], 'every_hours' => 24,
        ])->assertOk()->json();
    }

    private function found(): array
    {
        return ['status' => 'success', 'data' => ['products' => [[
            'id' => 'rival-1', 'name' => 'Rival Vitamin C Serum', 'brand' => 'Rival', 'quantity' => '30 ml',
            'mrp' => 499, 'offer_price' => 429, 'available' => true, 'deeplink' => 'https://blinkit.com/prn/rival/prid/rival-1',
        ]]]];
    }

    private function brand(): Workspace
    {
        $id = fn () => (string) Str::uuid();
        $user = User::create(['id' => $id(), 'email' => Str::random(8).'@x.in', 'password_hash' => 'x', 'name' => 'Owner']);
        $brand = Workspace::create(['id' => $id(), 'user_id' => $user->id, 'brand_name' => 'API Integration Brand', 'plan' => 'pro', 'plan_status' => 'active']);
        Subscription::create(['id' => $id(), 'workspace_id' => $brand->id, 'plan' => 'pro', 'status' => 'active', 'razorpay_payment_id' => null]);

        return $brand;
    }

    private function as(Workspace $brand): static
    {
        return $this->withToken(app(AuthController::class)->makeToken($brand->user_id));
    }
}
