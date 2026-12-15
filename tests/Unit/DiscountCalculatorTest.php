<?php

namespace Tests\Unit;

use App\Support\Deals\DiscountCalculator;
use PHPUnit\Framework\TestCase;

class DiscountCalculatorTest extends TestCase
{
    public function test_real_set_discount_is_calculated(): void
    {
        $this->assertSame(40, DiscountCalculator::percent(89.99, 53.99, 'Lunar Outpost Moon Rover Space Vehicle'));
    }

    public function test_apparel_size_range_is_not_a_discount(): void
    {
        $this->assertSame(0, DiscountCalculator::percent(89.99, 53.99, 'Nike x LEGO Collection Jacket'));
        $this->assertSame(0, DiscountCalculator::percent(11.99, 5.99, 'Gingerbread Man T-Shirt – Kids'));
        $this->assertSame(0, DiscountCalculator::percent(19.99, 11.99, 'Nike x LEGO Collection Cropped T-Shirt'));
    }

    public function test_size_attribute_forces_zero_discount(): void
    {
        $this->assertSame(0, DiscountCalculator::percent(40, 20, 'Some Product', 'XL'));
    }

    public function test_resolve_clears_was_price_for_size_products(): void
    {
        $pricing = DiscountCalculator::resolve(89.99, 53.99, 'Nike x LEGO Collection Jacket');

        $this->assertSame(53.99, $pricing['search_price']);
        $this->assertNull($pricing['original_price']);
        $this->assertSame(0, $pricing['discount']);
    }

    public function test_resolve_keeps_was_price_for_real_sales(): void
    {
        $pricing = DiscountCalculator::resolve(44.99, 26.99, 'Mario Kart – Wario & King Boo');

        $this->assertSame(26.99, $pricing['search_price']);
        $this->assertSame(44.99, $pricing['original_price']);
        $this->assertSame(40, $pricing['discount']);
    }

    public function test_rack_system_treated_as_size_priced(): void
    {
        $this->assertTrue(DiscountCalculator::isSizePricedProduct('Transparent Blue LEGO Rack System'));
        $this->assertSame(0, DiscountCalculator::percent(56.99, 28.49, 'Transparent Blue LEGO Rack System'));
    }
}
