<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\ApiCreditAccount;
use App\Models\ApiCreditTransaction;
use App\Models\ApiPlan;
use App\Models\ApiPurchase;
use App\Models\ApiSubscription;
use App\Models\ApiWebhookEvent;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ApiCreditLedger;
use App\Support\ApiPricing;
use App\Support\Competitors\PriceSources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiRecurringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'services.quickcommerce.key' => 'test-provider-key',
            'services.razorpay.key_id' => 'rzp_test_123',
            'services.razorpay.key_secret' => 'test-secret',
            'services.razorpay.webhook_secret' => 'webhook-secret',
        ]);
        Http::preventStrayRequests();
    }

    public function test_monthly_subscription_activates_and_renewal_webhook_grants_each_period_once(): void
    {
        $brand = $this->brand();
        $plan = ApiPlan::where('kind', 'monthly')->firstOrFail();
        $plan->update(['is_estimate' => false]);
        $start = now();
        Http::fake([
            'https://api.razorpay.com/v1/plans' => Http::response(['id' => 'plan_monthly_123']),
            'https://api.razorpay.com/v1/subscriptions' => Http::response([
                'id' => 'sub_monthly_123', 'plan_id' => 'plan_monthly_123', 'status' => 'created', 'total_count' => 120,
            ]),
        ]);

        $checkout = $this->as($brand)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])->assertOk()->json();
        $this->assertTrue($checkout['recurring']);
        $this->assertSame('sub_monthly_123', $checkout['subscription_id']);
        $this->assertSame('pending', ApiSubscription::sole()->status);
        $this->assertSame('plan_monthly_123', $plan->fresh()->razorpay_plan_id);

        Http::fake(['https://api.razorpay.com/v1/subscriptions/sub_monthly_123' => Http::response([
            'id' => 'sub_monthly_123', 'plan_id' => 'plan_monthly_123', 'status' => 'active',
            'current_start' => $start->timestamp, 'current_end' => $start->copy()->addDays(30)->timestamp,
        ])]);
        $payment = 'pay_initial_123';
        $signature = hash_hmac('sha256', $payment.'|sub_monthly_123', 'test-secret');
        $this->as($brand)->postJson('/api/api-billing/verify', [
            'purchase_id' => $checkout['purchase_id'], 'razorpay_subscription_id' => 'sub_monthly_123',
            'razorpay_payment_id' => $payment, 'razorpay_signature' => $signature,
        ])->assertOk();

        $subscription = ApiSubscription::sole();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('paid', ApiPurchase::find($checkout['purchase_id'])->status);
        $this->assertSame(2500, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertNull(Subscription::where('workspace_id', $brand->id)->value('razorpay_payment_id'));
        $account = $this->as($brand)->getJson('/api/api-billing')->assertOk()->json();
        $this->assertSame($plan->name, $account['subscriptions'][0]['plan_name']);

        $renewalStart = $start->copy()->addDays(30);
        $renewalEnd = $start->copy()->addDays(60);
        $payload = [
            'id' => 'evt_renewal_1', 'event' => 'subscription.charged', 'created_at' => $renewalStart->timestamp,
            'payload' => [
                'subscription' => ['entity' => [
                    'id' => 'sub_monthly_123', 'plan_id' => 'plan_monthly_123', 'status' => 'active',
                    'current_start' => $renewalStart->timestamp, 'current_end' => $renewalEnd->timestamp,
                ]],
                'payment' => ['entity' => ['id' => 'pay_renewal_123']],
            ],
        ];
        $this->webhook($payload)->assertOk()->assertJson(['duplicate' => false]);
        $this->assertSame(5000, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame(1, ApiWebhookEvent::count());

        $this->webhook($payload)->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame(5000, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame(1, ApiWebhookEvent::count());

        // A delayed activation for the first period must not rewind the
        // renewal period or grant its credits a second time.
        $older = $payload;
        $older['id'] = 'evt_older_activation_1';
        $older['event'] = 'subscription.activated';
        $older['created_at'] = $start->timestamp;
        $older['payload']['subscription']['entity']['current_start'] = $start->timestamp;
        $older['payload']['subscription']['entity']['current_end'] = $start->copy()->addDays(30)->timestamp;
        $this->webhook($older)->assertOk();
        $subscription->refresh();
        $this->assertSame($renewalStart->timestamp, $subscription->current_period_start->timestamp);
        $this->assertSame($renewalEnd->timestamp, $subscription->current_period_end->timestamp);
        $this->assertSame(5000, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));

        $invalid = $payload;
        $invalid['id'] = 'evt_invalid_1';
        $this->webhook($invalid, 'wrong-signature')->assertUnauthorized();
        $this->assertSame(5000, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
    }

    public function test_authenticated_mandate_waits_for_activation_webhook(): void
    {
        $brand = $this->brand();
        $plan = ApiPlan::where('kind', 'monthly')->firstOrFail();
        $plan->update(['is_estimate' => false]);
        Http::fake([
            'https://api.razorpay.com/v1/plans' => Http::response(['id' => 'plan_monthly_123']),
            'https://api.razorpay.com/v1/subscriptions' => Http::response(['id' => 'sub_monthly_123', 'status' => 'created']),
        ]);
        $checkout = $this->as($brand)->postJson('/api/api-billing/checkout', ['plan_id' => $plan->id])->assertOk()->json();
        $start = now();
        Http::fake(['https://api.razorpay.com/v1/subscriptions/sub_monthly_123' => Http::response([
            'id' => 'sub_monthly_123', 'status' => 'authenticated',
            'current_start' => $start->timestamp, 'current_end' => $start->copy()->addDays(30)->timestamp,
        ])]);
        $payment = 'pay_auth_123';
        $signature = hash_hmac('sha256', $payment.'|sub_monthly_123', 'test-secret');
        $this->as($brand)->postJson('/api/api-billing/verify', [
            'purchase_id' => $checkout['purchase_id'], 'razorpay_subscription_id' => 'sub_monthly_123',
            'razorpay_payment_id' => $payment, 'razorpay_signature' => $signature,
        ])->assertStatus(202)->assertJson(['pending_activation' => true]);
        $this->assertSame(0, (int) ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame('pending', ApiPurchase::find($checkout['purchase_id'])->status);

        $payload = [
            'id' => 'evt_activated_1', 'event' => 'subscription.activated', 'created_at' => $start->copy()->addMinute()->timestamp,
            'payload' => ['subscription' => ['entity' => [
                'id' => 'sub_monthly_123', 'status' => 'active',
                'current_start' => $start->timestamp, 'current_end' => $start->copy()->addDays(30)->timestamp,
            ]]],
        ];
        $this->webhook($payload)->assertOk();
        $this->assertSame(2500, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame('paid', ApiPurchase::find($checkout['purchase_id'])->status);
    }

    public function test_admin_cancellation_preserves_the_paid_period_and_due_sync_expires_it(): void
    {
        $brand = $this->brand();
        [, $subscription] = $this->monthlyRecord($brand);
        Http::fake([
            'https://api.razorpay.com/v1/subscriptions/sub_recurring_123/cancel' => Http::response([
                'id' => 'sub_recurring_123', 'status' => 'cancelled',
            ]),
        ]);

        $admin = $this->admin();
        $this->withToken(app(AuthController::class)->makeToken($admin->id))
            ->putJson('/api/admin/api/subscriptions/'.$subscription->id, ['status' => 'cancelled'])
            ->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('cancelled', $subscription->provider_status);
        $this->assertTrue($subscription->cancel_at_period_end);
        $this->assertTrue(PriceSources::hasApiAccess($brand->id));

        $subscription->update(['current_period_end' => now()->subSecond()]);
        $this->artisan('api-subscriptions:sync')->assertSuccessful();
        $this->assertSame('expired', $subscription->fresh()->status);
        $this->assertFalse(PriceSources::hasApiAccess($brand->id));
        Http::assertSentCount(1);
    }

    public function test_due_period_reconciliation_grants_only_the_new_period(): void
    {
        $brand = $this->brand();
        $oldEnd = now()->subDay();
        $newStart = now()->subMinute();
        $newEnd = now()->addDays(30);
        [$purchase, $subscription] = $this->monthlyRecord($brand, [
            'current_period_start' => now()->subDays(60),
            'current_period_end' => $oldEnd,
            'credits_through' => $oldEnd,
        ]);
        app(ApiCreditLedger::class)->add($brand->id, 2500, $purchase->id, 'Initial period');
        Http::fake([
            'https://api.razorpay.com/v1/subscriptions/sub_recurring_123' => Http::response([
                'id' => 'sub_recurring_123', 'status' => 'active',
                'current_start' => $newStart->timestamp, 'current_end' => $newEnd->timestamp,
            ]),
        ]);

        $this->artisan('api-subscriptions:sync')->assertSuccessful();
        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame($newEnd->timestamp, $subscription->current_period_end->timestamp);
        $this->assertSame(5000, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame(2, ApiCreditTransaction::count());

        // The next hourly run has no due period and must not grant again.
        $this->artisan('api-subscriptions:sync')->assertSuccessful();
        $this->assertSame(5000, ApiCreditAccount::where('workspace_id', $brand->id)->value('balance'));
        $this->assertSame(2, ApiCreditTransaction::count());
        Http::assertSentCount(1);
    }

    private function monthlyRecord(Workspace $brand, array $overrides = []): array
    {
        $plan = ApiPlan::where('kind', 'monthly')->firstOrFail();
        $purchase = ApiPurchase::create([
            'id' => (string) Str::uuid(),
            'workspace_id' => $brand->id,
            ...app(ApiPricing::class)->purchaseSnapshot($plan),
            'status' => 'paid',
            'fulfillment_status' => 'fulfilled',
            'razorpay_subscription_id' => 'sub_recurring_123',
        ]);
        $subscription = ApiSubscription::create(array_merge([
            'id' => (string) Str::uuid(),
            'workspace_id' => $brand->id,
            'api_plan_id' => $plan->id,
            'api_purchase_id' => $purchase->id,
            'status' => 'active',
            'credits_per_month' => $purchase->credits,
            'price_paise' => $purchase->price_paise,
            'current_period_start' => now()->subDays(30),
            'current_period_end' => now()->addDays(30),
            'razorpay_subscription_id' => 'sub_recurring_123',
            'razorpay_plan_id' => 'plan_recurring_123',
            'provider_status' => 'active',
            'credits_through' => now()->addDays(30),
        ], $overrides));

        return [$purchase, $subscription];
    }

    private function admin(): User
    {
        return User::create([
            'id' => (string) Str::uuid(), 'email' => 'recurring-admin@x.in',
            'password_hash' => 'x', 'name' => 'Recurring Admin', 'is_admin' => 1,
        ]);
    }

    private function webhook(array $payload, ?string $signature = null)
    {
        $raw = json_encode($payload);
        $signature ??= hash_hmac('sha256', $raw, 'webhook-secret');

        return $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
        ], $raw);
    }

    private function brand(): Workspace
    {
        $id = fn () => (string) Str::uuid();
        $user = User::create(['id' => $id(), 'email' => Str::random(8).'@x.in', 'password_hash' => 'x', 'name' => 'Owner']);
        $brand = Workspace::create(['id' => $id(), 'user_id' => $user->id, 'brand_name' => 'Recurring API Brand', 'plan' => 'pro', 'plan_status' => 'active']);
        Subscription::create(['id' => $id(), 'workspace_id' => $brand->id, 'plan' => 'pro', 'status' => 'active', 'razorpay_payment_id' => null]);

        return $brand;
    }

    private function as(Workspace $brand): static
    {
        return $this->withToken(app(AuthController::class)->makeToken($brand->user_id));
    }
}
