<?php

namespace App\Support\Competitors;

use App\Models\ApiPurchase;
use App\Models\ApiSubscription;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Throwable;

/**
 * Decides whether a brand sees live or sample prices.
 *
 * Dashboard payments and API purchases are intentionally separate. The existing
 * isPaid() method remains the dashboard gate; API access is checked independently.
 */
class PriceSources
{
    /**
     * @param  PriceSource|null  $live  null when no API key is set
     */
    public function __construct(private PriceSource $sample, private ?PriceSource $live) {}

    public function for(string $wid): PriceSource
    {
        return $this->isLive($wid) ? $this->live : $this->sample;
    }

    public function isLive(string $wid): bool
    {
        // A validated admin review may read the live source without a brand
        // purchase. TokenAuth blocks every write during that review.
        return $this->hasLive() && ($this->isAdminReview() || self::isPaid($wid) || self::hasApiAccess($wid));
    }

    /** True only when the separate API-credit ledger should pay for provider calls. */
    public function usesApiCredits(string $wid): bool
    {
        // Admin review may read existing live data, but never consumes the
        // brand's API ledger or creates a provider charge by itself.
        if ($this->isAdminReview()) {
            return false;
        }

        return $this->isLive($wid) && self::hasApiAccess($wid);
    }

    /** Validated by TokenAuth when an admin token accompanies a brand token. */
    public function isAdminReview(): bool
    {
        return (bool) request()->attributes->get('admin_uid');
    }

    public function hasLive(): bool
    {
        return $this->live !== null;
    }

    /**
     * A valid API purchase or monthly subscription, never a dashboard payment.
     * Cancelled monthly subscriptions do not fall back to their old purchase row.
     */
    public static function hasApiAccess(string $wid): bool
    {
        try {
            $pack = ApiPurchase::where('workspace_id', $wid)
                ->where('plan_kind', 'credit_pack')
                ->where('status', 'paid')
                ->where('fulfillment_status', '!=', 'cancelled')
                ->where('expires_at', '>', now())
                ->exists();
            $monthly = ApiSubscription::where('workspace_id', $wid)
                ->where('status', 'active')
                ->where('current_period_end', '>', now())
                ->exists();

            return $pack || $monthly;
        } catch (Throwable) {
            // The original dashboard gate still works before the API migration runs.
            return false;
        }
    }

    /**
     * Dashboard subscription payment gate. Do not add API purchases here:
     * SuperadminController uses this method when changing dashboard plans.
     */
    public static function isPaid(string $wid): bool
    {
        $payment = (string) Subscription::where('workspace_id', $wid)->value('razorpay_payment_id');
        if ($payment === '' || str_starts_with($payment, 'pay_demo_')) {
            return false;
        }

        // Anyone can open the demo account from the login page.
        $owner = User::find(Workspace::where('id', $wid)->value('user_id'));

        return $owner !== null && $owner->email !== 'demo@truemargin.in';
    }
}
