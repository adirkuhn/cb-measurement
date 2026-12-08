<?php

use CbMeasurement\TagSeen;
use PHPUnit\Framework\TestCase;

final class TagSeenTest extends TestCase
{
    public function test_accepts_an_order_id_and_order_key(): void
    {
        $this->assertSame(['orderId' => 4321, 'key' => 'wc_order_AbC123xyz'], TagSeen::parse(['order_id' => '4321', 'key' => 'wc_order_AbC123xyz']));
    }

    public function test_rejects_anything_else(): void
    {
        foreach ([[], ['order_id' => '4321'], ['order_id' => 'x', 'key' => 'wc_order_AbC123xyz'], ['order_id' => '0', 'key' => 'wc_order_AbC123xyz'],
            ['order_id' => '4321', 'key' => 'wc_order_<b>'], ['order_id' => ['1'], 'key' => 'wc_order_AbC123xyz'], ['order_id' => '4321', 'key' => ['wc_order_AbC123xyz']]] as $input) {
            $this->assertNull(TagSeen::parse($input), json_encode($input));
        }
    }
}
