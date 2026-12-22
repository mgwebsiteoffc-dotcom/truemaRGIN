<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No row means that the brand uses its normal plan limit. A row is an
        // admin-managed monthly allowance for price checks.
        Schema::create('price_credit_accounts', function (Blueprint $table) {
            $table->string('workspace_id', 36)->primary();
            $table->unsignedInteger('credit_limit');
            $table->string('updated_by', 36)->nullable();
            $table->timestamps();
        });

        // Keep an audit trail for every manual credit change.
        Schema::create('price_credit_adjustments', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('workspace_id', 36)->index();
            $table->string('admin_user_id', 36)->nullable();
            $table->integer('amount');
            $table->unsignedInteger('previous_limit');
            $table->unsignedInteger('new_limit');
            $table->string('reason');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_credit_adjustments');
        Schema::dropIfExists('price_credit_accounts');
    }
};
