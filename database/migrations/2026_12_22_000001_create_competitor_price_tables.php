<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a brand keeps an eye on: the rivals of one product, or one category page.
        Schema::create('competitor_watches', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('workspace_id', 36)->index();
            $table->string('product_id', 36)->nullable();   // own product to compare with
            $table->string('kind', 10);                     // product | category
            $table->string('title');                        // search words, or the category name
            $table->string('category_id', 100)->nullable();
            $table->text('platforms');                      // JSON list of platform names
            $table->text('places');                         // JSON list of label, city, pincode, lat, lon
            $table->decimal('pack_qty', 10, 2)->nullable(); // own pack size
            $table->string('pack_unit', 5)->nullable();     // ml | g | pc
            $table->integer('every_hours')->default(24);
            $table->timestamps();
        });

        // Products the platforms showed for a watch.
        Schema::create('competitor_products', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('workspace_id', 36)->index();
            $table->string('watch_id', 36);
            $table->string('source', 20);                   // sample | quickcommerceapi
            $table->string('platform', 40);
            $table->string('external_id', 100);
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('pack_label')->nullable();
            $table->decimal('pack_qty', 10, 2)->nullable();
            $table->string('pack_unit', 5)->nullable();
            $table->text('url')->nullable();
            $table->string('role', 10)->default('rival');   // rival | own | ignored
            $table->timestamps();
            $table->unique(['watch_id', 'platform', 'external_id']);
        });

        // One row per price a product held at one pincode. The row is extended on every
        // check until the price or stock changes, so the history stays small.
        // Dates are nullable on purpose: older MySQL and MariaDB versions silently add
        // ON UPDATE CURRENT_TIMESTAMP to the first timestamp column that is not.
        Schema::create('competitor_prices', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_id', 36);
            $table->string('competitor_product_id', 36);
            $table->string('pincode', 6);
            $table->integer('price_paise');
            $table->integer('mrp_paise')->nullable();
            $table->boolean('in_stock')->default(true);
            $table->integer('previous_price_paise')->nullable();
            $table->boolean('is_current')->default(true);   // seen in the latest check
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->index(['competitor_product_id', 'pincode']);
            $table->index(['workspace_id', 'is_current']);
            $table->index(['workspace_id', 'first_seen_at']);
        });

        // Every call to the price source: what it cost and whether it worked.
        Schema::create('price_checks', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_id', 36);
            $table->string('watch_id', 36)->nullable();     // empty when only loading a category list
            $table->string('platform', 40);
            $table->string('pincode', 6);
            $table->string('source', 20);
            $table->string('status', 10);                   // ok | failed
            $table->integer('items_found')->default(0);
            $table->integer('credits_used')->default(0);
            $table->string('error')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->index(['workspace_id', 'checked_at']);
            $table->index(['watch_id', 'platform', 'pincode']);
        });
    }

    public function down(): void
    {
        foreach (['competitor_watches', 'competitor_products', 'competitor_prices', 'price_checks'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
