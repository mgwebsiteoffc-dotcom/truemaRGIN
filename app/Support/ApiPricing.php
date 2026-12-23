<?php

namespace App\Support;

use App\Models\ApiPlan;
use App\Models\ApiSetting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Provider settings and customer pricing for QuickCommerceAPI products.
 *
 * Money is stored in paise. A plan stores the total provider cost for that
 * plan, preserving volume discounts. Fixed markup is paise per credit;
 * percentage markup is applied to the provider total. All calculations are
 * rounded to the nearest paise. In GST-inclusive mode no GST is added again;
 * gst_included_paise is only an informational portion of the final price.
 */
class ApiPricing
{
    public function apiKey(bool $respectEnabled = true): string
    {
        try {
            $row = ApiSetting::find(1);
            if ($row && $respectEnabled && ! $row->enabled) {
                return '';
            }
            if ($row && $row->api_key) {
                return Crypt::decryptString($row->api_key);
            }
        } catch (Throwable) {
            // Before the migration runs, or with an old config cache, use .env.
        }

        return (string) config('services.quickcommerce.key', '');
    }

    /** @return array<string, mixed> Admin-only settings; never include the key. */
    public function settings(): array
    {
        try {
            $row = ApiSetting::find(1);
        } catch (Throwable) {
            $row = null;
        }

        return [
            'api_key_configured' => $this->apiKey(false) !== '',
            'provider_cost_paise_per_credit' => (int) ($row?->provider_cost_paise_per_credit ?? 20),
            'markup_paise_per_credit' => (int) ($row?->markup_paise_per_credit ?? 10),
            'gst_percent' => (float) ($row?->gst_percent ?? 18),
            'prices_include_gst' => (bool) ($row?->prices_include_gst ?? true),
            'enabled' => (bool) ($row?->enabled ?? true),
        ];
    }

    /** @return array<string, mixed> */
    public function calculate(ApiPlan $plan, ?array $settings = null): array
    {
        $settings ??= $this->settings();
        $credits = max(1, (int) $plan->credits);
        $providerPrice = $plan->provider_price_paise !== null
            ? (int) $plan->provider_price_paise
            : (int) round($credits * (int) $settings['provider_cost_paise_per_credit']);
        $type = $plan->markup_type === 'percent' ? 'percent' : 'fixed';

        if ($type === 'percent') {
            $percent = (float) ($plan->markup_percent ?? 0);
            $markup = (int) round($providerPrice * $percent / 100);
            $fixed = null;
        } else {
            $fixed = (int) ($plan->markup_paise_per_credit ?? $settings['markup_paise_per_credit']);
            $percent = null;
            $markup = $credits * $fixed;
        }

        $base = $providerPrice + $markup;
        $includeGst = (bool) $settings['prices_include_gst'];
        $gstPercent = (float) $settings['gst_percent'];
        $additionalGst = $includeGst ? 0 : (int) round($base * $gstPercent / 100);
        $price = $base + $additionalGst;
        $includedGst = $includeGst && $gstPercent > 0
            ? (int) round($price * $gstPercent / (100 + $gstPercent))
            : 0;

        return [
            'provider_price_paise' => $providerPrice,
            'markup_type' => $type,
            'markup_paise_per_credit' => $fixed,
            'markup_percent' => $percent,
            'markup_paise' => $markup,
            'base_price_paise' => $base,
            'gst_percent' => $gstPercent,
            'gst_paise' => $additionalGst,
            'gst_included_paise' => $includedGst,
            'price_paise' => $price,
            'prices_include_gst' => $includeGst,
        ];
    }

    public function customerPrice(ApiPlan $plan): int
    {
        return $this->calculate($plan)['price_paise'];
    }

    /** @return array<string, mixed> Admin-only plan details. */
    public function planArray(ApiPlan $plan): array
    {
        $calculation = $this->calculate($plan);
        $credits = max(1, (int) $plan->credits);

        return [
            'id' => $plan->id,
            'kind' => $plan->kind,
            'name' => $plan->name,
            'description' => $plan->description,
            'credits' => (int) $plan->credits,
            'validity_days' => (int) $plan->validity_days,
            'active' => (bool) $plan->active,
            'sort_order' => (int) $plan->sort_order,
            'is_estimate' => (bool) $plan->is_estimate,
            ...$calculation,
            'price_per_credit_paise' => round($calculation['price_paise'] / $credits, 2),
            'can_purchase' => (bool) $plan->active && ! (bool) $plan->is_estimate && (bool) $this->settings()['enabled'],
        ];
    }

    /** @return array<string, mixed> Public plan details with cost/markup removed. */
    public function publicPlanArray(ApiPlan $plan): array
    {
        $calculation = $this->calculate($plan);
        $credits = max(1, (int) $plan->credits);

        return [
            'id' => $plan->id,
            'kind' => $plan->kind,
            'name' => $plan->name,
            'description' => $plan->description,
            'credits' => (int) $plan->credits,
            'validity_days' => (int) $plan->validity_days,
            'is_estimate' => (bool) $plan->is_estimate,
            'price_paise' => $calculation['price_paise'],
            'price_per_credit_paise' => round($calculation['price_paise'] / $credits, 2),
            'gst_percent' => $calculation['gst_percent'],
            'prices_include_gst' => $calculation['prices_include_gst'],
            'can_purchase' => (bool) $plan->active && ! (bool) $plan->is_estimate && (bool) $this->settings()['enabled'],
        ];
    }

    /** @return list<array<string, mixed>> Admin plans, including inactive rows. */
    public function plans(?string $kind = null): array
    {
        return ApiPlan::query()
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (ApiPlan $plan) => $this->planArray($plan))->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function publicPlans(?string $kind = null): array
    {
        return ApiPlan::query()
            ->where('active', true)
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (ApiPlan $plan) => $this->publicPlanArray($plan))->values()->all();
    }

    /** @return array<string, mixed> Values to snapshot on an API purchase. */
    public function purchaseSnapshot(ApiPlan $plan): array
    {
        return [
            'api_plan_id' => $plan->id,
            'plan_kind' => $plan->kind,
            'plan_name' => $plan->name,
            'credits' => (int) $plan->credits,
            'validity_days' => (int) $plan->validity_days,
            ...$this->calculate($plan),
        ];
    }

    /** Public data only: never include provider cost, markup, or credentials. */
    public function publicPayload(): array
    {
        $settings = $this->settings();
        $saas = [];
        foreach (TrueMargin::PLANS as $key => $plan) {
            $saas[] = [
                'key' => $key,
                'name' => $plan['name'],
                'price_paise' => $plan['price_paise'],
                'desc' => $plan['desc'],
                'platforms' => $plan['platforms'],
                'price_checks' => $plan['price_checks'],
                'stores_limit' => $plan['stores_limit'],
                'imports_per_month' => $plan['imports_per_month'],
            ];
        }

        return [
            'settings' => [
                'enabled' => $settings['enabled'],
                'gst_percent' => $settings['gst_percent'],
                'prices_include_gst' => $settings['prices_include_gst'],
                'currency' => 'INR',
            ],
            'saas_plans' => $saas,
            'credit_packs' => $this->publicPlans('credit_pack'),
            'monthly_plans' => $this->publicPlans('monthly'),
        ];
    }
}
