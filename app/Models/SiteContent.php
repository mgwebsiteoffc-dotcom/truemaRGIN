<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteContent extends Model
{
    protected $table = 'site_content';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public const DEFAULTS = [
        'hero_eyebrow' => 'Quick-commerce operations, simplified',
        'hero_title' => 'Know the price. Protect your margin.',
        'hero_subtitle' => 'TrueMargin brings competitor price intelligence, margin analysis, and authorized quick-commerce API access into one enterprise workspace for growing brands.',
        'use_cases_title' => 'From price changes to a clearer next step',
        'use_cases_subtitle' => 'Give every brand a shared operational view: what changed, where it happened, and what action will protect the margin.',
        'platform_title' => 'An enterprise workspace for quick-commerce teams',
        'platform_subtitle' => 'From authorized data collection to daily decisions, TrueMargin gives brands a reliable operating rhythm.',
        'pricing_title' => 'Simple plans, transparent API credits',
        'pricing_subtitle' => 'Dashboard SaaS plans and QuickCommerceAPI products are shown separately. All amounts are in Indian rupees.',
        'resources_title' => 'Authorized integrations. Clear controls.',
        'resources_subtitle' => 'Built for teams that need useful data without bypassing platform rules.',
        'contact_title' => 'Tell us what your brand needs',
        'contact_subtitle' => 'Ask about a plan, an API integration, onboarding, or a price-credit adjustment. Messages go to the TrueMargin team.',
    ];

    public const LABELS = [
        'hero_eyebrow' => 'Home · eyebrow',
        'hero_title' => 'Home · main heading',
        'hero_subtitle' => 'Home · introduction',
        'use_cases_title' => 'Solutions · heading',
        'use_cases_subtitle' => 'Solutions · introduction',
        'platform_title' => 'Platform · heading',
        'platform_subtitle' => 'Platform · introduction',
        'pricing_title' => 'Pricing · heading',
        'pricing_subtitle' => 'Pricing · introduction',
        'resources_title' => 'Resources · heading',
        'resources_subtitle' => 'Resources · introduction',
        'contact_title' => 'Contact · heading',
        'contact_subtitle' => 'Contact · introduction',
    ];

    public static function values(): array
    {
        return array_merge(self::DEFAULTS, self::query()->pluck('value', 'key')->all());
    }
}
