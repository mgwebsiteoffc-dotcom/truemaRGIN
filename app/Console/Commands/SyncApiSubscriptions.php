<?php

namespace App\Console\Commands;

use App\Models\ApiSubscription;
use App\Support\ApiSubscriptionManager;
use App\Support\RazorpayApi;
use Illuminate\Console\Command;
use Throwable;

class SyncApiSubscriptions extends Command
{
    protected $signature = 'api-subscriptions:sync';

    protected $description = 'Reconcile due API subscriptions and expire completed periods';

    public function handle(ApiSubscriptionManager $manager, RazorpayApi $razorpay): int
    {
        $due = ApiSubscription::whereIn('status', ['active', 'pending'])
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', now())
            ->get();
        $synced = 0;

        foreach ($due as $subscription) {
            if ($subscription->cancel_at_period_end || in_array($subscription->provider_status, ['cancelled', 'completed', 'expired', 'halted'], true)) {
                $subscription->update(['status' => 'expired']);
                $synced++;

                continue;
            }
            if (! $subscription->razorpay_subscription_id || ! config('services.razorpay.key_id') || ! config('services.razorpay.key_secret')) {
                $subscription->update(['status' => 'expired']);
                $synced++;

                continue;
            }

            try {
                $remote = $razorpay->subscription($subscription->razorpay_subscription_id);
                $status = (string) ($remote['status'] ?? 'active');
                $event = match ($status) {
                    'active' => 'subscription.charged',
                    'authenticated' => 'subscription.authenticated',
                    'cancelled' => 'subscription.cancelled',
                    'completed' => 'subscription.completed',
                    'halted' => 'subscription.halted',
                    default => 'subscription.updated',
                };
                $manager->sync($subscription, $remote, $event, null, now());
                $synced++;
            } catch (Throwable $e) {
                // A temporary provider outage must not expire a paid period.
                report($e);
                $this->warn('Could not sync '.$subscription->id);
            }
        }

        $this->info("API subscription sync finished. {$synced} subscription(s) reconciled.");

        return self::SUCCESS;
    }
}
