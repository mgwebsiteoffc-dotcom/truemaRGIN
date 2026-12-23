<?php

namespace Tests\Unit;

use App\Support\Competitors\PackSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PackSizeTest extends TestCase
{
    #[DataProvider('sizes')]
    public function test_it_reads_pack_sizes(string $text, ?array $expected): void
    {
        $this->assertSame($expected, PackSize::parse($text));
    }

    public static function sizes(): array
    {
        return [
            ['30 ml', [30.0, 'ml']],
            ['Vitamin C Serum 30ml', [30.0, 'ml']],
            ['1 L', [1000.0, 'ml']],
            ['1.5 kg', [1500.0, 'g']],
            ['1,000 g', [1000.0, 'g']],
            ['2 x 100 g', [200.0, 'g']],
            ['100 ml X 3', [300.0, 'ml']],
            ['6 pcs', [6.0, 'pc']],
            ['1 pc (100 g)', [100.0, 'g']],
            ['1 pack (30 ml)', [30.0, 'ml']],
            // Not certain, so not guessed.
            ['Pack of 2, 100 ml', null],
            ['4 pcs (100 g)', null],
            ['30 ml + 50 ml', null],
            ['Sunscreen SPF 50', null],
            ['Combo', null],
            ['', null],
        ];
    }

    public function test_it_removes_the_size_from_search_words(): void
    {
        $this->assertSame('Vitamin C Serum', PackSize::strip('Vitamin C Serum 30ml'));
        $this->assertSame('Sunscreen SPF 50', PackSize::strip('Sunscreen SPF 50'));
    }
}
