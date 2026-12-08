<?php

use CbMeasurement\Events;
use CbMeasurement\Item;
use CbMeasurement\Purchase;
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase
{
    private function items(): array
    {
        return [new Item('10', 'Farofa', 3.0, 2), new Item('11', 'Guaraná', 1.5, 1)];
    }

    private function purchase(): Purchase
    {
        return new Purchase('1234', 7.5, 1.35, 4.95, 'EUR', ['VERAO10'], 0.75, $this->items());
    }

    public function test_view_item(): void
    {
        $command = Events::viewItem(new Item('10', 'Farofa', 3.0), 'EUR');

        $this->assertSame('event', $command[0]);
        $this->assertSame('view_item', $command[1]);
        $this->assertSame('EUR', $command[2]['currency']);
        $this->assertSame(3.0, $command[2]['value']);
        $this->assertSame('10', $command[2]['items'][0]['item_id']);
    }

    public function test_view_item_list_indexes_items_and_caps_length(): void
    {
        $items = array_map(fn(int $i) => new Item((string) $i, "P$i", 1.0), range(1, 40));

        $command = Events::viewItemList('Congelados', $items);

        $this->assertSame('view_item_list', $command[1]);
        $this->assertSame('Congelados', $command[2]['item_list_name']);
        $this->assertCount(Events::MAX_LIST_ITEMS, $command[2]['items']);
        $this->assertSame(0, $command[2]['items'][0]['index']);
        $this->assertSame('Congelados', $command[2]['items'][0]['item_list_name']);
    }

    public function test_cart_events_sum_line_values(): void
    {
        foreach (['view_cart' => Events::viewCart(...), 'begin_checkout' => Events::beginCheckout(...)] as $name => $build) {
            $command = $build($this->items(), 'EUR');

            $this->assertSame($name, $command[1]);
            $this->assertSame(7.5, $command[2]['value']);
            $this->assertCount(2, $command[2]['items']);
        }
    }

    public function test_add_and_remove_from_cart(): void
    {
        $item = new Item('10', 'Farofa', 3.0, 2);

        $this->assertSame('add_to_cart', Events::addToCart($item, 'EUR')[1]);
        $this->assertSame(6.0, Events::addToCart($item, 'EUR')[2]['value']);
        $this->assertSame('remove_from_cart', Events::removeFromCart($item, 'EUR')[1]);
    }

    public function test_ga4_purchase_targets_ga4_only(): void
    {
        $command = Events::purchase($this->purchase(), 'G-ABC123XYZ');

        $this->assertSame(['event', 'purchase'], array_slice($command, 0, 2));
        $this->assertSame([
            'send_to' => 'G-ABC123XYZ',
            'transaction_id' => '1234',
            'value' => 7.5,
            'tax' => 1.35,
            'shipping' => 4.95,
            'currency' => 'EUR',
            'coupon' => 'VERAO10',
        ], array_diff_key($command[2], ['items' => true]));
        $this->assertCount(2, $command[2]['items']);
    }

    public function test_ads_conversion_with_cart_data(): void
    {
        $command = Events::adsPurchase($this->purchase(), 'AW-1/label', '987654321', 'NL', 'pt');

        $this->assertSame([
            'event',
            'purchase',
            [
                'send_to' => 'AW-1/label',
                'transaction_id' => '1234',
                'value' => 7.5,
                'currency' => 'EUR',
                'discount' => 0.75,
                'aw_merchant_id' => '987654321',
                'aw_feed_country' => 'NL',
                'aw_feed_language' => 'pt',
                'items' => [
                    ['id' => '10', 'quantity' => 2, 'price' => 3.0],
                    ['id' => '11', 'quantity' => 1, 'price' => 1.5],
                ],
            ],
        ], $command);
    }

    public function test_ads_conversion_without_merchant_omits_cart_data(): void
    {
        $params = Events::adsPurchase($this->purchase(), 'AW-1/label', '', 'NL', 'pt')[2];

        $this->assertArrayNotHasKey('aw_merchant_id', $params);
        $this->assertArrayNotHasKey('items', $params);
        $this->assertSame(7.5, $params['value']);
    }

    public function test_purchase_report_policy(): void
    {
        $this->assertTrue(Events::shouldReportPurchase('processing', false));
        $this->assertTrue(Events::shouldReportPurchase('completed', false));
        $this->assertTrue(Events::shouldReportPurchase('on-hold', false));
        $this->assertFalse(Events::shouldReportPurchase('pending', false));
        $this->assertFalse(Events::shouldReportPurchase('failed', false));
        $this->assertFalse(Events::shouldReportPurchase('cancelled', false));
        $this->assertFalse(Events::shouldReportPurchase('processing', true));
    }
}
