<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Support\Competitors\PriceAdvisor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * MRP Rs 499, product cost Rs 175, charges and returns 42% of MRP (Rs 209.58).
 * So the break-even price is Rs 384.58.
 */
class PriceAdvisorTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_it_says_what_to_do(?int $live, ?int $rival, string $key, string $headline, string $advice): void
    {
        $out = PriceAdvisor::advise($this->product(), ['fees' => 0.42, 'discount' => 0.08], $live, $rival);

        $this->assertSame([$key, $headline], [$out['key'], $out['headline']]);
        $this->assertStringContainsString($advice, $out['advice']);
    }

    public static function cases(): array
    {
        return [
            'matching loses money' => [45900, 37900, 'red', 'Do not match', 'At Rs 379 you lose Rs 6 per piece. Do not go below Rs 385.'],
            'matching leaves very little' => [45900, 39900, 'amber', 'Match for a few days only', 'you keep only Rs 14 per piece'],
            'matching is fine' => [47900, 44900, 'amber', 'You can match', 'you still keep Rs 64 per piece'],
            'losing already' => [37900, 34900, 'red', 'Do not match', 'You already lose Rs 6 per piece. You need Rs 385 to break even.'],
            'almost the same price' => [45900, 45500, 'green', 'Same price', 'Hold your price'],
            'a little cheaper' => [45900, 47900, 'green', 'You are the cheapest', 'Hold your price'],
            'much cheaper' => [39900, 49900, 'green', 'You can charge more', 'At Rs 474 you are still the cheapest and keep Rs 75 more per piece.'],
            'never above MRP' => [44900, 90000, 'green', 'You can charge more', 'At Rs 499 '],
            'cheapest but losing' => [37900, 38900, 'red', 'You lose money at this price', 'You need Rs 385 to break even'],
            'no rival' => [45900, null, 'grey', 'Nothing to compare', 'Keep your price'],
        ];
    }

    public function test_without_a_live_price_it_uses_the_average_from_sales(): void
    {
        $out = PriceAdvisor::advise($this->product(), ['fees' => 0.42, 'discount' => 0.08], null, 39900);

        $this->assertSame(45908, $out['your_price_paise']);     // Rs 499 less 8%
        $this->assertSame('average', $out['your_price_from']);
        $this->assertSame(1442, $out['kept_if_match_paise']);   // 399 - 209.58 - 175
    }

    public function test_without_sales_it_does_not_guess_the_margin(): void
    {
        $out = PriceAdvisor::advise($this->product(), null, null, 39900);

        $this->assertNull($out['kept_if_match_paise']);
        $this->assertStringContainsString('Upload your sales', $out['advice']);
    }

    public function test_rates_use_the_product_first_and_the_platform_average_second(): void
    {
        $rows = [
            ['product_code' => 'A', 'platform' => 'Blinkit', 'revenue_paise' => 100000, 'commission_paise' => -30000, 'returns_paise' => -10000, 'promo_paise' => -5000],
            ['product_code' => 'B', 'platform' => 'Blinkit', 'revenue_paise' => 300000, 'commission_paise' => -60000, 'returns_paise' => 0, 'promo_paise' => -15000],
        ];

        $this->assertSame(['fees' => 0.4, 'discount' => 0.05], PriceAdvisor::rates($rows, 'A', 'Blinkit'));
        $this->assertSame(['fees' => 0.25, 'discount' => 0.05], PriceAdvisor::rates($rows, 'NEW', 'Blinkit'));
        $this->assertNull(PriceAdvisor::rates($rows, 'A', 'Zepto'));
    }

    private function product(): Product
    {
        return new Product(['mrp_paise' => 49900, 'cost_paise' => 17500]);
    }
}
