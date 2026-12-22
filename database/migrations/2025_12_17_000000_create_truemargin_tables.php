<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_id');
            $table->string('brand_name');
            $table->string('plan')->default('pro');
            $table->string('plan_status')->default('active');
            $table->timestamps();
        });

        Schema::create('channels', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('name');
            $table->string('status')->default('connected');
            $table->string('last_sync')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('code');
            $table->string('name');
            $table->integer('mrp_paise')->default(0);
            $table->integer('cost_paise')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'code']);
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('channel_id')->nullable();
            $table->string('store_code');
            $table->string('name');
            $table->string('city');
            $table->timestamps();
            $table->unique(['workspace_id', 'store_code']);
        });

        Schema::create('charge_entries', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('channel_id')->nullable();
            $table->string('product_id')->nullable();
            $table->string('store_id')->nullable();
            $table->string('charge_type');
            $table->integer('amount_paise');
            $table->string('occurred_at')->nullable();
            $table->string('source')->default('seed');
            $table->string('external_ref')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('store_id');
            $table->string('product_id');
            $table->integer('on_hand')->default(0);
            $table->integer('age_days')->default(0);
            $table->integer('expiry_in_days')->default(999);
            $table->integer('value_paise')->default(0);
            $table->float('velocity_per_day')->default(0);
            $table->timestamps();
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('channel_id');
            $table->string('period_label')->nullable();
            $table->integer('expected_paise')->default(0);
            $table->integer('actual_paise')->default(0);
            $table->string('reason')->nullable();
            $table->string('due_date')->nullable();
            $table->timestamps();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('severity');
            $table->string('category');
            $table->string('title');
            $table->text('detail');
            $table->string('action_text')->nullable();
            $table->string('owner')->nullable();
            $table->string('state')->default('open');
            $table->timestamps();
        });

        Schema::create('import_jobs', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('file_name')->nullable();
            $table->string('status')->default('uploaded');
            $table->integer('rows_total')->default(0);
            $table->integer('rows_valid')->default(0);
            $table->integer('rows_rejected')->default(0);
            $table->text('errors_json')->nullable();
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id')->unique();
            $table->string('plan')->default('pro');
            $table->string('status')->default('active');
            $table->string('razorpay_order_id')->nullable();
            $table->string('razorpay_payment_id')->nullable();
            $table->string('current_period_end')->nullable();
            $table->timestamps();
        });

        Schema::create('digest_subscriptions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id')->unique();
            $table->integer('email_enabled')->default(1);
            $table->string('email_to')->default('');
            $table->integer('slack_enabled')->default(0);
            $table->string('slack_webhook')->default('');
            $table->integer('whatsapp_enabled')->default(0);
            $table->string('whatsapp_to')->default('');
            $table->string('send_day')->default('Monday 8 AM');
            $table->timestamps();
        });

        Schema::create('digest_logs', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('workspace_id');
            $table->string('channel');
            $table->string('destination')->nullable();
            $table->string('status');
            $table->text('message_preview')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['workspaces','channels','products','stores','charge_entries','inventory','payouts','alerts','import_jobs','subscriptions','digest_subscriptions','digest_logs'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
