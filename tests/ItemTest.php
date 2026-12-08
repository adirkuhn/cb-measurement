<?php

use CbMeasurement\Item;
use PHPUnit\Framework\TestCase;

final class ItemTest extends TestCase
{
    public function test_maps_to_ga4_item(): void
    {
        $item = new Item('8839', 'Pão de queijo 1kg', 7.3394, 2, 'Congelados');

        $this->assertSame([
            'item_id' => '8839',
            'item_name' => 'Pão de queijo 1kg',
            'price' => 7.34,
            'quantity' => 2,
            'google_business_vertical' => 'retail',
            'item_category' => 'Congelados',
        ], $item->toGa4());
    }

    public function test_omits_empty_category_and_adds_index(): void
    {
        $ga4 = (new Item('1', 'Guaraná', 1.5))->toGa4(3);

        $this->assertArrayNotHasKey('item_category', $ga4);
        $this->assertSame(3, $ga4['index']);
        $this->assertSame(1, $ga4['quantity']);
    }

    public function test_maps_to_ads_cart_item(): void
    {
        $this->assertSame(
            ['id' => '8839', 'quantity' => 2, 'price' => 7.34],
            (new Item('8839', 'x', 7.3394, 2))->toAdsCartItem()
        );
    }

    public function test_line_value(): void
    {
        $this->assertSame(14.68, (new Item('1', 'x', 7.3394, 2))->lineValue());
    }

    public function test_quantity_is_at_least_one(): void
    {
        $this->assertSame(1, (new Item('1', 'x', 1.0, 0))->quantity);
    }
}
