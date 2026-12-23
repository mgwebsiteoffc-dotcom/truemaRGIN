<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULT_PLANS = [
        ['id' => '10000000-0000-4000-8000-000000000001', 'kind' => 'credit_pack', 'name' => 'API Starter Pack', 'credits' => 2500, 'provider_price_paise' => 50000, 'validity_days' => 30, 'sort_order' => 1, 'active' => true, 'is_estimate' => false],
        ['id' => '10000000-0000-4000-8000-000000000002', 'kind' => 'credit_pack', 'name' => 'API Growth Pack', 'credits' => 10000, 'provider_price_paise' => 180000, 'validity_days' => 30, 'sort_order' => 2, 'active' => true, 'is_estimate' => false],
        ['id' => '10000000-0000-4000-8000-000000000003', 'kind' => 'credit_pack', 'name' => 'API Plus Pack', 'credits' => 25000, 'provider_price_paise' => 450000, 'validity_days' => 30, 'sort_order' => 3, 'active' => true, 'is_estimate' => false],
        ['id' => '10000000-0000-4000-8000-000000000004', 'kind' => 'credit_pack', 'name' => 'API Pro Pack', 'credits' => 50000, 'provider_price_paise' => 750000, 'validity_days' => 45, 'sort_order' => 4, 'active' => true, 'is_estimate' => false],
        ['id' => '10000000-0000-4000-8000-000000000005', 'kind' => 'credit_pack', 'name' => 'API Scale Pack', 'credits' => 100000, 'provider_price_paise' => 1350000, 'validity_days' => 60, 'sort_order' => 5, 'active' => true, 'is_estimate' => false],
        ['id' => '20000000-0000-4000-8000-000000000001', 'kind' => 'monthly', 'name' => 'API Starter Monthly', 'credits' => 2500, 'provider_price_paise' => 50000, 'validity_days' => 30, 'sort_order' => 1, 'active' => true, 'is_estimate' => true],
        ['id' => '20000000-0000-4000-8000-000000000002', 'kind' => 'monthly', 'name' => 'API Growth Monthly', 'credits' => 10000, 'provider_price_paise' => 180000, 'validity_days' => 30, 'sort_order' => 2, 'active' => true, 'is_estimate' => true],
        ['id' => '20000000-0000-4000-8000-000000000003', 'kind' => 'monthly', 'name' => 'API Pro Monthly', 'credits' => 50000, 'provider_price_paise' => 750000, 'validity_days' => 30, 'sort_order' => 3, 'active' => true, 'is_estimate' => true],
        ['id' => '20000000-0000-4000-8000-000000000004', 'kind' => 'monthly', 'name' => 'API Scale Monthly', 'credits' => 100000, 'provider_price_paise' => 1350000, 'validity_days' => 30, 'sort_order' => 4, 'active' => true, 'is_estimate' => true],
    ];

    public function up(): void
    {
        Schema::create('api_settings', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->text('api_key')->nullable(); // encrypted; never returned to a browser
            $table->unsignedInteger('provider_cost_paise_per_credit')->default(20);
            $table->unsignedInteger('markup_paise_per_credit')->default(10); // default for new fixed-markup plans
            $table->decimal('gst_percent', 5, 2)->default(18);
            $table->boolean('prices_include_gst')->default(true);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('api_plans', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('kind', 20); // credit_pack | monthly
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('credits');
            $table->unsignedInteger('provider_price_paise')->nullable();
            $table->unsignedInteger('validity_days')->default(30);
            $table->string('markup_type', 10)->default('fixed'); // fixed | percent
            $table->unsignedInteger('markup_paise_per_credit')->nullable();
            $table->decimal('markup_percent', 5, 2)->nullable();
            $table->boolean('is_estimate')->default(false); // monthly seed costs need admin review
            $table->boolean('active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->string('razorpay_plan_id', 100)->nullable()->index();
            $table->unsignedInteger('razorpay_plan_price_paise')->nullable();
            $table->timestamps();
            $table->index(['kind', 'active']);
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('name');
            $table->string('email');
            $table->text('message');
            $table->string('status', 20)->default('new');
            $table->timestamps();
        });

        // API purchases are deliberately separate from the dashboard's
        // subscriptions table and from the internal price-check allowance.
        Schema::create('api_purchases', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('workspace_id', 36)->index();
            $table->string('api_plan_id', 36)->nullable()->index();
            $table->string('plan_kind', 20);
            $table->string('plan_name');
            $table->unsignedInteger('credits');
            $table->unsignedInteger('validity_days')->default(30);
            $table->unsignedInteger('provider_price_paise')->nullable();
            $table->string('markup_type', 10);
            $table->unsignedInteger('markup_paise_per_credit')->nullable();
            $table->decimal('markup_percent', 5, 2)->nullable();
            $table->unsignedInteger('markup_paise')->default(0);
            $table->unsignedInteger('base_price_paise');
            $table->decimal('gst_percent', 5, 2);
            $table->boolean('prices_include_gst')->default(true);
            $table->unsignedInteger('gst_paise')->default(0); // additional GST, never added in inclusive mode
            $table->unsignedInteger('gst_included_paise')->default(0); // informational tax portion in inclusive mode
            $table->unsignedInteger('price_paise');
            $table->string('status', 20)->default('pending');
            $table->string('fulfillment_status', 20)->default('pending');
            $table->string('razorpay_order_id', 100)->nullable()->index();
            $table->string('razorpay_subscription_id', 100)->nullable()->index();
            $table->string('razorpay_payment_id')->nullable();
            $table->string('provider_reference')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // Customer-facing API credits are a third, separate balance. They are
        // not the brand's price-check allowance or the provider's wallet.
        Schema::create('api_credit_accounts', function (Blueprint $table) {
            $table->string('workspace_id', 36)->primary();
            $table->unsignedInteger('balance')->default(0);
            $table->timestamps();
        });

        Schema::create('api_credit_transactions', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('workspace_id', 36)->index();
            $table->string('api_purchase_id', 36)->nullable()->index();
            $table->string('kind', 20); // purchase | usage | adjustment
            $table->integer('credits_delta');
            $table->unsignedInteger('balance_after');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        // A monthly API plan has its own period and status. It is not a row in
        // the existing TrueMargin dashboard subscriptions table.
        Schema::create('api_subscriptions', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('workspace_id', 36)->index();
            $table->string('api_plan_id', 36)->nullable()->index();
            $table->string('api_purchase_id', 36)->nullable()->index();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('credits_per_month');
            $table->unsignedInteger('price_paise');
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->string('razorpay_order_id', 100)->nullable()->index();
            $table->string('razorpay_subscription_id', 100)->nullable()->index();
            $table->string('razorpay_plan_id', 100)->nullable();
            $table->string('provider_status')->nullable();
            $table->unsignedInteger('total_count')->default(120);
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('credits_through')->nullable();
            $table->timestamp('last_provider_event_at')->nullable();
            $table->string('last_payment_id')->nullable();
            $table->timestamps();
        });

        // Webhook IDs make activation and renewal credits idempotent, including
        // retries and events delivered more than once by the payment provider.
        Schema::create('api_webhook_events', function (Blueprint $table) {
            $table->string('event_id', 128)->primary();
            $table->string('api_subscription_id', 36)->nullable()->index();
            $table->string('event_type')->nullable();
            $table->timestamp('provider_event_at')->nullable();
            $table->timestamps();
        });

        DB::table('api_settings')->insertOrIgnore([
            'id' => 1,
            'provider_cost_paise_per_credit' => 20,
            'markup_paise_per_credit' => 10,
            'gst_percent' => 18,
            'prices_include_gst' => true,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach (self::DEFAULT_PLANS as $plan) {
            DB::table('api_plans')->insertOrIgnore($plan + [
                'description' => null,
                'markup_type' => 'fixed',
                'markup_paise_per_credit' => 10,
                'markup_percent' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_webhook_events');
        Schema::dropIfExists('api_subscriptions');
        Schema::dropIfExists('api_credit_transactions');
        Schema::dropIfExists('api_credit_accounts');
        Schema::dropIfExists('api_purchases');
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('api_plans');
        Schema::dropIfExists('api_settings');
    }
};
