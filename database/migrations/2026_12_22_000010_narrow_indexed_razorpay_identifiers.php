<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sites may already have run the original API migration before these
        // provider identifiers were narrowed for MySQL 5.6's 767-byte index
        // limit. Leave other drivers and existing schemas untouched.
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $columns = [
            'api_purchases' => ['razorpay_order_id', 'razorpay_subscription_id'],
            'api_subscriptions' => ['razorpay_order_id', 'razorpay_subscription_id', 'razorpay_plan_id'],
            'api_plans' => ['razorpay_plan_id'],
        ];

        foreach ($columns as $tableName => $columnNames) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($columnNames, $tableName): void {
                foreach ($columnNames as $column) {
                    if (Schema::hasColumn($tableName, $column)) {
                        $table->string($column, 100)->nullable()->change();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Do not widen indexed provider IDs on databases with the old limit.
    }
};
