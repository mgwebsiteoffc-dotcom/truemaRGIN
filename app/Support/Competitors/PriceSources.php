<?php

namespace App\Support\Competitors;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;

/**
 * Decides whether a brand sees live or sample prices.
 *
 * Live checks use up credits you pay for, so only brands with a paid plan get them.
 * Free signups and the public demo account always see sample prices.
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
        return $this->hasLive() && self::isPaid($wid);
    }

    public function hasLive(): bool
    {
        return $this->live !== null;
    }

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
